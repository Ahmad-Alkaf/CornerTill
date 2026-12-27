<?php

namespace App\Http\Requests\Bill;

use App\Models\BillPayment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBillPaymentRequest extends FormRequest
{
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
            // The page makes the ID (a ULID, lower case as our IDs) and sends it again with the same payment.
            'id' => ['required', 'string', 'regex:/\A[0-7][0-9a-hjkmnp-tv-z]{25}\z/'],
            'amount' => 'required|decimal:0,2|gt:0|max:' . BillPayment::MAX,
            'method' => ['required', Rule::in(BillPayment::METHODS)],
            // What the page showed: another person can have received money since then.
            'owed' => 'required|decimal:0,2|min:0',
        ];
    }

    public function messages(): array
    {
        $amount = __('Enter an amount up to 999,999,999 with at most 2 decimals, for example 12.50.');
        return ['amount.decimal' => $amount, 'amount.max' => $amount];
    }
}
