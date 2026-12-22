<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * One cart makes one bill, also when it is submitted again after a lost answer, and
 * a bill gives its quantities back to the stock one time.
 */
class OneBillTest extends TestCase
{
    use RefreshDatabase;

    private const ID = '01jxs0000000000000000000aa';

    private User $owner;
    private Product $apple;
    private Product $bread;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.payments_enabled' => false]);
        $this->travelTo('2026-06-15 12:00:00');
        $this->owner = User::factory()->create(['role' => 'Owner', 'email_verified_at' => now(), 'deleted_at' => null]);
        [$this->apple, $this->bread] = [$this->product('Apple'), $this->product('Bread')];
        $this->actingAs($this->owner);
    }

    private function product(string $name): Product
    {
        return Product::factory()->create([
            'name' => $name, 'price' => 2, 'stock' => 100, 'img' => null, 'barcode' => null, 'description' => null,
            'business_id' => $this->owner->business_id, 'createdBy_id' => $this->owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function submit(int $apples, array $more = [], int $breads = 0): TestResponse
    {
        return $this->post(route('bill.store'), $more + [
            'cashReceived' => 20,
            'bill_details' => array_merge(
                [['product_id' => $this->apple->id, 'quantity' => $apples]],
                $breads ? [['product_id' => $this->bread->id, 'quantity' => $breads]] : [],
            ),
        ]);
    }

    /** Another request does this after the request under test read its first $model. */
    private function meanwhile(string $model, callable $do): void
    {
        $done = false;
        $model::retrieved(function () use (&$done, $do) {
            if ($done) return;
            $done = true;
            $do();
        });
    }

    private function stock(Product $product): int
    {
        return (int) DB::table('products')->where('id', $product->id)->value('stock');
    }

    public function test_the_same_cart_submitted_again_opens_the_saved_bill(): void
    {
        $url = route('bill.create', ['saved' => self::ID]);
        $this->submit(3, ['newId' => self::ID])->assertSessionHasNoErrors()->assertRedirect($url);
        $this->submit(3, ['newId' => self::ID])->assertSessionHasNoErrors()->assertRedirect($url)
            ->assertSessionHas('createdUpdatedBillId', self::ID);

        $this->assertSame(self::ID, Bill::sole()->id);
        $this->assertSame(97, $this->stock($this->apple));
    }

    public function test_the_answer_comes_also_when_the_saved_bill_was_the_last_one_of_the_plan(): void
    {
        $this->submit(3, ['newId' => self::ID])->assertSessionHasNoErrors();
        Gate::before(fn ($user, $ability) => $ability === 'store' ? false : null);

        $this->submit(3)->assertForbidden();
        $this->submit(3, ['newId' => self::ID])->assertRedirect(route('bill.create', ['saved' => self::ID]));
    }

    #[DataProvider('changes')]
    public function test_a_cart_that_changed_after_the_save_gets_a_message(int $apples, array $more, int $breads): void
    {
        $this->submit(3, ['newId' => self::ID])->assertSessionHasNoErrors();

        $this->submit($apples, $more + ['newId' => self::ID], $breads)->assertSessionHasErrors(['serverError', 'newId']);
        $this->assertStringContainsString('#000000aa', session('errors')->first('serverError'));
        $this->assertSame(1, Bill::count());
        $this->assertSame([97, 100], [$this->stock($this->apple), $this->stock($this->bread)]);

        // The page makes a new ID, and the next Submit is one more bill.
        $this->submit($apples, $more + ['newId' => '01jxs0000000000000000000bb'], $breads)->assertSessionHasNoErrors();
        $this->assertSame(2, Bill::count());
    }

    public static function changes(): array
    {
        return [
            'one more item' => [4, [], 0],
            'one more product' => [3, [], 1],
            'another payment' => [3, ['cashReceived' => null], 0],
            'another cash amount' => [3, ['cashReceived' => 20.5], 0],
        ];
    }

    public function test_an_id_of_another_business_is_not_used(): void
    {
        $other = User::factory()->create(['role' => 'Owner', 'email_verified_at' => now(), 'deleted_at' => null]);
        $this->assertNotSame($this->owner->business_id, $other->business_id);
        $foreign = new Bill(['cashReceived' => null, 'business_id' => $other->business_id, 'createdBy_id' => $other->id]);
        $foreign->id = self::ID;
        $foreign->save();

        $this->submit(3, ['newId' => self::ID])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertNotSame(self::ID, session('createdUpdatedBillId'));
        $this->assertSame($this->owner->business_id, Bill::findOrFail(session('createdUpdatedBillId'))->business_id);
        $this->assertSame(0, $foreign->bill_details()->count());
    }

    #[DataProvider('wrongIds')]
    public function test_a_wrong_id_is_refused(mixed $id): void
    {
        $this->submit(3, ['newId' => $id])->assertSessionHasErrors('newId');
        $this->assertSame(0, Bill::count());
    }

    public static function wrongIds(): array
    {
        return [
            'short' => ['01jxs'],
            'upper case' => ['01JXS0000000000000000000AA'],
            'a letter that a ULID does not have' => ['01jxs000000000000000000uaa'],
            'too large' => ['81jxs0000000000000000000aa'],
            'a list' => [['01jxs0000000000000000000aa']],
        ];
    }

    public function test_two_requests_with_the_same_id_at_the_same_moment_make_one_bill(): void
    {
        $this->meanwhile(Product::class, function () {
            $first = new Bill(['cashReceived' => 20, 'business_id' => $this->owner->business_id, 'createdBy_id' => $this->owner->id]);
            $first->id = self::ID;
            $first->save();
            $first->bill_details()->create(['product_id' => $this->apple->id, 'quantity' => 3, 'price' => 2, 'productName' => 'Apple']);
        });

        $this->submit(3, ['newId' => self::ID])->assertSessionHasNoErrors()
            ->assertRedirect(route('bill.create', ['saved' => self::ID]));
        $this->assertSame(1, Bill::count());
        $this->assertSame(97, $this->stock($this->apple));
    }

    public function test_an_update_submitted_again_opens_the_updated_bill(): void
    {
        $this->submit(3)->assertSessionHasNoErrors();
        $old = Bill::sole()->id;

        foreach ([1, 2] as $time)
            $this->submit(5, ['id' => $old, 'newId' => self::ID])->assertSessionHasNoErrors()
                ->assertRedirect(route('bill.create', ['saved' => self::ID]));
        $this->submit(6, ['id' => $old, 'newId' => self::ID])->assertSessionHasErrors('serverError')
            ->assertRedirect(route('bill.index'));

        $this->assertSame(self::ID, Bill::sole()->id);
        $this->assertSame(95, $this->stock($this->apple));
    }

    public function test_an_update_of_a_bill_that_another_request_deleted_gets_a_message(): void
    {
        $this->submit(3)->assertSessionHasNoErrors();
        $old = Bill::sole();

        $this->meanwhile(Product::class, fn () => $old->delete());
        $this->submit(5, ['id' => $old->id])->assertSessionHasErrors('serverError')
            ->assertRedirect(route('bill.index'));
        // And when it was deleted before the request.
        $this->submit(5, ['id' => $old->id, 'newId' => self::ID])->assertSessionHasErrors('serverError')
            ->assertRedirect(route('bill.index'));

        $this->assertSame(0, Bill::count());
        $this->assertSame(100, $this->stock($this->apple));
    }

    public function test_two_deletes_of_a_bill_give_the_stock_back_one_time(): void
    {
        $this->submit(3)->assertSessionHasNoErrors();
        $bill = Bill::sole();

        $this->meanwhile(Bill::class, fn () => Bill::withoutEvents(fn () => Bill::whereKey($bill->id)->delete())
            && DB::table('products')->where('id', $this->apple->id)->increment('stock', 3));
        $this->from(route('bill.index'))->delete(route('bill.destroy', $bill))->assertRedirect(route('bill.index'));
        $this->assertSame(100, $this->stock($this->apple));

        // The bill does not exist any more: the list again, no error page.
        $this->from(route('bill.index'))->delete(route('bill.destroy', $bill->id))
            ->assertStatus(303)->assertRedirect(route('bill.index'));
        $this->assertSame(100, $this->stock($this->apple));
    }
}
