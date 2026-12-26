<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money that the shop received for a bill after the sale. The payment at the sale is in the
 * bill (Bill::paidAtSaleCents()). An amount below 0 is money that the shop gave back, because
 * an edit made the bill smaller than the money that the customer had paid.
 */
class BillPayment extends Model
{
    use HasUlids;

    public const METHODS = ['cash', 'digital'];

    /** The largest amount that an account can enter: more is a scanned barcode. */
    public const MAX = 999999999;

    protected $table = 'bill_payments';

    /** @var array<int, string> */
    protected $fillable = ['amount', 'method'];

    /** @var array<int, string> */
    protected $hidden = ['bill_id', 'updated_at'];

    /** @var array<string, string> */
    protected $casts = ['amount' => 'float'];

    public function bill(): BelongsTo
    {
        return $this->belongsTo(Bill::class);
    }
}
