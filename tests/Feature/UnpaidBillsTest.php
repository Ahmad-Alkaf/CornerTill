<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillPayment;
use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use App\Support\Money;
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
use RuntimeException;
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

    /** The request of the edit page of the bill, as it is now. */
    private function edit(Bill $bill, int $quantity, array $more = []): TestResponse
    {
        $bill->refresh();
        return $this->submit(null, $quantity, $more + [
            'id' => $bill->id, 'newId' => strtolower((string) Str::ulid()), 'lastEditId' => $bill->editId,
            'payments' => $bill->payments->map->only('id')->all(), 'total' => $quantity * $this->rice->price,
        ]);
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

    /** "Received today" of a shop with one currency. */
    private function receivedToday(?array $credit = null): array
    {
        $rows = ($credit ?? $this->dashboardCards()['credit'])['receivedToday'];
        $this->assertLessThan(2, count($rows));
        return ['cash' => $rows[0]['cash'] ?? 0, 'digital' => $rows[0]['digital'] ?? 0];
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
            ->assertSessionHas('success', "Payment saved. The customer still owes $\u{202F}100.");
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
            'more than the debt' => [100, ['amount' => 220.01], 'amount', "The customer owes only $\u{202F}220."],
            'zero' => [100, ['amount' => 0], 'amount', 'The amount field must be greater than 0.'],
            'below zero' => [100, ['amount' => -5], 'amount', 'The amount field must be greater than 0.'],
            'a part of a cent' => [100, ['amount' => 1.005], 'amount', $amount],
            'not a number' => [100, ['amount' => '1e3'], 'amount', $amount],
            'a scanned barcode' => [100, ['amount' => 6281006470101], 'amount', $amount],
            'another method' => [100, ['method' => 'gold'], 'method', 'The selected payment method is invalid.'],
            'a bill that is paid' => [320, [], 'amount', 'This bill is paid already. Nothing was saved.'],
            'a bill that was paid with change' => [400, [], 'amount', 'This bill is paid already. Nothing was saved.'],
            'a bill that was paid digitally' => [null, [], 'amount', 'This bill is paid already. Nothing was saved.'],
            'the page shows an old debt' => [150, [], 'amount', "This bill changed in another window. The customer owes $\u{202F}170 now. Save again only if this is new money."],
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
        $this->assertStringContainsString("A payment of $\u{202F}220 was saved", session('errors')->first('amount'));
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

    /** The amount can also be the amount of the other bill, so it is not saved. */
    public function test_the_id_of_a_payment_of_another_bill_saves_nothing(): void
    {
        [$first, $second] = [$this->sell(100), $this->sell(100)];
        $this->pay($first, 5, 220, ['id' => '01jxs0000000000000000000aa'])->assertSessionHasNoErrors();

        foreach ([5, 7] as $amount)
            $this->pay($second, $amount, 220, ['id' => '01jxs0000000000000000000aa'])->assertSessionMissing('success')->assertSessionHasErrors([
                'amount' => 'This payment was sent before for other bills, so nothing was saved now. Check the customer and the amount, then save again.', 'id',
            ]);

        $this->assertSame([215.0, 220.0], [$this->owed($first), $this->owed($second)]);
        // The page makes a new ID.
        $this->pay($second, 7, 220)->assertSessionHasNoErrors();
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

    /** The page shows the debt before the edit. */
    public function test_a_payment_for_a_bill_that_was_edited_is_not_saved_with_the_old_debt(): void
    {
        $bill = $this->sell(100);
        $this->edit($bill, 9, ['rest' => 'later'])->assertSessionHasNoErrors();

        $this->pay($bill, 220, 220)->assertSessionHasErrors(['amount' => "This bill changed in another window. The customer owes $\u{202F}188 now. Save again only if this is new money."]);
        $this->assertSame(0, BillPayment::count());
        $this->pay($bill, 188, 188)->assertSessionHasNoErrors();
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

    public function test_who_can_edit_and_delete_a_bill(): void
    {
        $bill = $this->sell(100); // by the owner

        foreach (['another shop' => $this->user('Owner'), 'another person' => $this->cashier] as $user) {
            $this->signInAs($user)->get(route('bill.edit', $bill))->assertForbidden();
            $this->edit($bill, 9, ['rest' => 'cash'])->assertForbidden();
            $this->delete(route('bill.destroy', $bill))->assertForbidden();
        }
        auth()->logout();
        $this->flushSession();
        $this->get(route('bill.edit', $bill))->assertRedirect(route('login'));
        $this->edit($bill, 9, ['rest' => 'cash'])->assertRedirect(route('login'));
        $this->delete(route('bill.destroy', $bill))->assertRedirect(route('login'));
        $this->assertSame([320.0, null, 90, 0], [$bill->fresh()->total, $bill->fresh()->editId, $this->rice->fresh()->stock, BillPayment::count()]);

        // The person who made the bill, and a maintainer of the shop.
        $own = $this->signInAs($this->cashier)->sell(100);
        foreach ([$this->cashier, $this->user('Maintainer', $this->owner->business)] as $user) {
            $this->signInAs($user)->get(route('bill.edit', $own))->assertOk();
            $this->edit($own, 9, ['rest' => 'later'])->assertSessionHasNoErrors()->assertSessionHas('success', 'Successfully updated');
        }
        $this->delete(route('bill.destroy', $own))->assertSessionHasNoErrors();
        $this->assertSame([$bill->id], Bill::pluck('id')->all());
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

    /**
     * The money of a sale never changes: an edit adds one payment of today, and the dashboard,
     * the debt, and the receipt show the money that really moved. The sale is 320 (10 items).
     *
     * @param array $later the payments before the edit: [amount, method]
     */
    #[DataProvider('sales')]
    public function test_the_money_of_an_edited_bill(?float $cash, array $later = []): void
    {
        foreach ([11, 9, 2] as $quantity) foreach ([0, 3] as $days) foreach (['cash', 'digital', 'later'] as $rest) {
            $this->travelTo('2026-06-17 10:00:00');
            $bill = $this->sell($cash);
            // What really moved: [date, method, amount].
            $moved = [['2026-06-17', $cash === null ? 'digital' : 'cash', (float) min($cash ?? 320, 320)]];
            foreach ($later as [$amount, $method]) {
                $this->travel(5)->minutes();
                $this->pay($bill, $amount, $this->owed($bill), ['method' => $method])->assertSessionHasNoErrors();
                $moved[] = ['2026-06-17', $method, (float) $amount];
            }

            // Two edits: the second one brings the first items back.
            foreach ([$quantity, 10] as $newQuantity) {
                $this->travel($days)->days();
                $this->travel(5)->minutes();
                $difference = $newQuantity * 32 - array_sum(array_column($moved, 2));
                // Money that the shop gives back moves now.
                $how = $difference < 0 && $rest === 'later' ? 'cash' : $rest;
                $this->edit($bill, $newQuantity, ['rest' => $difference == 0 ? null : $how])->assertSessionHasNoErrors();
                if ($how !== 'later' && $difference != 0)
                    $moved[] = [now()->toDateString(), $how, (float) $difference];

                $case = "$newQuantity items after $days days, $rest";
                $bill->refresh();
                $this->assertSame($moved, [
                    ['2026-06-17', $bill->cashReceived === null ? 'digital' : 'cash', (float) ($bill->paidAtSaleCents() / 100)],
                    ...$bill->payments->map(fn (BillPayment $p) => [$p->created_at->toDateString(), $p->method, $p->amount])->all(),
                ], $case);
                $owed = $how === 'later' ? (float) $difference : 0.0;
                $this->assertSame($owed, $this->owed($bill), $case);
                $this->assertSame($owed > 0 ? [$bill->id] : [], $this->unpaid()[0], $case);
                $this->assertEquals($owed, $this->unpaid()[1]['amounts'][0]['amount'] ?? 0, $case);

                $today = fn (string $method) => array_sum(array_column(array_filter($moved,
                    fn ($m) => $m[0] === now()->toDateString() && $m[1] === $method), 2));
                if ($credit = $this->dashboardCards()['credit'])
                    $this->assertEquals(['cash' => $today('cash'), 'digital' => $today('digital')], $this->receivedToday($credit), $case);
                else // Only a bill whose money did not move after the sale.
                    $this->assertSame([1, 0.0], [count($moved), $owed], $case);

                // The page data of the receipt.
                $receipt = $this->get(route('bill.show', $bill))->viewData('page')['props']['bill'];
                $this->assertEquals(array_column($moved, 2), [$receipt['paidAtSale'], ...collect($receipt['payments'])->pluck('amount')], $case);
            }
            $bill->delete();
        }
    }

    public static function sales(): array
    {
        return [
            'exact cash' => [320],
            'digital' => [null],
            'a large note' => [500],
            'a part' => [100],
            'a part, one later payment' => [100, [[50, 'cash']]],
            'a part, two later payments' => [100, [[50, 'cash'], [70, 'digital']]],
            'a part, paid later' => [100, [[220, 'digital']]],
            'nothing' => [0],
            'nothing, one later payment' => [0, [[120, 'digital']]],
            'nothing, paid later in two payments' => [0, [[200, 'cash'], [120, 'digital']]],
        ];
    }

    public function test_an_edit_keeps_the_bill_its_number_and_its_link(): void
    {
        $bread = $this->product('Bread', 5);
        $bill = $this->signInAs($this->cashier)->sell(500);
        $this->get(route('bill.show', $bill->id))->assertInertia(fn (Assert $page) => $page->where('bill.changed_at', null)->etc());
        $this->travelTo('2026-06-20 09:00:00');

        // The owner removes 4 items and adds another product.
        $this->signInAs($this->owner)->get(route('bill.edit', $bill))
            ->assertInertia(fn (Assert $page) => $page->where('bill.id', $bill->id)->where('bill.editId', null)->has('bill.payments', 0)->etc());
        $this->edit($bill, 6, ['rest' => 'cash', 'total' => 197, 'bill_details' => [
            ['product_id' => $this->rice->id, 'quantity' => 6], ['product_id' => $bread->id, 'quantity' => 1],
        ]])->assertSessionHasNoErrors()->assertSessionHas('success', 'Successfully updated')
            ->assertRedirect(route('bill.create', ['saved' => $bill->id]));

        $edited = Bill::sole();
        $this->assertSame([$bill->id, $this->cashier->id, '2026-06-17 10:00:00', 500.0, 197.0],
            [$edited->id, $edited->createdBy_id, $edited->created_at->toDateTimeString(), $edited->cashReceived, $edited->total]);
        $this->assertSame([94, 99], [$this->rice->fresh()->stock, $bread->fresh()->stock]);
        // The customer opens the link on the old paper.
        auth()->logout();
        $this->get(route('bill.show', $bill->id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('bill.bill_details', 2)->where('bill.changed_at', '2026-06-20T09:00:00.000000Z')->where('bill.cashier', $this->cashier->name)
            ->where('bill.payments.0.amount', -123)->etc());
    }

    public function test_the_page_must_say_how_the_difference_moves(): void
    {
        $bill = $this->sell(320);
        foreach ([[11, null], [9, null], [9, 'later']] as [$quantity, $rest])
            $this->edit($bill, $quantity, ['rest' => $rest])->assertSessionHasErrors(['serverError' => 'The total changed. Select how the difference is paid.']);
        $this->edit($bill, 11, ['rest' => 'gold'])->assertSessionHasErrors('rest');

        $this->assertSame([320.0, null, 90], [$bill->fresh()->total, $bill->fresh()->editId, $this->rice->fresh()->stock]);
    }

    /** Another item at the same price: no money moves, and a shop without a debt keeps its dashboard. */
    public function test_an_edit_with_the_same_total_moves_no_money(): void
    {
        $bill = $this->sell(500);
        $other = $this->product('Beans', 32);

        $this->edit($bill, 9, ['total' => 320, 'bill_details' => [
            ['product_id' => $this->rice->id, 'quantity' => 9], ['product_id' => $other->id, 'quantity' => 1],
        ]])->assertSessionHasNoErrors();

        $this->assertSame([500.0, 320.0, 0], [$bill->fresh()->cashReceived, $bill->fresh()->paidAtSale, BillPayment::count()]);
        $this->assertNull($this->dashboardCards()['credit']);
    }

    /** The payment at the sale was entered wrong: the bill changes, and no money moves today. */
    #[DataProvider('corrections')]
    public function test_a_wrong_payment_at_the_sale_can_be_corrected(?float $cash, int $quantity, array $salePayment, ?string $rest, array $bill, float $owed): void
    {
        $old = $this->sell($cash);
        $this->travelTo('2026-06-20 10:00:00');

        $edit = ['salePayment' => $salePayment, 'rest' => $rest, 'newId' => '01jxs0000000000000000000aa'];
        $first = $edit + ['lastEditId' => null];
        foreach ([1, 2] as $try) // the second one after a lost answer
            $this->edit($old, $quantity, $first)->assertSessionHasNoErrors();

        $new = $old->fresh();
        $this->assertSame($bill, [$new->cashReceived, $new->paidAtSale]);
        $this->assertSame([$owed, 0], [$this->owed($new), BillPayment::count()]);
        // The cashier corrected the amount again before the second try: not a silent success.
        $this->edit($old, $quantity, ['salePayment' => ['amount' => 1, 'method' => 'cash']] + $first)->assertSessionHasErrors('serverError');
    }

    public static function corrections(): array
    {
        return [
            'it was digital, not cash' => [320, 10, ['amount' => 320, 'method' => 'digital'], null, [null, 320.0], 0.0],
            'it was cash, not digital' => [null, 10, ['amount' => 320, 'method' => 'cash'], null, [320.0, 320.0], 0.0],
            'an item was forgotten, and the customer paid it' => [320, 11, ['amount' => 352, 'method' => 'cash'], null, [352.0, 352.0], 0.0],
            'a part, not all' => [320, 10, ['amount' => 100, 'method' => 'digital'], 'later', [null, 100.0], 220.0],
            'nothing wrong: the bill keeps the note' => [500, 10, ['amount' => 320, 'method' => 'cash'], null, [500.0, 320.0], 0.0],
        ];
    }

    #[DataProvider('wrongCorrections')]
    public function test_a_wrong_correction_is_refused(array $salePayment, string $field): void
    {
        $bill = $this->sell(320);
        $this->edit($bill, 10, ['salePayment' => $salePayment])->assertSessionHasErrors($field);
        $this->assertNull($bill->fresh()->paidAtSale);
    }

    public static function wrongCorrections(): array
    {
        return [
            'below zero' => [['amount' => -1, 'method' => 'cash'], 'salePayment.amount'],
            'a scanned barcode' => [['amount' => 6281006470101, 'method' => 'cash'], 'salePayment.amount'],
            'no amount' => [['method' => 'cash'], 'salePayment.amount'],
            'no method' => [['amount' => 1], 'salePayment.method'],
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
        $this->edit($old, 5, ['rest' => 'cash'])->assertSessionHasNoErrors();
        $new = Bill::sole();

        foreach ($new->payments as $payment)
            $this->delete(route('bill.payment.destroy', [$new, $payment]))->assertSessionHasErrors('serverError');
        $this->assertSame([220.0, -160.0], $new->payments()->pluck('amount')->all());
    }

    /** Another window opened the edit page before the payment, the other edit, or the new version of the app. */
    public function test_an_edit_that_does_not_know_the_bill_as_it_is_gets_a_message(): void
    {
        $bill = $this->sell(100);
        $this->pay($bill, 220, 220);
        $message = 'This bill was changed or deleted in another window. Open it again on the Bills page.';
        $refused = fn (array $more) => $this->edit($bill, 9, $more + ['rest' => 'cash'])->assertRedirect(route('bill.index'))
            ->assertSessionHasErrors(['serverError' => $message]);

        $refused(['payments' => []]);
        // A page of an older version corrects the cash of the sale here. It must not get "Successfully updated".
        $this->submit(320, 10, ['id' => $bill->id, 'payments' => $bill->payments()->get(['id'])->toArray()])
            ->assertSessionHasErrors(['serverError' => $message]);
        $this->edit($bill, 11, ['rest' => 'cash'])->assertSessionHasNoErrors();
        $refused(['lastEditId' => null]);
        $refused(['lastEditId' => '01jxs0000000000000000000aa']);

        $this->assertSame([352.0, 89], [$bill->fresh()->total, $this->rice->fresh()->stock]);
        $this->assertSame([220.0, 32.0], $bill->payments()->pluck('amount')->all());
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
        $this->assertEquals(['cash' => 420, 'digital' => 160], $this->receivedToday($cards['credit']));
        $this->assertEquals(220, $cards['credit']['unpaid']['amounts'][0]['amount']);
        $this->assertSame(1, $cards['credit']['unpaid']['count']);
        // 740 cash of 900 in 7 days. The debt of 220 is not in it.
        $this->assertEqualsWithDelta(740 / 900 * 100, $cards['cashPaymentPercentage'], 0.0001);

        // The next day the customer pays 200 digitally: money received, not a new sale.
        $this->travelTo('2026-06-21 10:00:00');
        $this->pay($credit, 200, 220, ['method' => 'digital']);
        $cards = $this->dashboardCards();
        $this->assertEquals(0, $cards['sales']['value']);
        $this->assertEquals(['cash' => 0, 'digital' => 200], $this->receivedToday($cards['credit']));
        $this->assertEquals(20, $cards['credit']['unpaid']['amounts'][0]['amount']);
        $this->assertEqualsWithDelta(740 / 1100 * 100, $cards['cashPaymentPercentage'], 0.0001);

        // Two items come back: the bill is 256, the customer paid 300, the shop gives 44 back.
        $this->edit($credit, 8, ['rest' => 'cash'])->assertSessionHasNoErrors();
        $cards = $this->dashboardCards();
        $this->assertEquals(['cash' => -44, 'digital' => 200], $this->receivedToday($cards['credit']));
        $this->assertSame(0, $cards['credit']['unpaid']['count']);

        // The payments of an earlier day are not in "Received today", and after 7 days not in the cash share.
        $this->travelTo('2026-06-22 10:00:00');
        $this->assertEquals(['cash' => 0, 'digital' => 0], $this->receivedToday());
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
        $this->edit($bill, 5, ['rest' => 'digital'])->assertSessionHasNoErrors();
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

    public function test_the_money_of_two_currencies_is_not_added(): void
    {
        $dollars = $this->sell(100);
        $this->travelTo('2026-06-20 10:00:00');
        $this->owner->business->update(['currency' => '€']);
        $euros = $this->sell(300);
        $this->sell(null, 5); // 160 digital

        $unpaid = $this->unpaid()[1];
        $this->assertEquals([['currency' => '$', 'amount' => 220], ['currency' => '€', 'amount' => 20]], $unpaid['amounts']);
        $this->assertSame([2, '2026-06-17T10:00:00.000000Z'], [$unpaid['count'], $unpaid['oldest']]);

        // An old debt is paid in its own currency.
        $this->pay($dollars, 40, 220)->assertSessionHas('success', "Payment saved. The customer still owes $\u{202F}180.");
        $this->pay($euros, 5, 20, ['method' => 'digital'])->assertSessionHasNoErrors();
        $this->assertEquals([
            ['currency' => '$', 'cash' => 40, 'digital' => 0],
            ['currency' => '€', 'cash' => 300, 'digital' => 165],
        ], $this->dashboardCards()['credit']['receivedToday']);

        // Also after an edit: the bill keeps the currency of the sale.
        $this->edit($dollars, 11, ['rest' => 'cash'])->assertSessionHasNoErrors();
        $this->assertSame('$', $dollars->fresh()->currency);
        $this->assertEquals(['currency' => '$', 'cash' => 252, 'digital' => 0], $this->dashboardCards()['credit']['receivedToday'][0]);
    }

    #[TestWith([1234.5, '$', "$\u{202F}1,234.5"])]
    #[TestWith([20, 'YER', "YER\u{202F}20"])]
    #[TestWith([20, "\u{20C1}", "\u{2066}\u{20C1}\u{A0}20\u{2069}"])] // left of the number also in Arabic
    #[TestWith([20, 'ر.س', "\u{2066}\u{20C1}\u{A0}20\u{2069}"])]
    #[TestWith([0, null, '0'])]
    public function test_an_amount_in_a_message_looks_as_on_the_pages(float $amount, ?string $currency, string $text): void
    {
        $this->assertSame($text, Money::format(Money::cents($amount), $currency));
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

    public function test_a_price_that_changed_while_an_edit_was_open_is_not_a_surprise(): void
    {
        $bill = $this->sell(320);
        $tea = $this->product('Tea', 8);
        $lines = [['product_id' => $this->rice->id, 'quantity' => 10], ['product_id' => $tea->id, 'quantity' => 1]];
        $tea->update(['price' => 10]);

        $edit = fn (float $total) => $this->edit($bill, 10, ['bill_details' => $lines, 'total' => $total, 'rest' => 'cash']);
        $edit(328)->assertSessionHasErrors(['serverError', 'total']);
        $this->assertStringContainsString('The total is 330 now', session('errors')->first('serverError'));
        $this->assertSame([320.0, null, 0], [$bill->fresh()->total, $bill->fresh()->editId, BillPayment::count()]);

        $edit(330)->assertSessionHasNoErrors();
        $this->assertSame([330.0, 10.0], [$bill->fresh()->total, BillPayment::sole()->amount]);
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

    /** A stop after each statement, one time. SQLite makes a key with other statements, so there only the columns. */
    public function test_the_migration_continues_after_a_stop_anywhere(): void
    {
        $this->sell(100);
        $migration = $this->migration();
        $schema = fn () => array_map(fn ($table) => [Schema::getColumns($table), Schema::getIndexes($table), Schema::getForeignKeys($table)], ['bills', 'bill_payments']);
        $migration->down();
        if (DB::getDriverName() !== 'sqlite')
            DB::rollBack(); // the change of the schema ended the transaction of the test: the fill needs a real one
        $migration->up();
        $complete = $schema();

        $left = null; // the statements until the stop; null: no stop
        DB::listen(function ($query) use (&$left) {
            if ($left !== null && !preg_match('/^(select|pragma)/i', $query->sql) && --$left === 0)
                throw new RuntimeException('stop');
        });
        $last = DB::getDriverName() === 'sqlite' ? 3 : 100;
        for ($stops = 0; $stops < $last; $stops++) {
            $migration->down();
            DB::table('bills')->update(['updated_at' => '2026-06-01 00:00:00']);
            $left = $stops + 1;
            try {
                $migration->up();
                break; // no statement is left
            } catch (RuntimeException $e) {
                $this->assertSame('stop', $e->getMessage());
            } finally {
                $left = null;
            }
            $migration->up();

            $this->assertEquals($complete, $schema(), "after statement {$stops}");
            $this->assertSame([320.0, 220.0], [Bill::sole()->total, $this->owed(Bill::sole())]);
        }
        $this->assertGreaterThanOrEqual(DB::getDriverName() === 'sqlite' ? 3 : 8, $stops);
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
