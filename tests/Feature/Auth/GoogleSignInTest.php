<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\OAuthRegister;
use App\Http\Controllers\Auth\RegisterController;
use App\Models\Bill;
use App\Models\Business;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

/**
 * "Continue with Google" (Socialite is mocked): a new email signs up with only the
 * shop name, and an existing account signs in. Both need an address that Google owns
 * (Gmail, or `email_verified` with `hd` of Google Workspace); account linking also
 * needs the same address and an account that confirmed its email before.
 */
class GoogleSignInTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 12:00:00');
        config([
            'features.social.google' => true, 'features.payments_enabled' => false,
            'services.google.client_id' => 'test-client-id', 'services.google.client_secret' => 'test-secret',
            'services.google.redirect' => 'http://localhost/auth/google/callback',
        ]);
    }

    /** `$claims`: more userinfo claims, for example `hd` of a Google Workspace account. */
    private function mockGoogleUser(string $email, bool $verified, ?string $name = 'Sara Ali', array $claims = []): void
    {
        $user = (new SocialiteUser())->setRaw(['email' => $email, 'email_verified' => $verified, ...$claims])
            ->map(['name' => $name, 'email' => $email, 'nickname' => null]);
        $provider = Mockery::mock();
        $provider->shouldNotReceive('stateless'); // the OAuth state must be checked
        $provider->shouldReceive('user')->andReturn($user);
        Socialite::shouldReceive('driver')->with('google')->andReturn($provider);
    }

    private function account(string $email, array $attributes = []): User
    {
        return User::factory()->create([
            'email' => $email,
            'role' => 'Owner',
            'email_verified_at' => now()->subMonth(),
            'deleted_at' => null,
            'business_id' => Business::factory()->create()->id,
            ...$attributes,
        ]);
    }

    /** The sign-up form after Google: name and email from Google, the shop name, no password. */
    private function shopNameOnly(string $email, array $extra = []): array
    {
        return [
            'name' => 'Sara Ali',
            'email' => $email,
            'role' => 'Owner',
            'password' => null,
            'business' => ['name' => 'Corner Shop', 'country' => 'Saudi Arabia', 'currency' => 'SAR', 'countryCallingCode' => '+966'],
            ...$extra,
        ];
    }

    public function test_a_new_google_account_signs_up_with_only_the_shop_name(): void
    {
        $this->mockGoogleUser('sara@gmail.com', true);

        $this->get('/auth/google/callback')->assertRedirect(route('register'));
        $this->get('/register')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Authenticating/Register/Register')
            ->where('oauth.email', 'sara@gmail.com')
            ->where('oauth.confirmed', true)
            ->where('oauth.passwordless', true));

        $this->post('/register', $this->shopNameOnly('sara@gmail.com'))
            ->assertSessionHasNoErrors()
            ->assertRedirect(RouteServiceProvider::HOME);

        $user = User::where('email', 'sara@gmail.com')->firstOrFail();
        $this->assertAuthenticatedAs($user);
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('Corner Shop', $user->business->name);
        // A random password that nobody knows: not empty, and no short or empty guess works.
        $this->assertNotEmpty($user->password);
        $this->assertFalse(Hash::check('', $user->password));
        $this->assertFalse(Hash::check('asdfasdf', $user->password));
        $this->assertFalse($user->has_password);
    }

    public function test_a_blank_password_after_google_gives_a_random_password(): void
    {
        $this->mockGoogleUser('sara@gmail.com', true);
        $this->get('/auth/google/callback');

        $this->post('/register', $this->shopNameOnly('sara@gmail.com', ['password' => '   ']))
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'sara@gmail.com')->firstOrFail();
        $this->assertFalse(Hash::check('   ', $user->password));
        $this->assertFalse($user->has_password);
    }

    public function test_without_google_the_password_is_still_required(): void
    {
        $this->post('/register', $this->shopNameOnly('new@example.com'))->assertSessionHasErrors('password');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
    }

    public function test_the_password_can_be_left_out_only_for_the_google_email(): void
    {
        $this->mockGoogleUser('sara@gmail.com', true);
        $this->get('/auth/google/callback');

        $this->post('/register', $this->shopNameOnly('victim@example.com'))->assertSessionHasErrors('password');
        $this->assertDatabaseMissing('users', ['email' => 'victim@example.com']);
    }

    public function test_a_google_password_that_is_sent_must_still_follow_the_rules(): void
    {
        $this->mockGoogleUser('sara@gmail.com', true);
        $this->get('/auth/google/callback');

        $this->post('/register', $this->shopNameOnly('sara@gmail.com', ['password' => 'abc']))
            ->assertSessionHasErrors('password');
    }

    public function test_an_unconfirmed_google_email_signs_up_with_a_password_and_stays_unconfirmed(): void
    {
        $this->mockGoogleUser('sara@gmail.com', false);
        $this->get('/auth/google/callback')->assertRedirect(route('register'));
        $this->get('/register')->assertInertia(fn (Assert $page) => $page
            ->where('oauth.confirmed', false)
            ->where('oauth.passwordless', false));

        $this->post('/register', $this->shopNameOnly('sara@gmail.com'))->assertSessionHasErrors('password');

        $this->post('/register', $this->shopNameOnly('sara@gmail.com', ['password' => 'asdfasdf']))
            ->assertSessionHasNoErrors();
        $this->assertNull(User::where('email', 'sara@gmail.com')->first()->email_verified_at);
    }

    public function test_an_existing_account_signs_in_with_a_confirmed_google_email(): void
    {
        $user = $this->account('Sara@Gmail.com');
        $this->mockGoogleUser('sara@gmail.com', true);

        $this->get('/auth/google/callback')->assertRedirect(RouteServiceProvider::HOME);

        $this->assertAuthenticatedAs($user);
        $this->assertNull(session(RegisterController::OAUTH_SESSION_KEY));
        $this->get('/inventory')->assertOk(); // a page that needs a confirmed email
    }

    public function test_an_unconfirmed_google_email_does_not_sign_in_or_link_an_account(): void
    {
        $user = $this->account('sara@gmail.com');
        $this->mockGoogleUser('sara@gmail.com', false);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => 'CornerTill cannot sign you in with Google for this email address. Log in with your email and password, or contact support@kaflabs.com.']);

        $this->assertGuest();
        $this->assertNull(session(RegisterController::OAUTH_SESSION_KEY));
        $this->assertSame($user->password, $user->fresh()->password);
    }

    public function test_an_account_that_did_not_confirm_its_email_is_not_linked_by_google(): void
    {
        // Someone signed up with this email before (the business is still empty) and knows the password.
        $user = $this->account('sara@gmail.com', ['email_verified_at' => null]);
        $this->mockGoogleUser('sara@gmail.com', true);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => 'This account has not confirmed its email address yet. Open the link in the email from CornerTill, or use "Forgot your password?".']);

        $this->assertGuest();
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame($user->password, $user->fresh()->password);
        $this->assertTrue($user->fresh()->has_password);
    }

    public function test_the_password_reset_that_the_refusal_names_ends_the_other_sessions(): void
    {
        Notification::fake();
        // Another person signs up with this Gmail address (unconfirmed) and keeps the session.
        $this->post('/register', $this->shopNameOnly('sara@gmail.com', ['password' => 'other-pass-1']))
            ->assertSessionHasNoErrors();
        $account = User::where('email', 'sara@gmail.com')->firstOrFail();
        $this->get('/verify-email')->assertOk();
        $otherSession = session()->all();
        $this->app['auth']->forgetGuards();
        $this->flushSession();

        // The owner of the address: Google refuses and names "Forgot your password?".
        $this->mockGoogleUser('sara@gmail.com', true);
        $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHasErrors('google');
        $this->post('/forgot-password', ['email' => 'sara@gmail.com'])->assertSessionHasNoErrors();
        Notification::assertSentTo($account, ResetPassword::class, function ($notification) {
            $this->post('/reset-password', [
                'token' => $notification->token, 'email' => 'sara@gmail.com',
                'password' => 'owner-pass-1', 'password_confirmation' => 'owner-pass-1',
            ])->assertSessionHasNoErrors();
            return true;
        });
        $this->assertNotNull($account->fresh()->email_verified_at);
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get('/auth/google/callback')->assertRedirect(RouteServiceProvider::HOME);

        // The session of the other person ends at its next request (AuthenticateSession).
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->withSession($otherSession)->get('/inventory')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertSame('sara@gmail.com', $account->fresh()->email);
    }

    public function test_an_unconfirmed_account_that_an_owner_added_is_not_linked_by_google(): void
    {
        $owner = $this->account('owner@example.com');
        $cashier = $this->account('sara@gmail.com', [
            'role' => 'Cashier', 'business_id' => $owner->business_id, 'email_verified_at' => null,
        ]);
        $this->mockGoogleUser('sara@gmail.com', true);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => 'This account has not confirmed its email address yet. Open the link in the email from CornerTill, or use "Forgot your password?".']);

        $this->assertGuest();
        $this->assertNull($cashier->fresh()->email_verified_at);
        $this->assertSame($cashier->password, $cashier->fresh()->password);
    }

    public function test_an_owner_who_changed_the_email_is_not_linked_by_google(): void
    {
        // A confirmed owner with an empty business changes the email to an address with a
        // typo, and another person owns that address.
        $owner = $this->account('owner@example.com');
        $this->actingAs($owner)->from('/profile')
            ->patch('/profile', ['name' => $owner->name, 'email' => 'sara@gmail.com'])
            ->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->app['auth']->forgetGuards();
        $this->mockGoogleUser('sara@gmail.com', true);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('google');

        $this->assertGuest();
        $this->assertTrue(Hash::check('asdfasdf', $owner->fresh()->password));
    }

    public function test_a_confirmed_account_that_an_owner_added_signs_in_with_google(): void
    {
        $owner = $this->account('owner@example.com');
        $cashier = $this->account('sara@gmail.com', ['role' => 'Cashier', 'business_id' => $owner->business_id]);
        $this->mockGoogleUser('sara@gmail.com', true);

        $this->get('/auth/google/callback')->assertRedirect(RouteServiceProvider::HOME);

        $this->assertAuthenticatedAs($cashier);
        $this->assertSame($cashier->password, $cashier->fresh()->password);
    }

    public function test_google_must_own_the_email_address_to_sign_in_an_account(): void
    {
        // `email_verified` is true, but the address is not a Gmail or Workspace address:
        // the mailbox can have another owner now (for example a former employee).
        $user = $this->account('manager@shop.example');
        $this->mockGoogleUser('manager@shop.example', true);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => 'CornerTill cannot sign you in with Google for this email address. Log in with your email and password, or contact support@kaflabs.com.']);

        $this->assertGuest();
        $this->assertSame($user->password, $user->fresh()->password);
    }

    public function test_a_google_workspace_account_signs_in(): void
    {
        $user = $this->account('manager@shop.example');
        $this->mockGoogleUser('manager@shop.example', true, 'Manager', ['hd' => 'shop.example']);

        $this->get('/auth/google/callback')->assertRedirect(RouteServiceProvider::HOME);

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_new_address_that_google_does_not_own_keeps_the_password_and_the_confirmation(): void
    {
        $this->mockGoogleUser('sara@mail.example', true);
        $this->get('/auth/google/callback')->assertRedirect(route('register'));
        $this->get('/register')->assertInertia(fn (Assert $page) => $page
            ->where('oauth.confirmed', false)
            ->where('oauth.passwordless', false));

        $this->post('/register', $this->shopNameOnly('sara@mail.example'))->assertSessionHasErrors('password');
        $this->post('/register', $this->shopNameOnly('sara@mail.example', ['password' => 'asdfasdf']))
            ->assertSessionHasNoErrors();

        $user = User::where('email', 'sara@mail.example')->firstOrFail();
        $this->assertNull($user->email_verified_at);
        $this->assertTrue($user->has_password);
    }

    public function test_an_address_that_only_looks_the_same_does_not_sign_in(): void
    {
        // MySQL (utf8mb4_unicode_ci) finds "sara@gmäil.com" for "sara@gmail.com"; SQLite
        // does not. On both, the other account does not sign in.
        $other = $this->account('sara@gmäil.com');
        $this->mockGoogleUser('sara@gmail.com', true);

        $response = $this->get('/auth/google/callback');

        $this->assertGuest();
        $this->assertNotSame(url(RouteServiceProvider::HOME), $response->headers->get('Location'));
        if (DB::getDriverName() === 'mysql')
            $response->assertRedirect(route('login'))->assertSessionHasErrors(['google' => 'CornerTill cannot sign you in with Google for this email address. Log in with your email and password, or contact support@kaflabs.com.']);
        $this->assertSame($other->password, $other->fresh()->password);
        $this->assertSame('sara@gmäil.com', $other->fresh()->email);
    }

    public function test_only_the_same_address_is_the_same_account(): void
    {
        // The comparison after the query (the database collation can find more).
        $candidates = [new User(['email' => 'sara@gmäil.com']), new User(['email' => 'strasse@gmail.com']), new User(['email' => 'Sara@Gmail.com'])];
        $this->assertSame('Sara@Gmail.com', OAuthRegister::sameEmail($candidates, 'sara@gmail.com')?->email);
        $this->assertNull(OAuthRegister::sameEmail([new User(['email' => 'sara@gmäil.com'])], 'sara@gmail.com'));
        $this->assertNull(OAuthRegister::sameEmail([new User(['email' => 'strasse@gmail.com'])], 'straße@gmail.com'));
        // U+212A KELVIN SIGN: mb_strtolower() makes it "k".
        $this->assertNull(OAuthRegister::sameEmail([new User(['email' => "\u{212A}ate@gmail.com"])], 'kate@gmail.com'));
    }

    public function test_google_owns_only_gmail_and_workspace_addresses(): void
    {
        $this->assertTrue(OAuthRegister::googleOwnsEmail(['email_verified' => true], 'sara@gmail.com'));
        $this->assertTrue(OAuthRegister::googleOwnsEmail(['email_verified' => true], 'Sara@GoogleMail.com'));
        $this->assertTrue(OAuthRegister::googleOwnsEmail(['email_verified' => true, 'hd' => 'shop.example'], 'sara@shop.example'));
        $this->assertFalse(OAuthRegister::googleOwnsEmail(['email_verified' => false], 'sara@gmail.com'));
        $this->assertFalse(OAuthRegister::googleOwnsEmail([], 'sara@gmail.com'));
        $this->assertFalse(OAuthRegister::googleOwnsEmail(['email_verified' => true], 'sara@mail.example'));
        $this->assertFalse(OAuthRegister::googleOwnsEmail(['email_verified' => true, 'hd' => ''], 'sara@mail.example'));
        $this->assertFalse(OAuthRegister::googleOwnsEmail(['email_verified' => true], 'sara@gmail.com.example'));
    }

    public function test_an_account_of_a_deleted_business_is_not_signed_in_by_google(): void
    {
        $user = $this->account('sara@gmail.com');
        // As in the settings: the business and its accounts are deleted.
        $this->actingAs($user)->delete(route('business.destroy', $user->business_id), ['password' => 'asdfasdf'])
            ->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();
        $this->assertTrue($user->fresh()->trashed());
        $this->mockGoogleUser('sara@gmail.com', true);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => Business::withTrashed()->find($user->business_id)->deletedMessage()]);

        $this->assertGuest();
    }

    public function test_a_deleted_account_is_not_signed_in_by_google(): void
    {
        $user = $this->account('sara@gmail.com');
        $user->delete();
        $this->mockGoogleUser('sara@gmail.com', true);

        $this->get('/auth/google/callback')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['google' => 'This account is deleted. The owner of the business can restore it.']);

        $this->assertGuest();
    }

    public function test_has_password_goes_only_to_the_signed_in_user(): void
    {
        $user = $this->account('sara@gmail.com', ['has_password' => false]);
        // A recent bill: a guest opens a receipt for 180 days (BillPolicy).
        $bill = Bill::factory()->create([
            'business_id' => $user->business_id, 'createdBy_id' => $user->id,
            'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
        ]);

        // A receipt link is public: the account of the cashier is not there.
        $this->withoutVite()->get('/bill/' . $bill->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('bill.cashier', $user->name)->missing('bill.created_by')->missing('auth.user.has_password'));

        $this->actingAs($user)->get('/profile')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('auth.user.has_password', false));
    }

    public function test_the_login_page_has_the_google_button_switch(): void
    {
        $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Authenticating/Login')
            ->where('features.social.google', true));

        // The button opens the same Google redirect as the sign-up page.
        $location = $this->get('/auth/google/redirect')->headers->get('Location');
        $this->assertStringContainsString('accounts.google.com', $location);
    }

    public function test_a_google_only_account_gets_the_normal_answer_on_the_password_login(): void
    {
        $this->mockGoogleUser('sara@gmail.com', true);
        $this->get('/auth/google/callback');
        $this->post('/register', $this->shopNameOnly('sara@gmail.com'))->assertSessionHasNoErrors();
        $this->post('/logout');
        $this->assertGuest();

        $this->post('/login', ['email' => 'sara@gmail.com', 'password' => 'asdfasdf'])
            ->assertRedirect()
            ->assertSessionHasErrors(['email' => trans('auth.failed')]);
        $this->assertGuest();
    }

    public function test_a_google_only_account_chooses_its_first_password_in_the_profile(): void
    {
        $this->mockGoogleUser('sara@gmail.com', true);
        $this->get('/auth/google/callback');
        $this->post('/register', $this->shopNameOnly('sara@gmail.com'))->assertSessionHasNoErrors();
        $user = User::where('email', 'sara@gmail.com')->firstOrFail();

        // No password yet: the business cannot be deleted, and nothing changes.
        $this->delete(route('business.destroy', $user->business_id), ['password' => 'anything'])
            ->assertSessionHasErrors(['password' => 'Your account has no password yet. To delete the business, first choose a password in your profile.']);
        $this->assertFalse($user->business->fresh()->trashed());

        // No password yet: the email cannot change (Google sign-in uses it).
        $this->from('/profile')->patch('/profile', ['name' => 'Sara Ali', 'email' => 'other@example.com'])
            ->assertSessionHasErrors(['email' => 'An account without a password cannot change its email address. First choose a password in the profile.']);
        $this->assertSame('sara@gmail.com', $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);

        // The first password needs no current password.
        $this->from('/profile')->put('/password', ['password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
            ->assertSessionHasNoErrors()->assertRedirect('/profile');
        $this->assertTrue($user->fresh()->has_password);
        $this->assertTrue(Hash::check('new-password-1', $user->fresh()->password));

        $this->from('/profile')->patch('/profile', ['name' => 'Sara Ali', 'email' => 'other@example.com'])
            ->assertSessionHasNoErrors();
        $this->assertSame('other@example.com', $user->fresh()->email);

        // The next change needs the current password again.
        $this->from('/profile')->put('/password', ['password' => 'new-password-2', 'password_confirmation' => 'new-password-2'])
            ->assertSessionHasErrors('current_password');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_google_only_account_can_set_a_password_with_the_reset_link(): void
    {
        Notification::fake();
        $this->mockGoogleUser('sara@gmail.com', true);
        $this->get('/auth/google/callback');
        $this->post('/register', $this->shopNameOnly('sara@gmail.com'))->assertSessionHasNoErrors();
        $this->post('/logout');
        $user = User::where('email', 'sara@gmail.com')->firstOrFail();

        $this->post('/forgot-password', ['email' => 'sara@gmail.com'])->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => 'sara@gmail.com',
                'password' => 'new-password-1',
                'password_confirmation' => 'new-password-1',
            ])->assertSessionHasNoErrors();

            return true;
        });

        $this->assertTrue($user->fresh()->has_password);

        $this->post('/logout');
        $this->post('/login', ['email' => 'sara@gmail.com', 'password' => 'new-password-1'])
            ->assertRedirect(RouteServiceProvider::HOME);
        $this->assertAuthenticatedAs($user);
    }
}
