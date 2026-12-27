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
 * The QR code on a printed receipt links to /bill/{id}. A guest can open the
 * bill for 180 days (BillPolicy::show; the privacy policy states this).
 * Carbon 3 diffInDays() is signed: without its `true` (absolute) argument,
 * every bill would stay public.
 */
class BillPublicLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function billCreatedDaysAgo(int $days): Bill
    {
        $date = now()->subDays($days);
        return Bill::factory()->create(['created_at' => $date, 'updated_at' => $date]);
    }

    /** The factory makes some accounts deleted or not verified. */
    private function account(string $role, array $more = []): User
    {
        return User::factory()->create($more + ['role' => $role, 'email_verified_at' => now(), 'deleted_at' => null]);
    }

    public function test_guest_can_open_a_recent_bill(): void
    {
        $bill = $this->billCreatedDaysAgo(10);

        $this->get('/bill/' . $bill->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Authenticated/Bill/index'));
    }

    public function test_guest_cannot_open_a_bill_older_than_180_days(): void
    {
        $bill = $this->billCreatedDaysAgo(200);

        $this->get('/bill/' . $bill->id)->assertNotFound();
    }

    /** The page data of the receipt is public: it has only what the receipt shows. */
    public function test_a_visitor_gets_only_the_data_of_the_receipt(): void
    {
        $seller = $this->account('Maintainer', ['name' => 'Sara', 'email' => 'sara.private@example.com']);
        $bill = Bill::factory()->create([
            'cashReceived' => 3, 'createdBy_id' => $seller->id, 'business_id' => $seller->business_id,
            'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
        ]);
        $bill->business->update(['phone' => '555123987', 'city' => 'Hidden City', 'address' => '12 Market Street']);
        $product = Product::factory()->create([
            'business_id' => $bill->business_id, 'createdBy_id' => $bill->createdBy_id,
            'barcode' => '9988776655', 'description' => 'Hidden description', 'img' => 'rice.png',
        ]);
        $bill->bill_details()->delete();
        $bill->bill_details()->create(['product_id' => $product->id, 'quantity' => 2, 'price' => 5, 'productName' => 'Rice']);
        $bill->payments()->create(['amount' => 1, 'method' => 'cash']);
        $stranger = $this->account('Owner');

        foreach (['a customer' => null, 'an account of another business' => $stranger] as $who => $user) {
            if ($user)
                $this->actingAs($user);
            $response = $this->get(route('bill.show', $bill))->assertOk();
            $props = json_decode(json_encode($response->viewData('page')['props']), true);
            $data = $props['bill'];

            $this->assertSame('Sara', $data['cashier'], $who);
            $this->assertSame(
                ['id', 'created_at', 'cashReceived', 'paidAtSale', 'changed_at', 'taxPercent', 'currency', 'total', 'cashier', 'business', 'bill_details', 'payments'],
                array_keys($data), $who);
            $this->assertSame(['name', 'logo', 'address', 'taxIdentificationNumber'], array_keys($data['business']), $who);
            $this->assertSame(['id', 'quantity', 'price', 'productName', 'img'], array_keys($data['bill_details'][0]), $who);
            $this->assertSame(['id', 'amount', 'method', 'created_at'], array_keys($data['payments'][0]), $who);
            $this->assertSame(['receivePayment' => false, 'removePayment' => false], $props['can'], $who);
            foreach ([
                'sara.private@example.com', 'Maintainer', $bill->createdBy_id, $bill->business_id, $product->id,
                '555123987', 'Hidden City', 'Hidden description', '9988776655',
            ] as $private)
                $this->assertStringNotContainsString($private, $response->getContent(), "{$who} can read: {$private}");
        }
    }

    public function test_the_receipt_has_the_buttons_of_the_account(): void
    {
        $bill = $this->billCreatedDaysAgo(1);
        $can = function (User $user) use ($bill) {
            $this->flushSession();
            $this->actingAs($user);
            return $this->get(route('bill.show', $bill))->assertOk()->viewData('page')['props']['can'];
        };
        $account = fn (string $role) => $this->account($role, ['business_id' => $bill->business_id]);

        $this->assertSame(['receivePayment' => true, 'removePayment' => true], $can($account('Owner')));
        $this->assertSame(['receivePayment' => true, 'removePayment' => false], $can($account('Cashier')));
        // The cashier who made the bill.
        $cashier = $account('Cashier');
        $bill->forceFill(['createdBy_id' => $cashier->id])->save();
        $this->assertSame(['receivePayment' => true, 'removePayment' => true], $can($cashier));
    }

    /** The old code can write a bill without the values of the sale: then the receipt shows the current values. */
    public function test_a_bill_that_is_not_filled_shows_the_current_values(): void
    {
        $bill = $this->billCreatedDaysAgo(1);
        $bill->business->update(['taxPercent' => 0.15, 'currency' => '€']);
        $product = Product::factory()->create(['business_id' => $bill->business_id, 'createdBy_id' => $bill->createdBy_id, 'price' => 10, 'name' => 'Rice']);
        DB::table('bill_details')->where('bill_id', $bill->id)->delete();
        $bill->bill_details()->create(['product_id' => $product->id, 'quantity' => 2, 'price' => null, 'productName' => null]);
        DB::table('bills')->where('id', $bill->id)->update(['taxPercent' => null, 'currency' => null, 'total' => null]);

        $this->get(route('bill.show', $bill))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('bill.taxPercent', 0.15)->where('bill.currency', '€')->where('bill.total', 23)
            ->where('bill.bill_details.0.price', 10)->where('bill.bill_details.0.productName', 'Rice')->etc());
    }

    public function test_account_of_the_business_can_open_an_old_bill(): void
    {
        $bill = $this->billCreatedDaysAgo(200);
        $user = User::factory()->create(['business_id' => $bill->business_id]);

        $this->actingAs($user)->get('/bill/' . $bill->id)->assertOk();
    }
}
