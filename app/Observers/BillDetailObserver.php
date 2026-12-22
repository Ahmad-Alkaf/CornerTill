<?php

namespace App\Observers;

use App\Models\BillDetail;

class BillDetailObserver
{
    /**
     * Handle the Bill_detail "created" event.
     */
    public function created(BillDetail $bill_detail): void
    {
        $product = $bill_detail->product;
        if (isset($product->stock)) {
            // In SQL, so that two sales at the same time both count.
            $product->decrement('stock', $bill_detail->quantity);
        }
    }
}
