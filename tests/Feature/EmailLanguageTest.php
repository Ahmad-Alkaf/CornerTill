<?php

namespace Tests\Feature;

use App\Mail\GreetingNewCustomer;
use App\Mail\InviteAccountToBusiness;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * The emails to a customer have the language of the request that sends them, also when
 * the queue worker renders them, and Arabic emails are right to left.
 */
class EmailLanguageTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $values = []): User
    {
        return User::factory()->create([
            'name' => 'Sara', 'email' => 'sara@example.com', 'role' => 'Owner',
            'email_verified_at' => now(), 'deleted_at' => null, ...$values,
        ]);
    }

    private function register(string $lang): Email
    {
        $this->withUnencryptedCookie('i18next', $lang)->post('/register', [
            'name' => 'Sara', 'email' => 'sara@example.com', 'role' => 'Owner', 'password' => 'password123',
            'business' => ['name' => 'Corner Shop'],
        ])->assertSessionHasNoErrors();

        return $this->sentEmail();
    }

    private function verifyUrl(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
            'id' => $user->id, 'hash' => sha1($user->email),
        ]);
    }

    /** The only email that was sent. */
    private function sentEmail(): Email
    {
        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);

        return $messages->first()->getOriginalMessage();
    }

    /** Run the queued jobs as the queue worker does: with the default language, not the one of the request. */
    private function workQueue(int $jobs): void
    {
        $this->assertSame($jobs, DB::table('jobs')->count());
        app()->setLocale('en');
        Artisan::call('queue:work', ['connection' => 'database', '--stop-when-empty' => true]);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    /** Arabic, right to left, and no English sentence is left (names, the brand, and URLs stay). */
    private function assertArabicEmail(Email $email): void
    {
        $html = $email->getHtmlBody();
        $this->assertStringContainsString('lang="ar" dir="rtl"', $html);
        $this->assertMatchesRegularExpression('/<table class="wrapper" dir="rtl"/', $html);
        $this->assertMatchesRegularExpression('/<h1 style="[^"]*text-align: right/', $html);
        $this->assertMatchesRegularExpression('/<p style="[^"]*text-align: right/', $html);
        $this->assertDoesNotMatchRegularExpression('/<(p|h1) style="[^"]*text-align: left/', $html);

        foreach ([$email->getSubject(), strip_tags(preg_replace('/<(style|title).*?<\/\1>/s', '', $html)), $email->getTextBody()] as $text) {
            $text = preg_replace('~https?://\S+|\S+@example\.com|CornerTill|Corner Shop|Sara|Omar~', '', $text);
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]{3,}/', $text);
        }
    }

    private function assertEnglishEmail(Email $email): void
    {
        $html = $email->getHtmlBody();
        $this->assertStringContainsString('lang="en" dir="ltr"', $html);
        $this->assertStringNotContainsString('text-align: right', $html);
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $email->getSubject().$html.$email->getTextBody());
    }

    public function test_the_verification_email_of_an_arabic_sign_up_is_arabic(): void
    {
        $email = $this->register('ar');

        $this->assertSame('تأكيد البريد الإلكتروني', $email->getSubject());
        $this->assertStringContainsString('sara@example.com', $email->getHtmlBody());
        $this->assertStringContainsString('/verify-email/', $email->getHtmlBody());
        $this->assertArabicEmail($email);
    }

    public function test_the_verification_email_of_an_english_sign_up_is_english(): void
    {
        $email = $this->register('en');

        $this->assertSame('Verify Email Address', $email->getSubject());
        $this->assertStringContainsString('Hello <strong', $email->getHtmlBody());
        $this->assertEnglishEmail($email);
    }

    public function test_the_language_of_the_browser_counts_without_a_cookie(): void
    {
        $this->actingAs($this->user(['email_verified_at' => null]))
            ->withHeader('Accept-Language', 'ar-SA,ar;q=0.9')
            ->post('/email/verification-notification')->assertSessionHas('status', 'verification-link-sent');

        $this->assertArabicEmail($this->sentEmail());
    }

    #[DataProvider('welcomeSubjects')]
    public function test_the_welcome_email_keeps_the_language_in_the_queue(string $lang, string $subject): void
    {
        config(['queue.default' => 'database']);
        $user = $this->user(['email_verified_at' => null]);

        $this->actingAs($user)->withUnencryptedCookie('i18next', $lang)->get($this->verifyUrl($user))->assertRedirect();
        $this->workQueue(1);

        $email = $this->sentEmail();
        $this->assertSame($subject, $email->getSubject());
        $lang === 'ar' ? $this->assertArabicEmail($email) : $this->assertEnglishEmail($email);
    }

    public static function welcomeSubjects(): array
    {
        return ['Arabic' => ['ar', 'مرحبًا Sara 👋'], 'English' => ['en', 'Welcome Sara 👋']];
    }

    #[DataProvider('invitationSubjects')]
    public function test_the_invitation_email_keeps_the_language_of_the_owner_in_the_queue(string $lang, string $subject): void
    {
        config(['features.payments_enabled' => false, 'queue.default' => 'database']);
        $owner = $this->user();
        Business::whereKey($owner->business_id)->update(['name' => 'Corner Shop']);

        $this->actingAs($owner)->withUnencryptedCookie('i18next', $lang)->post('/account', [
            'name' => 'Omar', 'email' => 'omar@example.com', 'role' => 'Cashier', 'password' => 'password123',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->workQueue(1);

        $email = $this->sentEmail();
        $this->assertSame($subject, $email->getSubject());
        $this->assertStringContainsString('/reset-password/', $email->getHtmlBody());
        $this->assertStringContainsString('/forgot-password"', $email->getHtmlBody());
        $lang === 'ar' ? $this->assertArabicEmail($email) : $this->assertEnglishEmail($email);
    }

    public static function invitationSubjects(): array
    {
        return ['Arabic' => ['ar', 'أنت مدعو للانضمام إلى Corner Shop!'], 'English' => ['en', 'You are invited to join Corner Shop!']];
    }

    #[DataProvider('resetSubjects')]
    public function test_the_password_reset_email_follows_the_language(string $lang, string $subject): void
    {
        $this->user();

        $this->withUnencryptedCookie('i18next', $lang)
            ->post('/forgot-password', ['email' => 'sara@example.com'])->assertSessionHasNoErrors();

        $email = $this->sentEmail();
        $this->assertSame($subject, $email->getSubject());
        $this->assertStringContainsString('60', $email->getTextBody());
        $lang === 'ar' ? $this->assertArabicEmail($email) : $this->assertEnglishEmail($email);
    }

    public static function resetSubjects(): array
    {
        return ['Arabic' => ['ar', 'إعادة تعيين كلمة المرور'], 'English' => ['en', 'Reset Password Notification']];
    }

    public function test_the_mailables_render_in_their_own_language(): void
    {
        $user = $this->user();

        (new GreetingNewCustomer($user))->locale('ar')->assertSeeInHtml('شكرًا لك على إنشاء حسابك في كورنر تِل.');
        (new GreetingNewCustomer($user))->locale('en')->assertSeeInHtml('Thank you for creating your account at CornerTill.');
        (new InviteAccountToBusiness($user, $user))->locale('ar')->assertSeeInHtml('تفعيل الحساب وإعادة تعيين كلمة المرور');
    }
}
