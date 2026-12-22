<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The work of a shop after its first sale: find and edit a bill, and change the stock.
 */
class DailyWorkTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.payments_enabled' => false]);
        $this->travelTo('2026-06-15 12:00:00');
        $this->owner = User::factory()->create(['role' => 'Owner', 'email_verified_at' => now(), 'deleted_at' => null]);
    }

    private function product(string $name, ?int $stock): Product
    {
        return Product::factory()->create([
            'name' => $name, 'price' => 2, 'stock' => $stock, 'img' => null, 'barcode' => null, 'description' => null,
            'business_id' => $this->owner->business_id, 'createdBy_id' => $this->owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function sell(Product $product, int $quantity): Bill
    {
        $this->actingAs($this->owner)->post(route('bill.store'), [
            'cashReceived' => null,
            'bill_details' => [['product_id' => $product->id, 'quantity' => $quantity]],
        ])->assertSessionHasNoErrors();
        return Bill::findOrFail(session('createdUpdatedBillId'));
    }

    /** The page keeps the cart when it gets no bill ID: a saved bill must always bring its ID. */
    public function test_the_checkout_gets_the_id_of_a_saved_bill_when_another_tab_used_the_flash_data(): void
    {
        $response = $this->actingAs($this->owner)->post(route('bill.store'), [
            'cashReceived' => null,
            'bill_details' => [['product_id' => $this->product('Apple', 5)->id, 'quantity' => 1]],
        ]);
        $bill = Bill::sole();

        // The second tab loads two pages before the first tab follows the redirect.
        $this->get(route('product.index'))->assertOk();
        $this->get(route('product.index'))->assertOk();
        $this->assertNull(session('createdUpdatedBillId'));

        $this->get($response->headers->get('Location'))->assertInertia(fn (Assert $page) => $page
            ->component('Authenticated/Checkout/index')->where('createdUpdatedBillId', $bill->id)->etc());
        $this->get(route('bill.create'))->assertInertia(fn (Assert $page) => $page
            ->where('createdUpdatedBillId', null)->etc());
    }

    public function test_the_edit_page_of_a_bill_counts_its_items_as_stock(): void
    {
        $last = $this->product('Last ones', 3);
        $other = $this->product('Other', 4);
        $uncounted = $this->product('Uncounted', null);
        $bill = $this->sell($last, 3);
        $this->assertSame(0, $last->fresh()->stock);

        $this->actingAs($this->owner)->get(route('bill.edit', $bill))->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('bill.bill_details.0.product.stock', 3)
                ->where('products.data', fn ($products) => $products->pluck('stock', 'id')->all() == [
                    $last->id => 3, $other->id => 4, $uncounted->id => null,
                ])
                ->etc());
        $this->assertSame(0, $last->fresh()->stock);

        // The checkout of a new bill shows the stock as it is.
        $this->get(route('bill.create'))->assertInertia(fn (Assert $page) => $page
            ->where('products.data', fn ($products) => $products->pluck('stock', 'id')[$last->id] === 0)
            ->etc());
    }

    public function test_the_edit_page_permits_the_quantity_of_the_bill_when_the_stock_is_below_zero(): void
    {
        $product = $this->product('Apple', 1);
        $bill = $this->sell($product, 4);
        $this->assertSame(-3, $product->fresh()->stock);

        $this->actingAs($this->owner)->get(route('bill.edit', $bill))
            ->assertInertia(fn (Assert $page) => $page->where('bill.bill_details.0.product.stock', 4)->etc());
    }

    public function test_a_sale_with_a_deleted_product_names_the_problem(): void
    {
        $product = $this->product('Apple', 5);
        $deleted = $this->product('Deleted', 5);
        $deleted->delete();

        $this->actingAs($this->owner)->post(route('bill.store'), [
            'cashReceived' => null,
            'bill_details' => [
                ['product_id' => $product->id, 'quantity' => 1],
                ['product_id' => $deleted->id, 'quantity' => 1],
            ],
        ])->assertSessionHasErrors(['serverError' => 'A product in this bill does not exist. Remove it from the bill and try again.']);
        $this->assertSame(0, Bill::count());
        $this->assertSame(5, $product->fresh()->stock);
    }

    public function test_a_bill_is_found_by_the_number_that_the_pages_show(): void
    {
        $product = $this->product('Apple', null);
        $bill = $this->sell($product, 1);
        $this->sell($product, 1);
        $shown = substr($bill->id, -8);

        foreach (['#' . $shown, $shown, ' #' . $shown . ' ', $bill->id] as $search)
            $this->actingAs($this->owner)->get(route('bill.index', ['search' => $search]))
                ->assertInertia(fn (Assert $page) => $page
                    ->has('bills.data', 1)
                    ->where('bills.data.0.id', $bill->id)
                    ->etc());
    }

    public function test_update_stock_adds_to_the_stock_of_this_moment(): void
    {
        $product = $this->product('Apple', 10);
        // The inventory page is open with stock 10. Then 4 items are sold.
        $this->sell($product, 4);

        $this->actingAs($this->owner)->patch(route('product.update', $product), ['stockChange' => 5])
            ->assertSessionHasNoErrors();
        $this->assertSame(11, $product->fresh()->stock);

        $this->patch(route('product.update', $product), ['stockChange' => -2])->assertSessionHasNoErrors();
        $this->assertSame(9, $product->fresh()->stock);

        $this->patch(route('product.update', $product), ['stockChange' => -10])->assertSessionHasErrors('stock');
        $this->patch(route('product.update', $product), ['stockChange' => 9991])->assertSessionHasErrors('stock');
        $this->patch(route('product.update', $product), ['stockChange' => '1.5'])->assertSessionHasErrors('stock');
        $this->assertSame(9, $product->fresh()->stock);
    }

    public function test_update_stock_with_zero_keeps_a_product_without_a_stock_count(): void
    {
        $product = $this->product('Apple', null);

        $this->actingAs($this->owner)->patch(route('product.update', $product), ['stockChange' => 0])
            ->assertSessionHasNoErrors();
        $this->assertNull($product->fresh()->stock);

        $this->patch(route('product.update', $product), ['stockChange' => 3])->assertSessionHasNoErrors();
        $this->assertSame(3, $product->fresh()->stock);
    }

    public function test_a_product_that_was_sold_more_than_counted_can_be_edited_and_refilled(): void
    {
        $product = $this->product('Apple', 1);
        $this->sell($product, 4);
        $this->assertSame(-3, $product->fresh()->stock);

        $this->actingAs($this->owner)->patch(route('product.update', $product), ['price' => 5, 'stock' => -3])
            ->assertSessionHasNoErrors();
        $this->assertSame(5.0, $product->fresh()->price);

        $this->patch(route('product.update', $product), ['stockChange' => 2])->assertSessionHasNoErrors();
        $this->assertSame(-1, $product->fresh()->stock);
        $this->patch(route('product.update', $product), ['stockChange' => -1])->assertSessionHasErrors('stock');
    }

    /** Another till sells 1 item each time after this request read the product. */
    public function test_a_sale_at_the_same_time_keeps_its_effect_on_the_stock(): void
    {
        $product = $this->product('Apple', 100);
        $sold = 0;
        Product::retrieved(function () use (&$sold) {
            $sold++;
            DB::table('products')->decrement('stock');
        });
        $stock = fn () => (int) DB::table('products')->where('id', $product->id)->value('stock');

        $this->actingAs($this->owner)->patch(route('product.update', $product), ['stockChange' => 10])
            ->assertSessionHasNoErrors();
        $this->assertGreaterThan(0, $sold);
        $this->assertSame(110 - $sold, $stock());

        $bill = $this->sell($product, 5);
        $this->assertSame(105 - $sold, $stock());

        $this->delete(route('bill.destroy', $bill))->assertSessionHasNoErrors();
        $this->assertSame(110 - $sold, $stock());
    }
}
