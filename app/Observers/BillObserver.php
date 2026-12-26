<?php

namespace App\Observers;

use App\Models\Bill;

class BillObserver
{
    /**
     * Handle the Bill "deleting" event.
     */
    public function deleting(Bill $bill): void
    {
        $bill->payments()->delete();
        $bill->returnToStock();
    }

}
