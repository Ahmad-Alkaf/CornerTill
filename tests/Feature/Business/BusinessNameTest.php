<?php

namespace Tests\Feature\Business;

use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessNameTest extends TestCase
{
    use RefreshDatabase;

    private function ownerOf(string $businessName): User
    {
        $owner = User::factory()->create(['role' => 'Owner', 'email_verified_at' => now(), 'deleted_at' => null]);
        $owner->business->update(['name' => $businessName]);
        return $owner;
    }

    private function signUp(string $businessName): \Illuminate\Testing\TestResponse
    {
        return $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'role' => 'Owner',
            'password' => 'asdfasdf',
            'business' => ['name' => $businessName],
        ]);
    }

    public function test_a_shop_can_sign_up_with_the_name_of_another_shop(): void
    {
        $this->ownerOf('Corner Shop');

        $this->signUp('Corner Shop')->assertSessionHasNoErrors();

        $this->assertAuthenticated();
        $this->assertSame(2, Business::where('name', 'Corner Shop')->count());
    }

    public function test_an_owner_can_rename_the_shop_to_the_name_of_another_shop(): void
    {
        $this->ownerOf('Corner Shop');
        $owner = $this->ownerOf('My Shop');

        $this->actingAs($owner)
            ->patch(route('business.update', $owner->business_id), ['name' => 'Corner Shop'])
            ->assertSessionHasNoErrors();

        $this->assertSame('Corner Shop', $owner->business->fresh()->name);
    }

    public function test_the_error_message_names_the_business_name_field(): void
    {
        $this->signUp('AB')
            ->assertSessionHasErrors(['business.name' => 'The business name field must be at least 3 characters.']);

        $this->withUnencryptedCookie('i18next', 'ar')->signUp('AB')
            ->assertSessionHasErrors(['business.name' => 'يجب أن يكون طول حقل اسم المتجر 3 أحرف على الأقل.']);
    }
}
