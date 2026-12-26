<?php

namespace App\Models;

use App\Models\Business;
use App\Models\BillDetail;
use App\Models\User;
use App\Support\Currency;
use App\Support\Money;
use App\Support\SaleValues;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/*       This is a Bill
_________________________________________
|                                       |
|              Point of Sale            | <-- Business name
|                                       |
|---------------------------------------|
|        Order Number: 123456           | <-- Bill number
|        Cashier: John Doe              | <-- User name
|                                       |
|---------------------------------------|
|                                       |
| Product         Qty    Price   Amount |
|---------------------------------------|
|                                       |
| Pizza           2      $10     $20    | <-- This is a single Bill_detail
| Burger          1      $8      $8     | <-- another Bill_detail
| Fries           1      $4      $4     | <-- another Bill_detail
|                                       |
|---------------------------------------|
|                                       |
| Total Amount:                 $32     |
| Cash Received:                $50     |
| Change:                       $18     |
|                                       |
|---------------------------------------|
|              Thank You!               |
|_______________________________________|*/
class Bill extends Model
{
    use HasFactory, HasUlids;

    protected static function booted(): void
    {
        // The stored currency follows the same rule as Business::saving: an old
        // Saudi riyal symbol becomes the Saudi riyal sign (the same currency).
        static::saving(function (Bill $bill) {
            if ($bill->currency !== null && $bill->isDirty('currency'))
                $bill->currency = Currency::normalize(
                    $bill->currency,
                    Business::withTrashed()->whereKey($bill->business_id)->value('country'),
                );
        });
    }

    /**
     * The table associated with the model.
     *
     * @var string
     */
    protected $table = 'bills';


    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'cashReceived',
        'bill_details',
        'createdBy_id',
        'business_id',
        // Values of the sale. They do not change when the business changes.
        'taxPercent',
        'currency',
        'total', // tax included
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'cashReceived' => 'float',
        'taxPercent' => 'float',
        'total' => 'float',
    ];


    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'createdBy_id');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function bill_details(): HasMany
    {
        return $this->hasMany(BillDetail::class);
    }

    /** The payments after the sale, the oldest first. */
    public function payments(): HasMany
    {
        return $this->hasMany(BillPayment::class)->orderBy('created_at')->orderBy('id');
    }

    /** What the customer had to pay. A bill that is not filled yet (see SaleValues) has no stored total. */
    public function saleTotal(): float
    {
        return $this->total ?? SaleValues::total(
            $this->bill_details->map(fn (BillDetail $line) => [
                'price' => $line->productName === null ? $line->product->price : $line->price,
                'quantity' => $line->quantity,
            ]),
            $this->taxPercent ?? $this->business->taxPercent,
        );
    }

    /** What the customer still owes, in cents. */
    public function owedCents(): int
    {
        return max(0, $this->openAfterSaleCents() - $this->laterPaymentsCents());
    }

    /** What the sale left open, in cents. A bill with no cash amount was paid digitally, in full. */
    private function openAfterSaleCents(): int
    {
        if ($this->cashReceived === null)
            return 0;
        return max(0, Money::cents($this->saleTotal()) - Money::cents($this->cashReceived));
    }

    private function laterPaymentsCents(?string $method = null): int
    {
        return $this->payments->when($method, fn ($payments) => $payments->where('method', $method))
            ->sum(fn (BillPayment $payment) => Money::cents($payment->amount));
    }

    /** Add a payment after the sale. $at: not today, but the date of an earlier payment. */
    public function receive(float $amount, string $method, ?Carbon $at = null): void
    {
        $payment = $this->payments()->make(['amount' => $amount, 'method' => $method]);
        if ($at)
            $payment->created_at = $at;
        $payment->save();
        $this->unsetRelation('payments');
    }

    /**
     * After an edit, the bill can be smaller than the money that the customer paid. The
     * shop gives the difference back: this adds it as payments below 0, first in the
     * method of the last payment.
     */
    public function giveBackOverpayment(): void
    {
        $tooMuch = $this->laterPaymentsCents() - $this->openAfterSaleCents();
        foreach ($this->payments->reverse()->pluck('method')->unique() as $method) {
            $back = min($tooMuch, $this->laterPaymentsCents($method));
            if ($back <= 0)
                continue;
            $this->payments()->create(['amount' => -$back / 100, 'method' => $method]);
            $tooMuch -= $back;
        }
        $this->unsetRelation('payments');
    }

    /** Not a payment before money was given back: that amount was calculated with it. */
    public function canRemovePayment(BillPayment $payment): bool
    {
        return !$this->payments->contains(
            fn (BillPayment $other) => $other->amount < 0 && $other->created_at >= $payment->created_at,
        );
    }

    /** SQL for what the customer still owes; only for the bills of scopeUnpaid(). */
    public const OWED_SQL = 'ROUND(bills.total - bills.cashReceived - COALESCE('
        . '(SELECT SUM(bill_payments.amount) FROM bill_payments WHERE bill_payments.bill_id = bills.id), 0), 2)';

    /** The bills with money that the customer still owes. */
    public function scopeUnpaid($query)
    {
        $query->whereColumn('bills.cashReceived', '<', 'bills.total')->whereRaw(self::OWED_SQL . ' > 0');
    }


    public function scopeFilter($query, array $filters)
    {
        $query->when($filters['search'] ?? null, function ($query, $search) {
            // The pages show a bill number as "#19f2nbtk": the "#" is not a part of the ID.
            $query->where('id', 'like', '%' . ltrim($search, '# ') . '%');
        })->when($filters['unpaid'] ?? null, fn ($query) => $query->unpaid());
    }
}