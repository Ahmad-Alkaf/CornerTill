<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Prices, cash amounts, and tax rates keep the value that the owner entered.
 *
 * SQLite (CI) does not limit the digits of a decimal column; MySQL (production)
 * does. On MySQL these tests failed with the old decimal(8, 2) columns.
 */
class MoneyColumnsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.payments_enabled' => false]);
        $this->owner = User::factory()->create(['role' => 'Owner', 'email_verified_at' => now(), 'deleted_at' => null]);
        $this->owner->business->update(['taxPercent' => 0.15, 'currency' => '$']);
    }

    private function addProduct(string $name, float $price): Product
    {
        $this->actingAs($this->owner)
            ->post(route('product.store'), ['name' => $name, 'price' => $price, 'stock' => null, 'barcode' => null])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        return Product::where('business_id', $this->owner->business_id)->where('name', $name)->firstOrFail();
    }

    private function sell(Product $product, ?float $cashReceived): Bill
    {
        $this->actingAs($this->owner)
            ->post(route('bill.store'), [
                'cashReceived' => $cashReceived,
                'bill_details' => [['product_id' => $product->id, 'quantity' => 1]],
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('bill.create', ['saved' => session('createdUpdatedBillId')]));

        return Bill::with('bill_details')->findOrFail(session('createdUpdatedBillId'));
    }

    public function test_a_price_and_a_cash_amount_of_a_million_or_more_are_kept(): void
    {
        $generator = $this->addProduct('Generator', 1500000);
        $this->assertSame(1500000.0, $generator->price);

        $bill = $this->sell($generator, 1725000);
        $this->assertSame(1725000.0, $bill->fresh()->cashReceived);
        $this->assertSame(1500000.0, $bill->bill_details[0]->fresh()->price);
    }

    public function test_a_price_with_the_tax_included_shows_the_same_price_at_the_checkout_and_on_the_receipt(): void
    {
        // With 2 decimals each of these prices came back one cent different at 15%.
        foreach ([0.50, 1.50, 11.00, 12.00, 13.00, 35.00] as $i => $priceWithTax) {
            // The product form sends the price without the tax, with 8 decimals.
            $product = $this->addProduct("Product $i", round($priceWithTax / 1.15, 8));
            $this->assertSame($priceWithTax, round($product->price * 1.15, 2), "product price for $priceWithTax");

            $line = $this->sell($product, null)->bill_details[0]->fresh();
            $this->assertSame($priceWithTax, round($line->price * 1.15, 2), "receipt price for $priceWithTax");
        }
    }

    public function test_a_tax_rate_with_a_fraction_of_a_percent_is_kept(): void
    {
        $business = $this->owner->business;
        $this->actingAs($this->owner)
            ->patch(route('business.update', $business->id), ['taxPercent' => 0.075])
            ->assertSessionHasNoErrors();

        $this->assertSame(0.075, $business->fresh()->taxPercent);
    }
}
