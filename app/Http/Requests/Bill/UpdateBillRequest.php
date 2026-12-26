<?php

namespace App\Http\Requests\Bill;

use App\Support\CustomerName;
use Illuminate\Foundation\Http\FormRequest;

/** The name of the customer. The other values of a bill change on the checkout page (StoreBillRequest). */
class UpdateBillRequest extends FormRequest
{
    /** As for a payment: the customer can come back to another cashier. */
    public function authorize(): bool
    {
        return $this->user()->can('receivePayment', $this->bill);
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'customerName' => 'present|nullable|string|max:' . CustomerName::MAX, // null: remove it
            'shownName' => 'present|nullable|string', // what the page showed: another person can have changed it
            'allBills' => 'boolean', // also on the other bills of this customer
            'showCustomer' => 'boolean', // the answer is the list of the customer with the new name
            'unpaid' => 'boolean', // the filter of this list
        ];
    }
}
