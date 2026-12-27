<?php

namespace App\Models;

use App\Models\Business;
use App\Models\BillDetail;
use App\Models\User;
use App\Support\Currency;
use App\Support\CustomerName;
use App\Support\Money;
use App\Support\SaleValues;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
        'paidAtSale', // only on an edited bill, see paidAtSaleCents()
        'editId', // the last edit
    ];

    /**
     * Only the accounts of the business can see the name of the customer, and each person
     * with the link can read the page data of a receipt. So a page must ask for the name.
     *
     * @var array<int, string>
     */
    protected $hidden = ['customerName', 'customerKey'];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'cashReceived' => 'float',
        'taxPercent' => 'float',
        'total' => 'float',
        'paidAtSale' => 'float',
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

    /**
     * The money for the bill at the sale, without the change, in cents. A bill with no cash
     * amount was paid digitally, in full. An edit changes the total and not this money, so
     * the edited bill has the amount.
     */
    public function paidAtSaleCents(): int
    {
        if ($this->paidAtSale !== null)
            return Money::cents($this->paidAtSale);
        $total = Money::cents($this->saleTotal());
        return $this->cashReceived === null ? $total : min($total, Money::cents($this->cashReceived));
    }

    /** The total minus all the money for the bill, in cents. Below 0, only during an edit: the shop must give this back. */
    public function balanceCents(): int
    {
        return Money::cents($this->saleTotal()) - $this->paidAtSaleCents()
            - $this->payments->sum(fn (BillPayment $payment) => Money::cents($payment->amount));
    }

    /** What the customer still owes, in cents. */
    public function owedCents(): int
    {
        return max(0, $this->balanceCents());
    }

    /** The quantities of the bill go back to the stock. */
    public function returnToStock(): void
    {
        foreach ($this->bill_details()->with('product')->get() as $line)
            if (isset($line->product->stock))
                $line->product->increment('stock', $line->quantity);
    }

    /** Not a payment before money was given back: that amount was calculated with it. */
    public function canRemovePayment(BillPayment $payment): bool
    {
        return !$this->payments->contains(
            fn (BillPayment $other) => $other->amount < 0 && $other->created_at >= $payment->created_at,
        );
    }

    /**
     * SQL for paidAtSaleCents(), but not in cents.
     *
     * @param string $total SQL for the total of the bill
     */
    public static function paidAtSaleSql(string $total = 'bills.total'): string
    {
        return "COALESCE(bills.paidAtSale, CASE WHEN bills.cashReceived < {$total} THEN bills.cashReceived ELSE {$total} END)";
    }

    /** The columns of the name are invisible (see the migration): a query without this does not read them. */
    public function scopeWithCustomerName($query)
    {
        $query->select('bills.*')->addSelect('bills.customerName', 'bills.customerKey');
    }

    /** The name of the customer as it is in the database now. */
    public function readCustomerName(): ?string
    {
        return static::whereKey($this->id)->toBase()->value('customerName');
    }

    /**
     * Write, change, or remove (null) the name of the customer. A bill gets a name only while
     * the customer owes money. A name that it has already can change also later.
     *
     * This is not an edit of the bill: nothing on the receipt changes, so `updated_at` (the date
     * of the change on the receipt, and the limit of the plan) stays.
     *
     * @return bool false: the bill is paid and has no name, so nothing was saved
     */
    public function nameCustomer(?string $name): bool
    {
        $name = CustomerName::clean($name);
        if ($name !== null && $this->load('payments')->owedCents() === 0 && $this->readCustomerName() === null)
            return false;
        static::whereKey($this->id)->toBase()->update(self::nameColumns($name));
        return true;
    }

    /** @return array{customerName: ?string, customerKey: ?string} */
    public static function nameColumns(?string $name): array
    {
        $name = CustomerName::clean($name);
        return ['customerName' => $name, 'customerKey' => $name === null ? null : CustomerName::key($name)];
    }

    /** The bills with a name. MySQL does not select this index itself, and then it calculates the debt of each bill of the shop. */
    public function scopeNamed($query)
    {
        $query->forceIndex('bills_customer_index')->whereNotNull('bills.customerKey');
    }

    /**
     * The bills of the customers with each word of this text in the name, in any sequence: many
     * people leave out the name in the middle. The search ignores the spaces of the name, because
     * عبد الله and عبدالله are often one name.
     *
     * @param bool $exact only the customer with this name
     */
    public function scopeOfCustomer($query, string $name, bool $exact = false)
    {
        $key = CustomerName::key($name);
        if ($exact || $key === '') {
            $query->where('bills.customerKey', $key);
            return;
        }
        $query->named();
        foreach (array_unique(explode(' ', $key)) as $word)
            $query->whereRaw("INSTR(REPLACE(bills.customerKey, ' ', ''), ?) > 0", [$word]);
    }

    /** SQL for what the customer still owes. */
    public static function owedSql(): string
    {
        return 'ROUND(bills.total - ' . self::paidAtSaleSql() . ' - COALESCE('
            . '(SELECT SUM(bill_payments.amount) FROM bill_payments WHERE bill_payments.bill_id = bills.id), 0), 2)';
    }

    /** The bills with money that the customer still owes. */
    public function scopeUnpaid($query)
    {
        // The first condition leaves few bills for the sum of the payments.
        $query->where(fn ($query) => $query->whereColumn('bills.cashReceived', '<', 'bills.total')->orWhereNotNull('bills.paidAtSale'))
            ->whereRaw(self::owedSql() . ' > 0');
    }


    public function scopeFilter($query, array $filters)
    {
        $query->when($filters['search'] ?? null, function ($query, $search) {
            // The pages show a bill number as "#19f2nbtk": the "#" is not a part of the ID.
            $query->where('id', 'like', '%' . ltrim($search, '# ') . '%');
        })->when($filters['unpaid'] ?? null, fn ($query) => $query->unpaid());
    }
}