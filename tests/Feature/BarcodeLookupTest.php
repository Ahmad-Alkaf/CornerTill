<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Checkout adds the product of a scanned barcode from this lookup, not from
 * the filtered product list: a scanner sends Enter right after the digits,
 * before that list arrives.
 */
class BarcodeLookupTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.payments_enabled' => false]);
        $this->owner = User::factory()->create([
            'role' => 'Owner',
            'email_verified_at' => now(),
            'deleted_at' => null,
        ]);
    }

    private function product(string $barcode, ?User $owner = null): Product
    {
        $owner ??= $this->owner;

        return Product::factory()->create([
            'business_id' => $owner->business_id,
            'createdBy_id' => $owner->id,
            'barcode' => $barcode,
        ]);
    }

    private function lookUp(string $barcode)
    {
        return $this->actingAs($this->owner)->getJson(route('product.barcode', $barcode));
    }

    public function test_the_exact_barcode_gives_its_product(): void
    {
        $soap = $this->product('7700000000011');
        $this->product('7700000000028');

        $this->lookUp('7700000000011')->assertOk()
            ->assertJsonPath('id', $soap->id)
            ->assertJsonPath('barcode', '7700000000011');
    }

    public function test_the_exact_barcode_wins_over_a_longer_barcode_with_the_same_start(): void
    {
        $short = $this->product('123');
        $this->product('1234');

        $this->lookUp('123')->assertOk()->assertJsonPath('id', $short->id);
    }

    public function test_the_start_of_one_barcode_gives_its_product(): void
    {
        $soap = $this->product('7700000000011');
        $this->product('8800000000014');

        $this->lookUp('77000')->assertOk()->assertJsonPath('id', $soap->id);
    }

    public function test_no_product_or_more_than_one_product_gives_not_found(): void
    {
        $this->product('7700000000011');
        $this->product('7700000000028');
        $this->product('5550000000017');
        $this->product('5550000000017');

        $this->lookUp('999')->assertNotFound();
        $this->lookUp('770000000')->assertNotFound();
        $this->lookUp('5550000000017')->assertNotFound();
    }

    public function test_a_product_of_another_business_is_not_found(): void
    {
        $other = User::factory()->create(['email_verified_at' => now(), 'deleted_at' => null]);
        $this->product('6600000000013', $other);

        $this->lookUp('6600000000013')->assertNotFound();
        $this->lookUp('66')->assertNotFound();
    }

    public function test_like_wildcards_in_the_input_are_plain_characters(): void
    {
        $this->product('123');

        $this->lookUp('_23')->assertNotFound();
        $this->lookUp('%')->assertNotFound();
        $this->lookUp('1%')->assertNotFound();
    }

    public function test_a_guest_gets_no_product(): void
    {
        $this->product('7700000000011');

        $this->getJson(route('product.barcode', '7700000000011'))->assertUnauthorized();
    }
}
