<?php

namespace App\Http\Requests\Auth;

use App\Http\Controllers\Auth\RegisterController;
use App\Http\Requests\Business\StoreBusinessRequest;
use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class RegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The sign-up form has no field for the country, currency, and phone code of the
     * business: the browser sends them. A value that the rules would refuse is dropped,
     * so the default of RegisterController applies, and the sign-up does not fail on a
     * value that the owner cannot see or change.
     */
    protected function prepareForValidation(): void
    {
        // After Google the form has no password field. A blank value (TrimStrings keeps
        // the spaces of a password) is no password, so the account gets a random one.
        $password = $this->input('password');
        if (is_string($password) && trim($password) === '' && $this->passwordIsOptional())
            $this->merge(['password' => null]);

        $business = $this->input('business');
        if (!is_array($business))
            return;

        foreach (['country' => 50, 'currency' => 5, 'countryCallingCode' => 6] as $key => $max) {
            if (array_key_exists($key, $business) && !(is_string($business[$key]) && mb_strlen($business[$key]) <= $max))
                unset($business[$key]);
        }
        $this->merge(['business' => $business]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\Rule|array|string>
     */
    public function rules(): array
    {
        //Re-use StoreBusinessRequest rules. And append `business.` to each key.
        $businessRules = (new StoreBusinessRequest)->rules();
        $fixedBusinessRules = [];
        foreach ($businessRules as $rule => $value) {
            $fixedBusinessRules['business.' . $rule] = $value;
        }
        return [
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:' . User::class,
            // No confirmation field: the short sign-up form asks for the password once.
            // After Google (a confirmed email, and the form sends that email) the form
            // has no password field: RegisterController gives the account a random password.
            'password' => $this->passwordIsOptional()
                ? ['nullable', Password::defaults()]
                : ['required', Password::defaults()],
            'role' => ['required', Rule::in(User::$ROLES)],
            ...$fixedBusinessRules,
        ];
    }

    /** True after Google confirmed the email that the form sends (OAuthRegister). */
    private function passwordIsOptional(): bool
    {
        $oauth = RegisterController::oauthInfo();
        return ($oauth['passwordless'] ?? false)
            && RegisterController::isOAuthEmail($oauth, $this->input('email'));
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if (!Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (!RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->input('email')) . '|' . $this->ip());
    }
}
