<?php

namespace App\Http\Controllers;

use App\Http\Requests\Bill\StoreBillPaymentRequest;
use App\Models\Bill;
use App\Models\BillPayment;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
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
        try {
            $owed = DB::transaction(fn () => $this->save($bill, $payment, $payment['id']), 3);
        } catch (UniqueConstraintViolationException) {
            // The ID of a payment of another bill: the server makes a new one.
            $owed = DB::transaction(fn () => $this->save($bill, $payment, null), 3);
        }
        if ($owed === null)
            return self::billIsGone();

        return redirect()->back()->with('success', $owed > 0
            ? __('Payment saved. The customer still owes :amount.', ['amount' => $this->money($bill, $owed)])
            : __('Payment saved. The bill is paid.'));
    }

    /** @return int|null what the customer still owes, in cents; null: the bill does not exist any more */
    private function save(Bill $bill, array $payment, ?string $id): ?int
    {
        // Requests for one bill wait for each other here.
        $bill = Bill::whereKey($bill->id)->lockForUpdate()->first();
        if (!$bill)
            return null;

        $amount = Money::cents($payment['amount']);
        $owed = $bill->owedCents();
        if ($id !== null && ($saved = $bill->payments->firstWhere('id', $id))) {
            if (Money::cents($saved->amount) === $amount && $saved->method === $payment['method'])
                return $owed;
            throw ValidationException::withMessages([
                'amount' => __('A payment of :amount was saved before your last change. Check the payments of this bill. Save again only if this is new money.', ['amount' => $this->money($bill, Money::cents($saved->amount))]),
                // The page makes a new ID for the next payment.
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
        if ($id !== null)
            $new->id = $id;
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
