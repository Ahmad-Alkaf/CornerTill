<?php

namespace App\Http\Requests\Bill;

use App\Models\BillPayment;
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
            'id' => 'nullable|string', // the bill that this request edits
            // The ID that the page made for the new bill (a ULID, lower case as our IDs).
            // A page of an older version does not send it.
            'newId' => ['nullable', 'string', 'regex:/\A[0-7][0-9a-hjkmnp-tv-z]{25}\z/'],
            'cashReceived' => 'nullable|decimal:0,8|min:0|max:999999999',
            // What the page of the cashier showed. A page of an older version does not send them.
            'total' => 'nullable|numeric',
            'payments' => 'nullable|array',
            'payments.*.id' => 'required|string',
            // How the customer pays what an update leaves open: now (cash, digital), or later.
            'rest' => ['nullable', Rule::in([...BillPayment::METHODS, 'later'])],
            'bill_details' => 'required|array|min:1',
            'bill_details.*.quantity' => 'required|integer|min:0|max:9999',
            // BillController::store finds the products and has a clear message for a missing one.
            'bill_details.*.product_id' => 'required|string',
        ];
    }
}
