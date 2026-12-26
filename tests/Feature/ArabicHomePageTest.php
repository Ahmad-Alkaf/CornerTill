<?php

namespace Tests\Feature;

use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The home page has one URL for each language: / (English) and /ar (Arabic).
 * Search engines send no cookie and no Accept-Language, so /ar is Arabic in
 * the server HTML whatever the request sends. Both URLs list both language
 * versions (hreflang), and / still follows the cookie and Accept-Language of
 * the visitor, with no redirect.
 */
class ArabicHomePageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['app.name' => 'CornerTill']);
    }

    public function test_arabic_home_page_is_arabic_in_the_server_html(): void
    {
        $url = url('/ar');

        $this->get('/ar')->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee("<title inertia>تطبيق نقاط البيع\u{202F}-\u{202F}كورنر تِل</title>", false)
            ->assertSee('<meta name="description" content="نظام نقاط بيع للمتاجر الصغيرة. المخزون، والبيع بالباركود، والإيصالات، ولوحة للمبيعات. بالعربية والإنجليزية.">', false)
            ->assertSee('<link rel="canonical" href="' . $url . '">', false)
            ->assertSee('<meta property="og:url" content="' . $url . '">', false)
            ->assertSee('<meta property="og:locale" content="ar_AR">', false)
            ->assertDontSee('name="robots"', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->component('Guest/Welcome/index'));
    }

    public function test_arabic_home_page_ignores_the_cookie_and_accept_language(): void
    {
        $this->withUnencryptedCookie('i18next', 'en')
            ->withHeader('Accept-Language', 'en-US,en;q=0.9')
            ->get('/ar')->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('<meta property="og:locale" content="ar_AR">', false);
    }

    public function test_english_home_page_is_english_without_cookie_and_accept_language(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee("<title inertia>Point of Sale App\u{202F}-\u{202F}CornerTill</title>", false)
            ->assertSee('<link rel="canonical" href="' . url('/') . '/">', false)
            ->assertSee('<meta property="og:locale" content="en_US">', false);
    }

    public function test_home_page_still_follows_an_arabic_browser_with_no_redirect(): void
    {
        $this->withHeader('Accept-Language', 'ar-SA,ar;q=0.9')
            ->get('/')->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('<link rel="canonical" href="' . url('/') . '/">', false);
    }

    public function test_home_page_still_follows_the_saved_language_with_no_redirect(): void
    {
        $this->withUnencryptedCookie('i18next', 'ar')
            ->get('/')->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false);
    }

    public static function homeRequests(): array
    {
        return [
            'English URL' => ['/', []],
            'English URL, Arabic browser' => ['/', ['Accept-Language' => 'ar']],
            'Arabic URL' => ['/ar', []],
            'Arabic URL, English browser' => ['/ar', ['Accept-Language' => 'en']],
        ];
    }

    #[DataProvider('homeRequests')]
    public function test_both_home_urls_list_all_language_versions(string $path, array $headers): void
    {
        $html = $this->withHeaders($headers)->get($path)->assertOk()->getContent();

        preg_match_all('/<link rel="alternate" hreflang="([^"]+)" href="([^"]+)">/', $html, $links, PREG_SET_ORDER);
        $alternates = [];
        foreach ($links as [, $hreflang, $href]) {
            $alternates[$hreflang] = $href;
        }

        $this->assertSame([
            'en' => url('/') . '/',
            'ar' => url('/ar'),
            'x-default' => url('/') . '/',
        ], $alternates);
        $this->assertSame(3, substr_count($html, 'hreflang='));
    }

    public function test_other_pages_have_no_language_versions(): void
    {
        foreach (['/privacy-policy', '/terms-and-conditions', '/login'] as $path) {
            $this->get($path)->assertOk()->assertDontSee('hreflang=', false);
        }
    }

    public function test_signed_in_user_goes_to_the_dashboard(): void
    {
        $user = User::factory()->create(['role' => 'Owner', 'email_verified_at' => now(), 'deleted_at' => null]);

        $this->actingAs($user)->get('/ar')->assertRedirect(RouteServiceProvider::HOME);
    }
}
