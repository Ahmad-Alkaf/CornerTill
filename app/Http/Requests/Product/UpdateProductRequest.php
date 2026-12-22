<?php

namespace App\Http\Requests\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->product);
    }

    /**
     * "Update Stock" sends `stockChange`, the number to add to the stock of this
     * moment. The page can be older than the last sales, so a new total that the
     * page calculated would undo them.
     */
    protected function prepareForValidation(): void
    {
        if (!$this->filled('stockChange'))
            return;
        $change = filter_var($this->input('stockChange'), FILTER_VALIDATE_INT);
        if ($change === false)
            $this->merge(['stock' => $this->input('stockChange')]); // fails the integer rule
        else if ($change !== 0)
            $this->merge(['stock' => (int) $this->product->stock + $change]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'string',
                'max:255',
                Rule::unique('products')->where(function ($query) {
                    return $query->where('business_id', Auth::user()->business_id); //unique only to the same business
                })->ignore($this->id)
            ],
            'price' => 'nullable|decimal:0,8|min:0|max:999999999',
            'imageFile' => 'nullable|image|mimes:jpeg,jpg,png,apng,bmp,webp,gif|max:2048',
            //size of 2 MB at most
            'barcode' => 'nullable|string|max:16',
            // More items sold than counted give a stock below 0: it can stay or go up.
            'stock' => ['nullable', 'integer', 'min:' . min(0, (int) $this->product->stock), 'max:9999'],
            'img' => 'nullable|string|max:250',
            'description' => 'nullable|string|max:500',
        ];
    }
}
