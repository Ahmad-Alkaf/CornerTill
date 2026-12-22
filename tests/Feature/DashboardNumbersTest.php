<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The dashboard numbers are the sums of the bills of the days that the page names.
 */
class DashboardNumbersTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        config(['features.payments_enabled' => false]);

        // The dashboard uses MySQL date functions; the tests run on SQLite.
        if (DB::connection()->getDriverName() === 'sqlite') {
            $pdo = DB::connection()->getPdo();
            $functions = [
                'DAY' => fn ($d) => (int) date('j', strtotime($d)),
                'MONTH' => fn ($d) => (int) date('n', strtotime($d)),
                'DAYOFWEEK' => fn ($d) => (int) date('w', strtotime($d)) + 1,
            ];
            foreach ($functions as $name => $callback) {
                if (method_exists($pdo, 'createFunction'))
                    $pdo->createFunction($name, $callback, 1);
                else
                    $pdo->sqliteCreateFunction($name, $callback, 1);
            }
        }

        $this->travelTo('2026-06-17 10:00:00');
        $business = Business::create([
            'name' => 'Corner Shop', 'country' => 'Saudi Arabia', 'currency' => '$',
            'taxPercent' => 0, 'countryCallingCode' => '+966',
        ]);
        $this->owner = User::factory()->create([
            'role' => 'Owner', 'business_id' => $business->id, 'email_verified_at' => now(),
            'created_at' => now(), 'updated_at' => now(), 'deleted_at' => null,
        ]);
        $this->product = Product::factory()->create([
            'name' => 'Apple', 'price' => 1, 'stock' => null, 'img' => null, 'barcode' => null, 'description' => null,
            'business_id' => $business->id, 'createdBy_id' => $this->owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A bill of $amount at the UTC time $at. */
    private function sale(string $at, int $amount, ?float $cash = null): void
    {
        $bill = Bill::factory()->create([
            'business_id' => $this->owner->business_id, 'createdBy_id' => $this->owner->id,
            'taxPercent' => 0, 'currency' => '$', 'cashReceived' => $cash, 'created_at' => $at, 'updated_at' => $at,
        ]);
        $bill->bill_details()->create([
            'product_id' => $this->product->id, 'quantity' => $amount, 'price' => 1, 'productName' => 'Apple',
        ]);
    }

    private function dashboard(string $now): array
    {
        $this->travelTo($now);
        return $this->actingAs($this->owner)->get(route('dashboard'))->assertOk()
            ->viewData('page')['props']['dashboard'];
    }

    public function test_sales_of_today_are_zero_before_the_first_sale_of_the_day(): void
    {
        $this->sale('2026-06-15 12:00:00', 70);
        $this->sale('2026-06-16 12:00:00', 40);

        $sales = $this->dashboard('2026-06-17 10:00:00')['cards']['sales'];

        $this->assertEquals(0, $sales['value']);
        $this->assertNull($sales['increase']);
    }

    public function test_sales_of_today_are_compared_with_yesterday_only(): void
    {
        $this->sale('2026-06-15 12:00:00', 70);
        $this->sale('2026-06-17 09:00:00', 30);
        $sales = $this->dashboard('2026-06-17 10:00:00')['cards']['sales'];
        $this->assertEquals(30, $sales['value']);
        $this->assertNull($sales['increase']); // no sale yesterday

        $this->sale('2026-06-16 00:00:00', 20);
        $sales = $this->dashboard('2026-06-17 10:00:00')['cards']['sales'];
        $this->assertEquals(30, $sales['value']);
        $this->assertEquals(50, $sales['increase']);
    }

    public function test_sales_of_today_are_right_on_the_first_days_of_a_month(): void
    {
        $this->sale('2026-06-29 12:00:00', 90);
        $this->sale('2026-06-30 12:00:00', 40);
        $this->sale('2026-07-01 09:00:00', 50);
        $sales = $this->dashboard('2026-07-01 10:00:00')['cards']['sales'];
        $this->assertEquals(50, $sales['value']);
        $this->assertEquals(25, $sales['increase']);

        $this->sale('2026-07-02 09:00:00', 100);
        $sales = $this->dashboard('2026-07-02 10:00:00')['cards']['sales'];
        $this->assertEquals(100, $sales['value']);
        $this->assertEquals(100, $sales['increase']);
    }

    public function test_the_first_day_of_the_daily_bills_is_a_full_day(): void
    {
        // Wednesday 10:00. The chart starts on Thursday: also the bills before 10:00 count.
        $this->sale('2026-06-11 00:00:00', 1, 1);
        $this->sale('2026-06-11 08:00:00', 1);
        $this->sale('2026-06-11 12:00:00', 1);
        $this->sale('2026-06-17 09:00:00', 1);

        $dashboard = $this->dashboard('2026-06-17 10:00:00');

        $this->assertSame([3, 0, 0, 0, 0, 0, 1], $dashboard['charts']['billsDailyCount']);
        $this->assertSame(4, $dashboard['cards']['bills']['value']);
        $this->assertEquals(25, $dashboard['cards']['cashPaymentPercentage']);
    }

    public function test_the_bills_of_the_week_are_compared_with_the_same_days_of_the_week_before(): void
    {
        // The week before: Thursday 2026-06-04 to Wednesday 2026-06-10 10:00.
        $this->sale('2026-06-03 23:59:59', 1);
        $this->sale('2026-06-04 00:00:00', 1);
        $this->sale('2026-06-10 10:00:00', 1);
        $this->sale('2026-06-10 10:00:01', 1);
        $this->sale('2026-06-11 00:00:00', 1);
        $this->sale('2026-06-17 09:00:00', 1);
        $this->sale('2026-06-17 09:30:00', 1);

        $bills = $this->dashboard('2026-06-17 10:00:00')['cards']['bills'];

        $this->assertSame(3, $bills['value']);
        $this->assertEquals(50, $bills['increase']); // 3 bills, 2 in the week before
    }

    public function test_the_current_month_has_no_sales_of_the_same_month_last_year(): void
    {
        $this->sale('2025-06-20 12:00:00', 500);
        $this->sale('2025-07-01 00:00:00', 7);
        $this->sale('2026-06-10 12:00:00', 30);

        $monthly = $this->dashboard('2026-06-17 10:00:00')['charts']['monthlySales'];

        $this->assertEquals([7, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 30], $monthly);
    }
}
