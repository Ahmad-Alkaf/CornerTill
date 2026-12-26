<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillPayment;
use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use App\Support\SaleValues;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Sales on credit: the shop sees who still has to pay which bill, and receives the money
 * later without a new bill.
 */
class UnpaidBillsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private User $cashier;
    private Product $rice; // 32 each

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.payments_enabled' => false]);
        $this->travelTo('2026-06-17 10:00:00');
        $this->owner = $this->user('Owner');
        $this->owner->business->update(['taxPercent' => 0, 'currency' => '$']);
        $this->cashier = $this->user('Cashier', $this->owner->business);
        $this->rice = $this->product('Rice', 32);
        $this->actingAs($this->owner);
    }

    private function user(string $role, ?Business $business = null): User
    {
        return User::factory()->create([
            'role' => $role, 'email_verified_at' => now(), 'deleted_at' => null,
            'business_id' => $business->id ?? Business::factory(),
        ]);
    }

    /** Another person, in another browser: the session holds the password hash of the first user. */
    private function signInAs(User $user): static
    {
        $this->flushSession();
        return $this->actingAs($user);
    }

    private function product(string $name, float $price): Product
    {
        return Product::factory()->create([
            'name' => $name, 'price' => $price, 'stock' => 100, 'img' => null, 'barcode' => null, 'description' => null,
            'business_id' => $this->owner->business_id, 'createdBy_id' => $this->owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function submit(?float $cash, int $quantity = 10, array $more = []): TestResponse
    {
        return $this->post(route('bill.store'), $more + [
            'cashReceived' => $cash,
            'bill_details' => [['product_id' => $this->rice->id, 'quantity' => $quantity]],
        ]);
    }

    /** A sale of 320 (or $quantity x 32) with $cash at the sale. */
    private function sell(?float $cash, int $quantity = 10): Bill
    {
        $this->submit($cash, $quantity)->assertSessionHasNoErrors();
        return Bill::findOrFail(session('createdUpdatedBillId'));
    }

    private function pay(Bill $bill, float $amount, float $owed, array $more = []): TestResponse
    {
        return $this->from(route('bill.index'))->post(route('bill.payment.store', $bill), $more + [
            'id' => strtolower((string) Str::ulid()), 'amount' => $amount, 'method' => 'cash', 'owed' => $owed,
        ]);
    }

    private function owed(Bill $bill): float
    {
        return $bill->fresh()->owedCents() / 100;
    }

    /** The IDs and the summary of the filter "Unpaid". */
    private function unpaid(): array
    {
        $props = $this->get(route('bill.index', ['unpaid' => 1]))->assertOk()->viewData('page')['props'];
        return [array_column($props['bills']['data'], 'id'), $props['unpaid']];
    }

    private function dashboardCards(): array
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $pdo = DB::connection()->getPdo();
            $create = method_exists($pdo, 'createFunction') ? 'createFunction' : 'sqliteCreateFunction';
            $pdo->$create('MONTH', fn ($d) => (int) date('n', strtotime($d)), 1);
            $pdo->$create('DAYOFWEEK', fn ($d) => (int) date('w', strtotime($d)) + 1, 1);
        }
        return $this->get(route('dashboard'))->assertOk()->viewData('page')['props']['dashboard']['cards'];
    }

    public function test_the_list_shows_the_bills_that_are_not_paid_with_the_oldest_first(): void
    {
        $new = $this->sell(100);
        $this->travelTo('2026-06-01 10:00:00');
        $old = $this->sell(0, 1);
        $this->sell(320); // paid
        $this->sell(500); // paid, with change
        $this->sell(null); // paid digitally
        $this->travelTo('2026-06-17 11:00:00');

        [$ids, $summary] = $this->unpaid();

        $this->assertSame([$old->id, $new->id], $ids);
        $this->assertSame(2, $summary['count']);
        $this->assertSame('2026-06-01T10:00:00.000000Z', $summary['oldest']);
        $this->assertEquals([['currency' => '$', 'amount' => 252.0]], $summary['amounts']);

        // Without the filter, all bills are in the list, and the summary is the same.
        $this->get(route('bill.index'))->assertInertia(fn (Assert $page) => $page
            ->has('bills.data', 5)->where('unpaid.count', 2)->etc());
        // The filter and the search work together.
        $this->get(route('bill.index', ['unpaid' => 1, 'search' => $new->id]))->assertInertia(fn (Assert $page) => $page
            ->has('bills.data', 1)->where('bills.data.0.id', $new->id)->where('filter.unpaid', '1')->etc());
    }

    public function test_a_shop_without_a_debt_has_an_empty_summary(): void
    {
        $this->sell(320);
        $this->assertSame([[], ['count' => 0, 'oldest' => null, 'amounts' => []]], $this->unpaid());
    }

    public function test_the_last_bill_of_a_page_goes_away_and_the_page_before_it_opens(): void
    {
        for ($i = 0; $i < 17; $i++) {
            $this->travel(1)->minutes();
            $bills[] = $this->sell(0, 1);
        }
        $page2 = route('bill.index', ['unpaid' => 1, 'page' => 2]);
        $this->delete(route('bill.destroy', $bills[16]))->assertSessionHasNoErrors();

        // 16 bills are left: the payment of the newest one empties page 2.
        $this->from($page2)->followingRedirects()->post(route('bill.payment.store', $bills[15]), [
            'id' => '01jxs0000000000000000000aa', 'amount' => 32, 'method' => 'cash', 'owed' => 32,
        ])->assertInertia(fn (Assert $page) => $page->has('bills.data', 15)->where('bills.current_page', 1)
            ->where('filter.unpaid', '1')->where('unpaid.count', 15)
            ->where('flash.success', 'Payment saved. The bill is paid.')->etc());

        // The same for "Delete" in the list of all bills (16 bills).
        $this->from(route('bill.index', ['page' => 2]))->followingRedirects()->delete(route('bill.destroy', $bills[0]))
            ->assertInertia(fn (Assert $page) => $page->has('bills.data', 15)->where('bills.current_page', 1)->etc());
        // A search with no result stays an empty page.
        $this->get(route('bill.index', ['search' => 'nothing']))->assertOk()->assertInertia(fn (Assert $page) => $page->has('bills.data', 0)->etc());
    }

    public function test_payments_keep_the_bill_its_number_and_its_link(): void
    {
        $bill = $this->sell(100);
        $before = DB::table('bills')->where('id', $bill->id)->first();

        $this->travelTo('2026-06-20 09:00:00');
        $this->pay($bill, 120, 220)->assertSessionHasNoErrors()->assertRedirect(route('bill.index'))
            ->assertSessionHas('success', 'Payment saved. The customer still owes 100.');
        $this->assertSame(100.0, $this->owed($bill));
        $this->travelTo('2026-06-25 09:00:00');
        $this->pay($bill, 100, 100, ['method' => 'digital'])->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Payment saved. The bill is paid.');

        // No column of the bill changed (updated_at counts for the limit of the plan).
        $this->assertEquals($before, DB::table('bills')->where('id', $bill->id)->first());
        $this->assertSame([], $this->unpaid()[0]);
        // The customer opens the link of the receipt, without an account.
        auth()->logout();
        $this->get(route('bill.show', $bill))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('bill.payments', 2)
            ->where('bill.payments.0.amount', 120)->where('bill.payments.0.method', 'cash')
            ->where('bill.payments.0.created_at', '2026-06-20T09:00:00.000000Z')
            ->where('bill.payments.1.amount', 100)->where('bill.payments.1.method', 'digital')
            ->etc());
    }

    #[DataProvider('refusedPayments')]
    public function test_a_wrong_payment_is_refused(?float $cash, array $payment, string $field, string $message): void
    {
        $bill = $this->sell($cash);

        $this->pay($bill, 1, 220, $payment)->assertSessionHasErrors([$field => $message]);

        $this->assertSame(0, BillPayment::count());
    }

    public static function refusedPayments(): array
    {
        $amount = 'Enter an amount up to 999,999,999 with at most 2 decimals, for example 12.50.';
        return [
            'more than the debt' => [100, ['amount' => 220.01], 'amount', 'The customer owes only 220.'],
            'zero' => [100, ['amount' => 0], 'amount', 'The amount field must be greater than 0.'],
            'below zero' => [100, ['amount' => -5], 'amount', 'The amount field must be greater than 0.'],
            'a part of a cent' => [100, ['amount' => 1.005], 'amount', $amount],
            'not a number' => [100, ['amount' => '1e3'], 'amount', $amount],
            'a scanned barcode' => [100, ['amount' => 6281006470101], 'amount', $amount],
            'another method' => [100, ['method' => 'gold'], 'method', 'The selected payment method is invalid.'],
            'a bill that is paid' => [320, [], 'amount', 'This bill is paid already. Nothing was saved.'],
            'a bill that was paid with change' => [400, [], 'amount', 'This bill is paid already. Nothing was saved.'],
            'a bill that was paid digitally' => [null, [], 'amount', 'This bill is paid already. Nothing was saved.'],
            'the page shows an old debt' => [150, [], 'amount', 'This bill changed in another window. The customer owes 170 now. Save again only if this is new money.'],
        ];
    }

    public function test_the_same_payment_sent_again_is_saved_one_time(): void
    {
        $bill = $this->sell(100);
        $id = '01jxs0000000000000000000aa';

        // The answer of the first request was lost, so the page still shows 220.
        foreach ([1, 2] as $try)
            $this->pay($bill, 220, 220, ['id' => $id])->assertSessionHasNoErrors()
                ->assertSessionHas('success', 'Payment saved. The bill is paid.');
        $this->assertSame($id, BillPayment::sole()->id);

        // The person changed the amount before the second try: not a silent success.
        $this->pay($bill, 200, 220, ['id' => $id])->assertSessionHasErrors(['amount', 'id']);
        $this->assertStringContainsString('A payment of 220 was saved', session('errors')->first('amount'));
        $this->assertSame(220.0, BillPayment::sole()->amount);
    }

    public function test_two_people_do_not_enter_the_same_money_two_times(): void
    {
        $bill = $this->sell(100);
        $this->pay($bill, 100, 220)->assertSessionHasNoErrors();

        // The second window was open before the first payment and still shows 220.
        $this->signInAs($this->cashier)->pay($bill, 100, 220)->assertSessionHasErrors('amount');
        $this->assertSame(1, BillPayment::count());

        // After the message the window shows 120, and new money is accepted.
        $this->pay($bill, 120, 120)->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->owed($bill));
    }

    public function test_the_id_of_a_payment_of_another_bill_does_not_stop_a_payment(): void
    {
        [$first, $second] = [$this->sell(100), $this->sell(100)];
        $this->pay($first, 5, 220, ['id' => '01jxs0000000000000000000aa'])->assertSessionHasNoErrors();

        $this->pay($second, 7, 220, ['id' => '01jxs0000000000000000000aa'])->assertSessionHasNoErrors();

        $this->assertSame([215.0, 213.0], [$this->owed($first), $this->owed($second)]);
    }

    public function test_a_payment_for_a_bill_that_was_deleted_goes_back_to_the_list(): void
    {
        $bill = $this->sell(100);
        $payment = ['id' => '01jxs0000000000000000000aa', 'amount' => 220, 'method' => 'cash', 'owed' => 220];
        $this->delete(route('bill.destroy', $bill))->assertSessionHasNoErrors();
        $message = 'This bill was changed or deleted in another window. Open it again on the Bills page.';

        // The list keeps its filter. The page of the bill does not exist any more.
        $list = route('bill.index', ['unpaid' => 1]);
        foreach ([$list => $list, route('bill.show', $bill) => route('bill.index'), 'https://example.com/bill' => route('bill.index')] as $from => $to)
            $this->from($from)->post(route('bill.payment.store', $bill), $payment)
                ->assertRedirect($to)->assertStatus(303)->assertSessionHas('error', $message);
        $this->assertSame(0, BillPayment::count());
    }

    public function test_a_payment_for_a_bill_that_was_edited_or_deleted_gets_a_message(): void
    {
        $bill = $this->sell(100);
        $this->submit(100, 9, ['id' => $bill->id])->assertSessionHasNoErrors();

        $this->pay($bill, 220, 220)->assertRedirect(route('bill.index'))->assertStatus(303)
            ->assertSessionHas('error', 'This bill was changed or deleted in another window. Open it again on the Bills page.');
        $this->assertSame(0, BillPayment::count());
    }

    public function test_who_can_receive_and_remove_a_payment(): void
    {
        $bill = $this->sell(100); // by the owner
        $stranger = $this->user('Owner');

        // Each account of the business receives money; only the accounts that can edit the bill remove a payment.
        $this->signInAs($this->cashier)->pay($bill, 20, 220)->assertSessionHasNoErrors();
        $payment = BillPayment::sole();
        $this->delete(route('bill.payment.destroy', [$bill, $payment]))->assertForbidden();

        $this->signInAs($stranger)->pay($bill, 20, 200)->assertForbidden();
        $this->delete(route('bill.payment.destroy', [$bill, $payment]))->assertForbidden();
        $this->assertSame([[], ['count' => 0, 'oldest' => null, 'amounts' => []]], $this->unpaid());

        // The stranger cannot reach the payment through an own bill.
        $own = Bill::factory()->create(['business_id' => $stranger->business_id, 'createdBy_id' => $stranger->id]);
        $this->from(route('bill.index'))->delete(route('bill.payment.destroy', [$own, $payment]))->assertRedirect(route('bill.index'));

        auth()->logout();
        $this->pay($bill, 20, 200)->assertRedirect(route('login'));
        $this->delete(route('bill.payment.destroy', [$bill, $payment]))->assertRedirect(route('login'));
        $this->assertSame(200.0, $this->owed($bill));
    }

    public function test_a_payment_entered_by_mistake_can_be_removed(): void
    {
        $bill = $this->sell(100);
        $this->pay($bill, 200, 220);
        $payment = BillPayment::sole();
        $url = route('bill.payment.destroy', [$bill, $payment]);

        $this->from(route('bill.show', $bill))->delete($url)->assertRedirect(route('bill.show', $bill))->assertSessionHas('success');
        $this->assertSame(220.0, $this->owed($bill));
        $this->assertSame([$bill->id], $this->unpaid()[0]);
        // A double click: the page shows the result.
        $this->from(route('bill.show', $bill))->delete($url)->assertStatus(303)->assertRedirect(route('bill.show', $bill));
    }

    public function test_an_edit_keeps_the_later_payments(): void
    {
        $old = $this->sell(100);
        $this->pay($old, 120, 220);
        $this->pay($old, 50, 100, ['method' => 'digital']);
        $payments = fn (Bill $bill) => $bill->payments()->get()->map->only('id', 'amount', 'method')->all();
        $before = $payments($old);

        $this->get(route('bill.edit', $old))->assertInertia(fn (Assert $page) => $page->has('bill.payments', 2)->etc());
        // One more item: 352.
        $this->submit(100, 11, ['id' => $old->id, 'payments' => $before])->assertSessionHasNoErrors();

        $new = Bill::sole();
        $this->assertNotSame($old->id, $new->id);
        $this->assertSame($before, $payments($new));
        $this->assertSame(82.0, $this->owed($new));
    }

    /** One more item (32) on a bill of an earlier day, and the money for it comes in today. */
    #[DataProvider('rests')]
    public function test_the_rest_of_an_edited_bill_counts_for_the_day_when_it_is_paid(?float $cash, float $paidLater, string $rest, float $owed, array $payments): void
    {
        $old = $this->sell($cash);
        if ($paidLater)
            $this->pay($old, $paidLater, 320 - $cash)->assertSessionHasNoErrors();
        $this->travelTo('2026-06-20 10:00:00');
        $edit = ['id' => $old->id, 'newId' => '01jxs0000000000000000000aa', 'total' => 352, 'rest' => $rest,
            'payments' => $old->payments()->get(['id'])->toArray()];

        // The second request: the answer of the first one was lost.
        foreach ([1, 2] as $try)
            $this->submit($cash, 11, $edit)->assertRedirect(route('bill.create', ['saved' => $edit['newId']]));

        $new = Bill::sole();
        $this->assertSame('2026-06-17 10:00:00', $new->created_at->toDateTimeString());
        $this->assertSame($payments, $new->payments->map(fn (BillPayment $p) => [$p->created_at->toDateString(), $p->amount, $p->method])->all());
        $this->assertSame($owed, $this->owed($new));
        $cards = $this->dashboardCards();
        $this->assertEquals($rest === 'later' ? 0 : $owed + 352 - 320 + (320 - $cash - $paidLater) * ($cash !== null), array_sum($cards['credit']['receivedToday']));

        // The cashier changed the answer before the second try: not a silent success.
        $this->submit($cash, 11, ['rest' => $rest === 'later' ? 'cash' : 'later'] + $edit)->assertSessionHasErrors('serverError');
        $this->assertSame($owed, $this->owed($new));
    }

    public static function rests(): array
    {
        return [
            'paid at the sale, the rest now in cash' => [320, 0, 'cash', 0.0, [['2026-06-20', 32.0, 'cash']]],
            'with a later payment, all of the rest now' => [100, 120, 'digital', 0.0, [['2026-06-17', 120.0, 'cash'], ['2026-06-20', 132.0, 'digital']]],
            'the rest later' => [320, 0, 'later', 32.0, []],
            // A bill with no cash amount is paid in full, so the digital payment gets its own row.
            'paid digitally, the rest now in cash' => [null, 0, 'cash', 0.0, [['2026-06-17', 320.0, 'digital'], ['2026-06-20', 32.0, 'cash']]],
            'paid digitally, the rest later' => [null, 0, 'later', 32.0, [['2026-06-17', 320.0, 'digital']]],
        ];
    }

    public function test_there_is_no_rest_when_the_payment_covers_the_total(): void
    {
        foreach ([[320, 10, 320], [null, 9, null], [320, 11, 352]] as [$cash, $quantity, $newCash]) {
            $bill = $this->sell($cash);
            $this->submit($newCash, $quantity, ['id' => $bill->id, 'rest' => 'cash'])->assertSessionHasNoErrors();
            $new = Bill::sole();
            $this->assertSame([$newCash === null ? null : (float) $newCash, 0], [$new->cashReceived, BillPayment::count()]);
            $new->delete();
        }
        // A new bill has no rest that is paid now: only the edit window has this choice.
        $this->submit(100, 10, ['rest' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame(220.0, $this->owed(Bill::sole()));
        $this->submit(100, 10, ['rest' => 'gold'])->assertSessionHasErrors('rest');
    }

    #[DataProvider('smallerBills')]
    public function test_a_smaller_bill_after_an_edit_gives_money_back(int $quantity, array $expectedBack, float $owed): void
    {
        $old = $this->sell(100);
        $this->pay($old, 120, 220);
        $this->pay($old, 100, 100, ['method' => 'digital']);
        $this->travelTo('2026-06-18 10:00:00');

        $this->submit(100, $quantity, ['id' => $old->id, 'payments' => $old->payments()->get(['id'])->toArray()])->assertSessionHasNoErrors();

        $new = Bill::sole();
        $back = $new->payments()->where('amount', '<', 0)->pluck('amount', 'method')->all();
        $this->assertEquals($expectedBack, $back);
        $this->assertSame($owed, $this->owed($new));
        // Another edit with the first items: the customer owes the money again that the shop gave back.
        $this->submit(100, 10, ['id' => $new->id, 'payments' => $new->payments()->get(['id'])->toArray()])->assertSessionHasNoErrors();
        $this->assertSame((float) -array_sum($expectedBack), $this->owed(Bill::sole()));
    }

    public static function smallerBills(): array
    {
        return [
            'one item back' => [9, ['digital' => -32], 0.0],
            'more than the last payment' => [5, ['digital' => -100, 'cash' => -60], 0.0],
            'below the cash at the sale' => [1, ['digital' => -100, 'cash' => -120], 0.0],
        ];
    }

    /** @param int $minutes 0: the edit is in the same second as the payment */
    #[TestWith([1])]
    #[TestWith([0])]
    public function test_a_payment_before_money_was_given_back_cannot_be_removed(int $minutes): void
    {
        $old = $this->sell(100);
        $this->pay($old, 220, 220);
        $this->travel($minutes)->minutes();
        $this->submit(100, 5, ['id' => $old->id, 'payments' => $old->payments()->get(['id'])->toArray()]);
        $new = Bill::sole();

        foreach ($new->payments as $payment)
            $this->delete(route('bill.payment.destroy', [$new, $payment]))->assertSessionHasErrors('serverError');
        $this->assertSame([220.0, -160.0], $new->payments()->pluck('amount')->all());
    }

    public function test_an_edit_that_does_not_know_a_payment_is_refused(): void
    {
        $bill = $this->sell(100);
        $this->pay($bill, 220, 220); // after another window opened the edit page

        $this->submit(320, 10, ['id' => $bill->id])->assertSessionHasErrors('serverError')->assertRedirect(route('bill.index'));
        // Paid digitally means paid in full at the sale, so it does not fit to later payments.
        $this->submit(null, 10, ['id' => $bill->id, 'payments' => $bill->payments()->get(['id'])->toArray()])->assertSessionHasErrors('cashReceived');

        $this->assertSame($bill->id, Bill::sole()->id);
        $this->assertSame(0.0, $this->owed($bill));
    }

    public function test_a_deleted_bill_takes_its_payments_with_it(): void
    {
        $bill = $this->sell(100);
        $this->pay($bill, 20, 220);

        // Code that does not know the payments cannot delete such a bill.
        try {
            DB::transaction(fn () => DB::table('bills')->where('id', $bill->id)->delete());
            $this->fail('The bill was deleted with its payments.');
        } catch (QueryException) {
            $this->assertSame(1, BillPayment::count());
        }

        $this->delete(route('bill.destroy', $bill))->assertSessionHas('success');
        $this->assertSame([0, 0], [Bill::count(), BillPayment::count()]);
        $this->assertSame(100, $this->rice->fresh()->stock);
        $this->assertSame(0, $this->unpaid()[1]['count']);
    }

    public function test_the_purge_of_a_deleted_business_deletes_the_payments(): void
    {
        $this->pay($this->sell(100), 20, 220);
        $this->owner->business->delete();
        $this->travel(31)->days();

        $this->artisan('business:purge-deleted', ['--dry-run' => true])->expectsOutputToContain('bill_payments=1');
        $this->artisan('business:purge-deleted')->expectsOutputToContain('bill_payments=1')->assertSuccessful();
        $this->assertSame([0, 0], [Bill::count(), BillPayment::count()]);
    }

    public function test_the_dashboard_counts_only_the_money_that_came_in(): void
    {
        $this->sell(320);
        $this->assertNull($this->dashboardCards()['credit']); // no sale on credit yet: the page is as before
        $this->assertEquals(100, $this->dashboardCards()['cashPaymentPercentage']);

        $this->travelTo('2026-06-20 10:00:00');
        $credit = $this->sell(100);
        $this->sell(400); // 80 change
        $this->sell(null, 5); // 160 digital
        $cards = $this->dashboardCards();
        $this->assertEquals(800, $cards['sales']['value']);
        $this->assertEquals(['cash' => 420, 'digital' => 160], $cards['credit']['receivedToday']);
        $this->assertEquals(220, $cards['credit']['unpaid']['amounts'][0]['amount']);
        $this->assertSame(1, $cards['credit']['unpaid']['count']);
        // 740 cash of 900 in 7 days. The debt of 220 is not in it.
        $this->assertEqualsWithDelta(740 / 900 * 100, $cards['cashPaymentPercentage'], 0.0001);

        // The next day the customer pays 200 digitally: money received, not a new sale.
        $this->travelTo('2026-06-21 10:00:00');
        $this->pay($credit, 200, 220, ['method' => 'digital']);
        $cards = $this->dashboardCards();
        $this->assertEquals(0, $cards['sales']['value']);
        $this->assertEquals(['cash' => 0, 'digital' => 200], $cards['credit']['receivedToday']);
        $this->assertEquals(20, $cards['credit']['unpaid']['amounts'][0]['amount']);
        $this->assertEqualsWithDelta(740 / 1100 * 100, $cards['cashPaymentPercentage'], 0.0001);

        // Two items come back: the bill is 256, the customer paid 300, the shop gives 44 back.
        $this->submit(100, 8, ['id' => $credit->id, 'payments' => $credit->payments()->get(['id'])->toArray()])->assertSessionHasNoErrors();
        $cards = $this->dashboardCards();
        $this->assertEquals(['cash' => 0, 'digital' => 156], $cards['credit']['receivedToday']);
        $this->assertSame(0, $cards['credit']['unpaid']['count']);

        // The payments of an earlier day are not in "Received today", and after 7 days not in the cash share.
        $this->travelTo('2026-06-22 10:00:00');
        $this->assertEquals(['cash' => 0, 'digital' => 0], $this->dashboardCards()['credit']['receivedToday']);
        $this->travelTo('2026-06-28 10:00:00');
        $this->pay($this->sell(0), 80, 320)->assertSessionHasNoErrors();
        $this->assertEquals(100, $this->dashboardCards()['cashPaymentPercentage']);
    }

    public function test_the_cash_share_is_between_0_and_100(): void
    {
        $bill = $this->sell(100);
        $this->pay($bill, 220, 220, ['method' => 'digital']);
        $this->travelTo('2026-06-27 10:00:00');
        // In these 7 days, the shop gave back more digital money than it received.
        $this->submit(100, 5, ['id' => $bill->id, 'payments' => $bill->payments()->get(['id'])->toArray()])->assertSessionHasNoErrors();
        $this->sell(320);

        $this->assertEquals(100, $this->dashboardCards()['cashPaymentPercentage']);
    }

    public function test_the_dashboard_does_not_count_another_business(): void
    {
        $this->pay($this->sell(100), 20, 220);
        $this->signInAs($this->user('Owner'));

        $cards = $this->dashboardCards();
        $this->assertNull($cards['credit']);
        $this->assertEquals([0, 0], [$cards['sales']['value'], $cards['cashPaymentPercentage']]);
    }

    public function test_small_amounts_add_up_exactly(): void
    {
        $this->rice->update(['price' => 0.1]);
        $bill = $this->sell(0.1, 4); // 0.4
        $this->pay($bill, 0.1, 0.3)->assertSessionHasNoErrors();
        $this->pay($bill, 0.2, 0.2)->assertSessionHasNoErrors();

        $this->assertSame(0.0, $this->owed($bill));
        $this->assertSame([], $this->unpaid()[0]);
    }

    public function test_the_debts_of_two_currencies_are_not_added(): void
    {
        $this->sell(100);
        $this->owner->business->update(['currency' => '€']);
        $this->sell(300);

        $amounts = collect($this->unpaid()[1]['amounts'])->pluck('amount', 'currency')->all();

        $this->assertEquals(['$' => 220.0, '€' => 20.0], $amounts);
    }

    /** The second price changes the total by one cent. */
    #[TestWith([33, 330])]
    #[TestWith([32.001, 320.01])]
    public function test_a_price_that_changed_while_the_cart_was_open_makes_no_debt(float $price, float $total): void
    {
        $this->rice->update(['price' => $price]);

        $this->submit(320, 10, ['total' => 320])->assertSessionHasErrors(['serverError', 'total']);
        $this->assertStringContainsString("The total is {$total} now", session('errors')->first('serverError'));
        $this->assertSame(0, Bill::count());

        $this->submit($total, 10, ['total' => $total])->assertSessionHasNoErrors();
        $this->assertSame([], $this->unpaid()[0]);
    }

    public function test_a_cart_submitted_again_shows_what_the_customer_owes(): void
    {
        $this->submit(100, 10, ['newId' => '01jxs0000000000000000000aa']);
        $this->submit(100, 10, ['newId' => '01jxs0000000000000000000aa']);

        $this->get(route('bill.create', ['saved' => '01jxs0000000000000000000aa', 'again' => 'same']))
            ->assertInertia(fn (Assert $page) => $page->where('savedBefore.total', 320)->where('savedBefore.owed', 220)->etc());

        $this->pay(Bill::sole(), 70, 220)->assertSessionHasNoErrors();
        $this->get(route('bill.create', ['saved' => '01jxs0000000000000000000aa', 'again' => 'same']))
            ->assertInertia(fn (Assert $page) => $page->where('savedBefore.owed', 150)->etc());
    }

    /** The browser and the server must have the same total, or a paid bill shows a debt of a cent. */
    public function test_the_total_is_the_total_of_the_receipt(): void
    {
        $cases = json_decode(file_get_contents(base_path('tests/sale-totals.json')), true);
        $this->assertGreaterThan(100, count($cases));
        foreach ($cases as $case) {
            $lines = array_map(fn ($line) => ['price' => $line[0], 'quantity' => $line[1]], $case['lines']);
            $this->assertSame((float) $case['total'], SaleValues::total($lines, $case['taxPercent']), json_encode($case));
        }
    }

    private function migration(): Migration
    {
        // On MySQL, a change of the schema ends the transaction of the test: the next test needs a new database.
        RefreshDatabaseState::$migrated = false;
        return require database_path('migrations/9-2026_12_26_000000_add_bill_payments.php');
    }

    public function test_the_migration_shows_the_debts_of_old_bills(): void
    {
        $this->owner->business->update(['taxPercent' => 0.15]);
        $migration = $this->migration();
        $migration->down();
        $this->assertFalse(Schema::hasTable('bill_payments') || Schema::hasColumn('bills', 'total'));
        $migration->down(); // safe to run again
        // 1.30 at 15 % is 1.495: the receipt says 1.49 (the browser), an exact sum says 1.50.
        $bills = ['part' => 100, 'nothing' => 0, 'paid' => 1.49, 'digital' => null];
        foreach ($bills as $name => $cash) {
            $id = $ids[$name] = strtolower((string) Str::ulid());
            DB::table('bills')->insert([
                'id' => $id, 'cashReceived' => $cash, 'taxPercent' => 0.15, 'currency' => '$', 'createdBy_id' => $this->owner->id,
                'business_id' => $this->owner->business_id, 'created_at' => now(), 'updated_at' => '2026-06-01 00:00:00',
            ]);
            DB::table('bill_details')->insert([
                'id' => strtolower((string) Str::ulid()), 'quantity' => $name === 'part' ? 100 : 1, 'price' => 1.3, 'productName' => 'Rice',
                'product_id' => $this->rice->id, 'bill_id' => $id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $migration->up();
        $migration->up(); // safe to run again

        [$unpaid, $summary] = $this->unpaid();
        $this->assertEqualsCanonicalizing([$ids['part'], $ids['nothing']], $unpaid);
        $this->assertEquals(49.5 + 1.49, $summary['amounts'][0]['amount']);
        $this->assertSame(4, DB::table('bills')->where('updated_at', '2026-06-01 00:00:00')->count());
        $this->pay(Bill::find($ids['nothing']), 1.49, 1.49)->assertSessionHasNoErrors();
    }

    /** MySQL saves each statement of a migration at once, so a stop can come between any two of them. */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_the_migration_continues_after_a_stop(bool $hasForeignKey): void
    {
        $bill = $this->sell(100);
        $migration = $this->migration();
        $migration->down();
        Schema::create('bill_payments', function (Blueprint $table) use ($hasForeignKey) {
            $table->ulid('id')->primary();
            $table->ulid('bill_id');
            $table->decimal('amount', 20, 2);
            $table->string('method', 10);
            $table->timestamps();
            if ($hasForeignKey)
                $table->foreign('bill_id')->references('id')->on('bills')->restrictOnDelete();
        });

        $migration->up();

        $this->assertCount(1, Schema::getForeignKeys('bill_payments'));
        $this->assertTrue(Schema::hasIndex('bill_payments', ['bill_id']) && Schema::hasIndex('bill_payments', ['created_at']));
        $this->assertTrue(Schema::hasIndex('bills', 'bills_sales_index'));
        $this->pay($bill, 20, 220)->assertSessionHasNoErrors();
        $this->expectException(QueryException::class);
        DB::table('bills')->where('id', $bill->id)->delete();
    }

    /** The old container of a rolling deploy writes a bill without its total. The hourly command fills it. */
    public function test_a_bill_without_a_stored_total_is_filled(): void
    {
        $bill = $this->sell(100);
        DB::table('bills')->where('id', $bill->id)->update(['total' => null]);
        $this->assertSame(220.0, $this->owed($bill));
        $this->assertEquals(320, $this->dashboardCards()['sales']['value']);

        $this->artisan('bills:fill-sale-values')->expectsOutputToContain('totals=1')->assertSuccessful();

        $this->assertSame(320.0, $bill->fresh()->total);
        $this->assertSame([$bill->id], $this->unpaid()[0]);
    }

    /** 8.84 + 0.837 + 2.658 is 12.33 on the receipt; in the other direction, the browser gets 12.34. */
    public function test_the_fill_adds_the_lines_in_the_sequence_of_the_receipt(): void
    {
        $bill = $this->sell(20, 1);
        DB::table('bill_details')->where('bill_id', $bill->id)->delete();
        foreach ([8.84, 0.837, 2.658] as $i => $price)
            DB::table('bill_details')->insert([
                'id' => "01jxs0000000000000000000a{$i}", 'quantity' => 1, 'price' => $price, 'productName' => 'Rice',
                'product_id' => $this->rice->id, 'bill_id' => $bill->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        DB::table('bills')->where('id', $bill->id)->update(['total' => null]);

        $this->artisan('bills:fill-sale-values')->assertSuccessful();

        $this->assertSame(12.33, $bill->fresh()->total);
    }
}
