<?php

namespace Tests\Feature\Auth;

use App\Models\Business;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use App\Support\Currency;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /** The fields of the short sign-up form; the browser adds the country, currency, and phone code. */
    private function shortForm(array $business = [], array $user = []): array
    {
        return [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'role' => 'Owner',
            'password' => 'asdfasdf',
            ...$user,
            'business' => [
                'name' => 'Corner Shop',
                'country' => 'Saudi Arabia',
                'currency' => Currency::SAUDI_RIYAL_SIGN,
                'countryCallingCode' => '+966',
                ...$business,
            ],
        ];
    }

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register_with_the_short_form(): void
    {
        $response = $this->post('/register', $this->shortForm());

        $this->assertAuthenticated();
        $response->assertSessionHasNoErrors()->assertRedirect(RouteServiceProvider::HOME);

        $business = User::where('email', 'test@example.com')->firstOrFail()->business;
        $this->assertSame('Corner Shop', $business->name);
        $this->assertSame('Saudi Arabia', $business->country);
        $this->assertSame(Currency::SAUDI_RIYAL_SIGN, $business->currency);
        $this->assertSame('+966', $business->countryCallingCode);
        $this->assertSame(0.0, $business->taxPercent);
        $this->assertNull($business->city);
        $this->assertNull($business->address);
        $this->assertNull($business->phone);
    }

    public function test_the_server_gives_defaults_when_the_browser_sends_only_the_business_name(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'role' => 'Owner',
            'password' => 'asdfasdf',
            'business' => ['name' => 'Corner Shop'],
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect(RouteServiceProvider::HOME);
        $business = Business::where('name', 'Corner Shop')->firstOrFail();
        $this->assertSame('', $business->country);
        $this->assertSame('$', $business->currency);
        $this->assertSame('', $business->countryCallingCode);
        $this->assertSame(0.0, $business->taxPercent);
    }

    public function test_a_browser_value_that_is_not_valid_gets_the_default(): void
    {
        // The form has no field for these values, so an error there would block the sign-up.
        $response = $this->post('/register', $this->shortForm([
            'country' => str_repeat('a', 51),
            'currency' => 'Rs  රු',
            'countryCallingCode' => ['+94'],
        ]));

        $response->assertSessionHasNoErrors()->assertRedirect(RouteServiceProvider::HOME);
        $business = Business::where('name', 'Corner Shop')->firstOrFail();
        $this->assertSame('', $business->country);
        $this->assertSame('$', $business->currency);
        $this->assertSame('', $business->countryCallingCode);
    }

    public function test_two_businesses_without_a_phone_can_register(): void
    {
        $this->post('/register', $this->shortForm())->assertSessionHasNoErrors();
        auth()->logout();

        $this->post('/register', $this->shortForm(
            ['name' => 'Second Shop'],
            ['email' => 'second@example.com'],
        ))->assertSessionHasNoErrors();

        $this->assertSame(2, Business::whereNull('phone')->count());
    }

    public function test_the_business_name_and_the_password_are_required(): void
    {
        $this->post('/register', $this->shortForm(['name' => ''], ['password' => '']))
            ->assertSessionHasErrors(['business.name', 'password']);

        $this->assertGuest();
    }

    public function test_the_old_long_form_still_registers(): void
    {
        // A browser can still have the old page open: it sends all fields and the confirmation.
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'role' => 'Owner',
            'password' => 'asdfasdf',
            'password_confirmation' => 'asdfasdf',
            'business' => [
                'name' => 'Corner Shop',
                'logo' => null,
                'country' => 'Saudi Arabia',
                'city' => 'Makkah',
                'address' => 'Ray',
                'currency' => 'ريال',
                'phone' => '555555555',
                'countryCallingCode' => '+966',
                'taxPercent' => 0.15,
                'taxIdentificationNumber' => null,
            ]
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(RouteServiceProvider::HOME);
        $business = Business::where('name', 'Corner Shop')->firstOrFail();
        $this->assertSame('Makkah', $business->city);
        $this->assertSame('555555555', $business->phone);
        $this->assertSame(0.15, $business->taxPercent);
    }
}
