<?php

namespace App\Observers;

use App\Models\BillDetail;
use App\Models\Bill;

class BillObserver
{
    /**
     * Handle the Bill "deleting" event.
     */
    public function deleting(Bill $bill): void
    {
        $bill->payments()->delete();
        $bill_details = $bill->bill_details()->with('product')->get();
        foreach ($bill_details as $bill_detail) {
            $product = $bill_detail->product;
            if (isset($product->stock)) {
                $product->increment('stock', $bill_detail->quantity);
            }
        }
    }

}
