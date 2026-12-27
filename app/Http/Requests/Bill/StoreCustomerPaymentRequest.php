<?php

namespace App\Http\Requests\Bill;

use App\Support\CustomerName;

/** One payment for all unpaid bills of a customer: the amounts and the method have the rules of a payment for one bill. */
class StoreCustomerPaymentRequest extends StoreBillPaymentRequest
{
    /** Each account of the business. The controller reads only the bills of this business. */
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['customerName' => 'required|string|max:' . CustomerName::MAX] + parent::rules();
    }
}
