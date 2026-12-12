<?php

namespace App\Http\Requests\Business;

use App\Models\Business;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class StoreBusinessRequest extends FormRequest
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
            // Not unique: shops in different places can have the same name.
            'name' => 'required|string|max:50|min:3',
            'logoFile' => 'nullable|image|mimes:jpeg,jpg,png,apng,bmp,webp,gif|max:2048',//max file 2 MB
            // The sign-up form sends only the name, and the country, currency, and phone
            // code from the browser. RegisterController gives the defaults of the others.
            'phone' => 'nullable|string|max:15|min:4|unique:' . Business::class,
            'countryCallingCode' => 'nullable|string|max:6',
            'taxPercent' => 'nullable|decimal:0,8|min:0|max:10',//0.5 is 50% tax rate
            'currency' => 'nullable|string|max:5',
            'country' => 'nullable|string|max:50',
            'city' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
            'taxIdentificationNumber' => 'nullable|string|max:255',
        ];
    }
}
