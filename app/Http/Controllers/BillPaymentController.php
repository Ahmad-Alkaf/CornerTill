<?php

namespace App\Http\Controllers;

use App\Http\Requests\Bill\StoreBillPaymentRequest;
use App\Http\Requests\Bill\StoreCustomerPaymentRequest;
use App\Models\Bill;
use App\Models\BillPayment;
use App\Models\Business;
use App\Support\Money;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** The payments that a shop receives for a bill after the sale. */
class BillPaymentController extends Controller
{
    /**
     * Receive a payment. The bill keeps its ID, so the link on the receipt stays valid.
     *
     * The same money is saved one time only: a second request with the same ID (a double
     * click, a retry after a lost answer) finds the first payment, and a page that does not
     * show the payment of another person yet gets a message with the new amount.
     */
    public function store(StoreBillPaymentRequest $request, Bill $bill): RedirectResponse
    {
        $payment = $request->validated();
        $owed = self::saveOnce(fn () => $this->save($bill, $payment));
        if ($owed === null)
            return self::billIsGone();

        return redirect()->back()->with('success', $owed > 0
            ? __('Payment saved. The customer still owes :amount.', ['amount' => $this->money($bill, $owed)])
            : __('Payment saved. The bill is paid.'));
    }

    /** All of $save is saved, or nothing. */
    private static function saveOnce(Closure $save): mixed
    {
        try {
            return DB::transaction($save, 3);
        } catch (UniqueConstraintViolationException) {
            throw self::isOfOtherBills();
        }
    }

    /**
     * The ID of the request is the ID of a payment of other bills. The amount can also be from
     * there, so nothing is saved, and the message does not say that this customer paid.
     */
    private static function isOfOtherBills(): ValidationException
    {
        return ValidationException::withMessages([
            'amount' => __('This payment was sent before for other bills, so nothing was saved now. Check the customer and the amount, then save again.'),
            // The page makes a new ID for the next payment.
            'id' => 'used',
        ]);
    }

    /** The digits of $id, the ID of a request for all bills of a customer, that count its payments. */
    private const COUNTER = 4;

    /**
     * Receive one amount for all unpaid bills of a customer, the oldest bill first. All of it
     * is saved, or nothing. Each bill gets its own payment. Their IDs start with the ID of the
     * request, so the same money is saved one time only, as in store().
     */
    public function storeForCustomer(StoreCustomerPaymentRequest $request): RedirectResponse
    {
        $payment = $request->validated();
        $business = $request->user()->business;
        // Not locked: a search with a lock can also lock the bills of other customers.
        $ids = $business->bills()->unpaid()->ofCustomer($payment['customerName'], exact: true)->pluck('bills.id');

        [$owed, $currency] = self::saveOnce(function () use ($business, $payment, $ids) {
            // Requests for one of these bills wait for each other here, all in one sequence.
            $bills = $business->bills()->whereKey($ids)->ofCustomer($payment['customerName'], exact: true)
                ->orderBy('id')->lockForUpdate()->get()
                ->load('payments')->filter(fn (Bill $bill) => $bill->owedCents() > 0)->sortBy(['created_at', 'id']);
            $owed = $bills->sum(fn (Bill $bill) => $bill->owedCents());
            $currency = $bills->first()?->currency ?? $business->currency;
            return [$owed - $this->saveForBills($bills, $payment, $owed, $currency, $business), $currency];
        });

        return redirect()->back()->with('success', $owed > 0
            ? __('Payment saved. The customer still owes :amount.', ['amount' => Money::format($owed, $currency)])
            : __('Payment saved. All bills of this customer are paid.'));
    }

    /** @return int the money that was saved now, in cents: 0 when an earlier request saved it */
    private function saveForBills(Collection $bills, array $payment, int $owed, ?string $currency, Business $business): int
    {
        $amount = Money::cents($payment['amount']);
        $group = substr($payment['id'], 0, -self::COUNTER);
        $saved = BillPayment::where('id', 'like', $group . '%')->get();
        if ($saved->isNotEmpty()) {
            $isOfCustomer = $business->bills()->ofCustomer($payment['customerName'], exact: true)
                ->whereKey($saved->pluck('bill_id'))->count() === $saved->count();
            if (!$isOfCustomer)
                throw self::isOfOtherBills();
            $savedAmount = $saved->sum(fn (BillPayment $part) => Money::cents($part->amount));
            if ($savedAmount === $amount && $saved->every('method', $payment['method']))
                return 0;
            throw ValidationException::withMessages([
                'amount' => __('A payment of :amount was saved before your last change. Check the bills of this customer. Save again only if this is new money.', ['amount' => Money::format($savedAmount, $currency)]),
                'id' => 'used',
            ]);
        }
        if ($owed === 0)
            throw ValidationException::withMessages(['amount' => __('This customer owes nothing now. Nothing was saved.')]);
        // The page offers one payment only for bills in one currency.
        if ($owed !== Money::cents($payment['owed']) || $bills->pluck('currency')->unique()->count() > 1)
            throw ValidationException::withMessages(['amount' => __('The bills of this customer changed in another window. The customer owes :amount now. Save again only if this is new money.', ['amount' => Money::format($owed, $currency)])]);
        if ($amount > $owed)
            throw ValidationException::withMessages(['amount' => __('The customer owes only :amount.', ['amount' => Money::format($owed, $currency)])]);

        $left = $amount;
        foreach ($bills->values() as $number => $bill) {
            $part = min($left, $bill->owedCents());
            if ($part === 0)
                break;
            $new = $bill->payments()->make(['amount' => $part / 100, 'method' => $payment['method']]);
            $new->id = $group . str_pad((string) $number, self::COUNTER, '0', STR_PAD_LEFT);
            $new->save();
            $left -= $part;
        }
        return $amount;
    }

    /** @return int|null what the customer still owes, in cents; null: the bill does not exist any more */
    private function save(Bill $bill, array $payment): ?int
    {
        // Requests for one bill wait for each other here.
        $bill = Bill::whereKey($bill->id)->lockForUpdate()->first();
        if (!$bill)
            return null;

        $amount = Money::cents($payment['amount']);
        $owed = $bill->owedCents();
        if ($saved = $bill->payments->firstWhere('id', $payment['id'])) {
            if (Money::cents($saved->amount) === $amount && $saved->method === $payment['method'])
                return $owed;
            throw ValidationException::withMessages([
                'amount' => __('A payment of :amount was saved before your last change. Check the payments of this bill. Save again only if this is new money.', ['amount' => $this->money($bill, Money::cents($saved->amount))]),
                'id' => 'used',
            ]);
        }
        if ($owed === 0)
            throw ValidationException::withMessages(['amount' => __('This bill is paid already. Nothing was saved.')]);
        if ($owed !== Money::cents($payment['owed']))
            throw ValidationException::withMessages(['amount' => __('This bill changed in another window. The customer owes :amount now. Save again only if this is new money.', ['amount' => $this->money($bill, $owed)])]);
        if ($amount > $owed)
            throw ValidationException::withMessages(['amount' => __('The customer owes only :amount.', ['amount' => $this->money($bill, $owed)])]);

        $new = $bill->payments()->make(['amount' => $payment['amount'], 'method' => $payment['method']]);
        $new->id = $payment['id'];
        $new->save();
        return $owed - $amount;
    }

    /** The amount for a message, in the currency of the bill. */
    private function money(Bill $bill, int $cents): string
    {
        return Money::format($cents, $bill->currency ?? $bill->business->currency);
    }

    /** Remove a payment that was entered by mistake. The customer owes the amount again. */
    public function destroy(Bill $bill, BillPayment $payment): RedirectResponse
    {
        Gate::authorize('update', $bill);

        $removed = DB::transaction(function () use ($bill, $payment) {
            $bill = Bill::whereKey($bill->id)->lockForUpdate()->first();
            if (!$bill)
                return false;
            if (!$bill->canRemovePayment($payment))
                throw ValidationException::withMessages(['serverError' => __('This payment cannot be removed, because the shop gave money back after it.')]);
            return BillPayment::whereKey($payment->id)->delete() > 0;
        }, 3);
        // Another request removed it: the page shows the result.
        return $removed ? redirect()->back()->with('success', __('Successfully deleted')) : redirect()->back();
    }

    /** The bill was deleted, so its page does not exist any more: the list, with the filter that it had. */
    public static function billIsGone(): RedirectResponse
    {
        $list = route('bill.index');
        $previous = url()->previous();
        return redirect(strtok($previous, '?') === $list ? $previous : $list, 303)
            ->with('error', __('This bill was changed or deleted in another window. Open it again on the Bills page.'));
    }
}
