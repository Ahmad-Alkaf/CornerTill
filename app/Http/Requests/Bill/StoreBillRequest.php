<?php

namespace App\Http\Requests\Bill;

use App\Models\BillPayment;
use App\Support\CustomerName;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StoreBillRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Auth::check();
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // The ID that the page made for the new bill, or for the edit (a ULID, lower case as our IDs).
            // A page of an older version does not send it.
            'newId' => ['nullable', 'string', 'regex:/\A[0-7][0-9a-hjkmnp-tv-z]{25}\z/'],
            // The payment of a new bill. NULL: paid digitally, in full.
            'cashReceived' => 'nullable|decimal:0,8|min:0|max:' . BillPayment::MAX,
            // What the page of the cashier showed. A page of an older version does not send them.
            'total' => 'nullable|numeric',
            'lastEditId' => 'nullable|string',
            'payments' => 'nullable|array',
            'payments.*.id' => 'required|string',

            'id' => 'nullable|string', // the bill that this request edits
            // How the difference to the new total moves: now (cash, digital), or the customer pays later.
            'rest' => ['nullable', Rule::in([...BillPayment::METHODS, 'later'])],
            // The correction of the payment at the sale. The amount is without the change.
            'salePayment' => 'nullable|array:amount,method',
            'salePayment.amount' => 'required_with:salePayment|decimal:0,2|min:0|max:' . BillPayment::MAX,
            'salePayment.method' => ['required_with:salePayment', Rule::in(BillPayment::METHODS)],

            // Null: no name. An edit without it keeps the name of the bill.
            'customerName' => 'nullable|string|max:' . CustomerName::MAX,

            'bill_details' => 'required|array|min:1',
            'bill_details.*.quantity' => 'required|integer|min:0|max:9999',
            // BillController::store finds the products and has a clear message for a missing one.
            'bill_details.*.product_id' => 'required|string',
        ];
    }
}
