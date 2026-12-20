<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     */
    public function update(Request $request): RedirectResponse
    {
        // An account that signed up with Google has a password that nobody knows
        // (`has_password` false): it chooses its first password without the current one.
        $validated = $request->validate([
            ...($request->user()->has_password === false ? [] : ['current_password' => ['required', 'current_password']]),
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user()->forceFill([
            'password' => Hash::make($validated['password']),
            'has_password' => true,
        ])->save();

        return back()->with('success', __('Successfully updated'));
    }
}
