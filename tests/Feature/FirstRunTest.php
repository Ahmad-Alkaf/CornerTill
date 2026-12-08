<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * A new store sees the first-run card on the dashboard until it has a product and a
 * sale, and can clear the city, address, and phone in the business settings.
 */
class FirstRunTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.payments_enabled' => false]);
        $this->travelTo('2026-06-15 12:00:00');

        // The dashboard uses MySQL date functions; the tests run on SQLite.
        if (DB::connection()->getDriverName() === 'sqlite') {
            $pdo = DB::connection()->getPdo();
            $functions = [
                'DAY' => fn ($d) => $d === null ? null : (int) date('j', strtotime($d)),
                'MONTH' => fn ($d) => $d === null ? null : (int) date('n', strtotime($d)),
                'DAYOFWEEK' => fn ($d) => $d === null ? null : (int) date('w', strtotime($d)) + 1,
            ];
            foreach ($functions as $name => $callback) {
                if (method_exists($pdo, 'createFunction'))
                    $pdo->createFunction($name, $callback, 1);
                else
                    $pdo->sqliteCreateFunction($name, $callback, 1);
            }
        }

        $business = Business::create([
            'name' => 'Corner Shop', 'country' => 'Saudi Arabia', 'currency' => '$',
            'taxPercent' => 0, 'countryCallingCode' => '+966',
        ]);
        $this->owner = User::factory()->create([
            'role' => 'Owner', 'business_id' => $business->id, 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null,
        ]);
    }

    private function assertFirstRun(bool $hasProduct, bool $hasBill): void
    {
        $this->actingAs($this->owner)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Authenticated/Dashboard/index')
                ->where('dashboard.firstRun.hasProduct', $hasProduct)
                ->where('dashboard.firstRun.hasBill', $hasBill)
                ->etc());
    }

    public function test_the_first_run_flags_follow_the_first_product_and_the_first_sale(): void
    {
        $this->assertFirstRun(false, false);

        $product = Product::factory()->create([
            'name' => 'Apple', 'price' => 7, 'stock' => null, 'img' => null, 'barcode' => null, 'description' => null,
            'business_id' => $this->owner->business_id, 'createdBy_id' => $this->owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertFirstRun(true, false);

        $this->actingAs($this->owner)->post(route('bill.store'), [
            'cashReceived' => null,
            'bill_details' => [['product_id' => $product->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, Bill::count());
        $this->assertFirstRun(true, true);
    }

    public function test_the_owner_can_clear_the_city_address_and_phone(): void
    {
        $business = $this->owner->business;
        $business->update(['city' => 'Makkah', 'address' => 'Ray', 'phone' => '555555555']);

        $this->actingAs($this->owner)->patch(route('business.update', $business->id), [
            'country' => '',
            'city' => '',
            'address' => '',
            'phone' => '',
            'countryCallingCode' => '',
        ])->assertSessionHasNoErrors();

        $business->refresh();
        $this->assertNull($business->city);
        $this->assertNull($business->address);
        $this->assertNull($business->phone);
        $this->assertSame('', $business->country);
        $this->assertSame('', $business->countryCallingCode);
    }

    public function test_the_page_links_of_the_inventory_do_not_keep_the_new_product_switch(): void
    {
        $this->actingAs($this->owner)->get(route('product.index', ['new' => 'product', 'search' => 'a']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('products.first_page_url', fn ($url) => !str_contains($url, 'new=') && str_contains($url, 'search=a'))
                ->etc());
    }
}
