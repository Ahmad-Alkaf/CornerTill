<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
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

    /** The page tells which bill the cart has: no "Successfully created" for a bill that was not made. */
    #[DataProvider('payments')]
    public function test_the_same_cart_submitted_again_shows_the_saved_bill(array $payment, bool $samePayment): void
    {
        $this->submit(3, ['newId' => self::ID])->assertSessionHasNoErrors()
            ->assertRedirect(route('bill.create', ['saved' => self::ID]))->assertSessionHas('success');
        $this->get(route('bill.create', ['saved' => self::ID]))
            ->assertInertia(fn (Assert $page) => $page->where('savedBefore', null)->etc());

        // A new price does not change the bill that was saved.
        $this->apple->update(['price' => 9]);
        $this->travel(5)->minutes();
        $url = route('bill.create', ['saved' => self::ID, 'again' => $samePayment ? 'same' : 'payment']);
        $this->submit(3, $payment + ['newId' => self::ID])->assertSessionHasNoErrors()->assertRedirect($url)
            ->assertSessionMissing('success');
        $tax = 1 + Bill::sole()->taxPercent;
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('savedBefore.id', self::ID)
            ->where('savedBefore.total', fn ($total) => abs($total - round(6 * $tax, 2)) < 0.001)
            ->where('savedBefore.cashReceived', fn ($cash) => (float) $cash === 20.0)
            ->where('savedBefore.created_at', '2026-06-15T12:00:00.000000Z')
            ->where('savedBefore.samePayment', $samePayment)
            ->etc());

        $this->assertSame(self::ID, Bill::sole()->id);
        $this->assertSame(97, $this->stock($this->apple));
    }

    public static function payments(): array
    {
        return [
            'the same payment' => [[], true],
            'digital' => [['cashReceived' => null], false],
            'another cash amount' => [['cashReceived' => 20.5], false],
        ];
    }

    public function test_the_page_shows_no_bill_of_another_business(): void
    {
        $this->submit(3, ['newId' => self::ID])->assertSessionHasNoErrors();
        $other = User::factory()->create(['role' => 'Owner', 'email_verified_at' => now(), 'deleted_at' => null]);

        $this->flushSession(); // it holds the password hash of the first user
        foreach ([self::ID, [self::ID]] as $saved)
            $this->actingAs($other)->get(route('bill.create', ['saved' => $saved, 'again' => 'same']))
                ->assertOk()->assertInertia(fn (Assert $page) => $page->where('savedBefore', null)->etc());
    }

    public function test_the_answer_comes_also_when_the_saved_bill_was_the_last_one_of_the_plan(): void
    {
        $this->submit(3, ['newId' => self::ID])->assertSessionHasNoErrors();
        Gate::before(fn ($user, $ability) => $ability === 'store' ? false : null);

        $this->submit(3)->assertForbidden();
        $this->submit(3, ['newId' => self::ID])->assertRedirect(route('bill.create', ['saved' => self::ID, 'again' => 'same']));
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
            'one more item and another payment' => [4, ['cashReceived' => null], 0],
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
            ->assertRedirect(route('bill.create', ['saved' => self::ID, 'again' => 'same']));
        $this->assertSame(1, Bill::count());
        $this->assertSame(97, $this->stock($this->apple));
    }

    /** The request of the edit page. A bill of submit() was paid with a note of 20. */
    private function edit(string $bill, int $apples, array $more = []): TestResponse
    {
        return $this->submit($apples, $more + ['id' => $bill, 'newId' => self::ID, 'lastEditId' => null, 'rest' => 'cash']);
    }

    public function test_an_edit_submitted_again_is_saved_one_time(): void
    {
        $this->submit(3)->assertSessionHasNoErrors();
        $bill = Bill::sole()->id;

        foreach ([1, 2] as $time)
            $this->edit($bill, 5)->assertSessionHasNoErrors()->assertRedirect(route('bill.create', ['saved' => $bill]));
        // The cashier changed the cart, or the payment, after the first Submit.
        foreach ([[6, []], [5, ['rest' => 'digital']], [5, ['rest' => 'later']]] as [$apples, $more])
            $this->edit($bill, $apples, $more)->assertSessionHasErrors('serverError')->assertRedirect(route('bill.index'));

        $this->assertStringContainsString('#' . substr($bill, -8), session('errors')->first('serverError'));
        $this->assertSame([$bill, self::ID], [Bill::sole()->id, Bill::sole()->editId]);
        $this->assertSame(1, Bill::sole()->payments()->count());
        $this->assertSame(95, $this->stock($this->apple));
    }

    /** Each one read the bill before the other one saved it. */
    #[TestWith([self::ID, false])] // a double click
    #[TestWith(['01jxs0000000000000000000bb', true])] // another person
    public function test_two_edits_at_the_same_moment_make_one_change(string $otherEdit, bool $isRefused): void
    {
        $this->submit(3)->assertSessionHasNoErrors();
        $bill = Bill::sole();
        $this->meanwhile(Product::class, function () use ($bill, $otherEdit) {
            $first = Bill::find($bill->id);
            $first->bill_details()->update(['quantity' => 5]);
            DB::table('products')->where('id', $this->apple->id)->decrement('stock', 2);
            $first->update(['paidAtSale' => $first->paidAtSaleCents() / 100, 'total' => $first->total / 3 * 5, 'editId' => $otherEdit]);
            $first->payments()->create(['amount' => $first->balanceCents() / 100, 'method' => 'cash']);
        });

        $answer = $this->edit($bill->id, 5);
        if ($isRefused)
            $answer->assertSessionHasErrors('serverError')->assertRedirect(route('bill.index'));
        else
            $answer->assertSessionHasNoErrors()->assertRedirect(route('bill.create', ['saved' => $bill->id]));
        $this->assertSame([95, 1], [$this->stock($this->apple), Bill::sole()->payments()->count()]);
        $this->assertSame(0, Bill::sole()->balanceCents());
    }

    public function test_an_edit_of_a_bill_that_another_request_deleted_gets_a_message(): void
    {
        $this->submit(3)->assertSessionHasNoErrors();
        $bill = Bill::sole();

        $this->meanwhile(Product::class, fn () => $bill->delete());
        $this->edit($bill->id, 5)->assertSessionHasErrors('serverError')->assertRedirect(route('bill.index'));
        // And when it was deleted before the request.
        $this->edit($bill->id, 5)->assertSessionHasErrors('serverError')->assertRedirect(route('bill.index'));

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
