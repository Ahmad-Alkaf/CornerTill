<?php

namespace App\Http\Controllers;

use App\Models\Bill;
use App\Models\BillPayment;
use App\Models\User;
use Inertia\Inertia;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {

        if (in_array(request()->user()->role, ['Owner', 'Maintainer'])) {

            [$salesToday, $salesIncreasePercent] = $this->calcSales();
            $billsDailyCount = $this->calcBillsDailyCount();
            [$billsCountThisWeek, $billsIncreasePercent] = $this->calcBillsCount(array_sum($billsDailyCount));
            $cashPaymentsPercentThisWeek = $this->calcCashPayment();
            $monthlySales = $this->calcMonthlySales();
            $accountsBillsDailyCount = $this->accountsBillsDailyCount();
            $productsOutOfStock = $this->productsOutOfStock();
            $business = request()->user()->business;
            $productsCount = $business->products()->count();
            return Inertia::render('Authenticated/Dashboard/index', [
                'dashboard' => [
                    'cards' => [
                        'sales' => [
                            'value' => $salesToday,
                            'increase' => $salesIncreasePercent,
                        ],
                        'bills' => [
                            'value' => $billsCountThisWeek,
                            'increase' => $billsIncreasePercent,
                        ],
                        'cashPaymentPercentage' => $cashPaymentsPercentThisWeek,
                        'productsCount' => $productsCount,
                        'credit' => $this->credit(),
                    ],
                    'charts' => [
                        'billsDailyCount' => $billsDailyCount,
                        'monthlySales' => $monthlySales,
                        'accountsBillsDailyCount' => $accountsBillsDailyCount,
                    ],
                    'productsOutOfStock' => $productsOutOfStock,
                    // The first-run card shows the next steps until the store has a product and a sale.
                    'firstRun' => [
                        'hasProduct' => $productsCount > 0,
                        'hasBill' => $business->bills()->exists(),
                    ],
                ],
            ]);
        } else
            return redirect(route('bill.create'));
    }

    private function productsOutOfStock()
    {
        return DB::table('products')
            ->where('business_id', '=', request()->user()->business_id)
            ->where('stock', '<=', 0)
            ->paginate(5);
    }

    private function accountsBillsDailyCount()
    {

        return User::selectRaw("users.name AS account, COUNT(bills.id) AS bills")
            ->leftJoin('bills', function ($join) {
                $join->on('bills.createdBy_id', '=', 'users.id')
                    ->whereBetween('bills.created_at', [Carbon::now()->subHours(24), Carbon::now()]);
            })
            ->where('users.business_id', '=', request()->user()->business_id)
            ->whereNull('users.deleted_at')
            ->whereNotNull('users.email_verified_at')
            ->groupBy('account')
            ->orderBy('account')
            ->get();
    }

    /**
     * SQL for the total of a bill, tax included, with the values stored with the
     * sale (not the current tax rate and prices). A bill that is not filled yet
     * (see App\Support\SaleValues) uses the current values.
     */
    private function totalSql(): string
    {
        $tax = (float) request()->user()->business->taxPercent;
        return "COALESCE(bills.total, (SELECT ROUND(SUM("
            . "COALESCE(CASE WHEN bill_details.productName IS NULL THEN products.price ELSE bill_details.price END, 0)"
            . " * bill_details.quantity * (1 + COALESCE(bills.taxPercent, {$tax}))), 2)"
            . " FROM bill_details LEFT JOIN products ON products.id = bill_details.product_id"
            . " WHERE bill_details.bill_id = bills.id), 0)";
    }

    /** The first moment of the 7 days that the dashboard shows: today and the 6 days before it. */
    private function weekStart(): Carbon
    {
        return Carbon::today()->subDays(6);
    }

    /** The sales amount (tax included) of the bills from $from, and before $before when it is given. */
    private function salesAmount(Carbon $from, ?Carbon $before = null): float
    {
        return (float) request()->user()->business->bills()
            ->where('bills.created_at', '>=', $from)
            ->when($before, fn ($query) => $query->where('bills.created_at', '<', $before))
            ->selectRaw("SUM({$this->totalSql()}) AS sales")
            ->value('sales');
    }

    /**
     * The money that came in from $from until now, for each method: the payments of the
     * sales, without the change, and the later payments for bills of any date. One row for
     * each currency: a bill keeps the currency of its sale when the business changes its currency.
     *
     * @return array<int, array{currency: string, cash: float, digital: float}>
     */
    private function receivedAmounts(Carbon $from): array
    {
        $business = request()->user()->business;
        $paid = Bill::paidAtSaleSql($this->totalSql());
        $sales = $business->bills()->toBase()->where('bills.created_at', '>=', $from)
            ->groupBy('bills.currency', 'method')
            ->selectRaw("bills.currency, CASE WHEN bills.cashReceived IS NULL THEN 'digital' ELSE 'cash' END AS method, SUM({$paid}) AS received")
            ->get();
        $later = BillPayment::query()->toBase()->where('bill_payments.created_at', '>=', $from)
            ->join('bills', 'bills.id', '=', 'bill_payments.bill_id')
            ->where('bills.business_id', $business->id)
            ->groupBy('bills.currency', 'bill_payments.method')
            ->selectRaw('bills.currency, bill_payments.method, SUM(bill_payments.amount) AS received')
            ->get();

        return $sales->concat($later)
            // A bill that is not filled yet (see totalSql()) has no currency.
            ->groupBy(fn ($row) => $row->currency ?? $business->currency)->sortKeys()
            ->map(fn ($rows, $currency) => [
                'currency' => $currency,
                'cash' => round($rows->where('method', 'cash')->sum('received'), 2),
                'digital' => round($rows->where('method', 'digital')->sum('received'), 2),
            ])
            ->values()->all();
    }

    /**
     * The money received today and what the customers still owe. Null for a shop without a
     * debt and without a payment after a sale: there, the money received is the same as the sales.
     */
    private function credit(): ?array
    {
        $business = request()->user()->business;
        $unpaid = $business->unpaidBills();
        if ($unpaid['count'] === 0 && !BillPayment::whereRelation('bill', 'business_id', $business->id)->exists())
            return null;

        return [
            'receivedToday' => $this->receivedAmounts(Carbon::today()),
            'unpaid' => $unpaid,
        ];
    }

    private function calcSales()
    {
        // Each day has its own sum: a day without a sale is 0, not the sales of an older day.
        $salesToday = $this->salesAmount(Carbon::today());
        $salesYesterday = $this->salesAmount(Carbon::yesterday(), Carbon::today());

        if ($salesYesterday == 0 || $salesToday == 0)
            $increasePercentage = null;
        else
            $increasePercentage = ($salesToday - $salesYesterday) / $salesYesterday * 100;

        return ([$salesToday, $increasePercentage]);
    }

    /**Calculate number of bills for each of the last 7 days.
     * Ex: returns [1, 23, 34, 45, 55, 61, 7] where last number (7) is the current day, 61 is yesterday...
     * The result ends with the current day.
     * The sum of the array will be total number of bills created within last 7 days.
     */
    private function calcBillsDailyCount(): array
    {
        $res = request()->user()->business->bills()
            ->whereBetween("created_at", [$this->weekStart(), Carbon::now()])
            ->selectRaw("COUNT(*) as count, DAYOFWEEK(created_at) as day")
            ->groupBy("day")
            ->get();

        $dailyCounts = [0, 0, 0, 0, 0, 0, 0];
        foreach ($res as $dayCount) {
            $dailyCounts[(($dayCount->day - 1) - Carbon::now()->dayOfWeek + 6) % 7] = (int)$dayCount->count;
        }

        return $dailyCounts;
    }

    private function calcMonthlySales(): array
    {
        $res = request()->user()->business->bills()
            ->selectRaw("MONTH(bills.created_at) AS month, SUM({$this->totalSql()}) AS month_sales")
            // From the first day of a month: the same month of the last year is not in the current month.
            ->whereBetween('bills.created_at', [Carbon::now()->startOfMonth()->subMonths(11), Carbon::now()])
            ->groupByRaw('month')
            ->get();

        $monthlySales = [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0];
        foreach ($res as $monthSales) {
            $monthlySales[(($monthSales->month - 1) - Carbon::now()->month + 12) % 12] = round((float)$monthSales->month_sales);
        }

        return $monthlySales;
    }

    private function calcBillsCount(int $countThisWeek)
    {
        // The same days and hours, one week earlier.
        $countLastWeek = request()->user()->business->bills()
            ->whereBetween('created_at', [$this->weekStart()->subWeek(), Carbon::now()->subWeek()])
            ->count();
        if ($countLastWeek == 0 || $countThisWeek == 0)
            $increasePercentage = null;
        else
            $increasePercentage = ($countThisWeek - $countLastWeek) / $countLastWeek * 100;
        return [$countThisWeek, $increasePercentage];
    }

    /** The cash part of the money that came in, in percent. Money that a customer still owes is not in it. */
    private function calcCashPayment(): float
    {
        $received = $this->receivedAmounts($this->weekStart());
        // Below 0: the shop gave more back than it received.
        $cash = max(0, array_sum(array_column($received, 'cash')));
        $digital = max(0, array_sum(array_column($received, 'digital')));

        return $cash + $digital > 0 ? $cash / ($cash + $digital) * 100 : 0;
    }
}
