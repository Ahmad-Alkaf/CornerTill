<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class OAuthRegister extends Controller
{
    /** The plan and period that the visitor chose before the provider's page. */
    private const PLAN_SESSION_KEY = 'oauthRegisterPlan';

    /**
     * True when the provider is known and its switch is on
     * (SOCIAL_GOOGLE_ENABLED, SOCIAL_GITHUB_ENABLED, SOCIAL_X_ENABLED).
     */
    private function isEnabled(string $provider): bool
    {
        return in_array($provider, ['github', 'x', 'google'], true)
            && config('features.social.' . $provider) === true;
    }

    public function redirect(string $provider)
    {
        if ($this->isEnabled($provider)) {
            if ($provider == 'x')
                $provider = 'twitter-oauth-2';
            // The plan and period wait in the session. The OAuth `state` parameter
            // belongs to Socialite: it checks it in callback() (CSRF protection).
            $plan = request()->query('plan');
            $period = request()->query('period');
            if (is_string($plan) && $plan !== '' && is_string($period) && $period !== '')
                session()->put(self::PLAN_SESSION_KEY, ['plan' => $plan, 'period' => $period]);
            else session()->forget(self::PLAN_SESSION_KEY);
            return Socialite::driver($provider)->redirect();
        }
        abort(404);
    }

    public function callback(string $provider)
    {
        if ($this->isEnabled($provider)) {
            // The name that the sign-up form shows ("Google confirmed your email address").
            $providerName = ['google' => 'Google', 'github' => 'GitHub', 'x' => 'X'][$provider];
            $driver = $provider == 'x' ? 'twitter-oauth-2' : $provider;

            // Not stateless(): Socialite compares the `state` of the provider's answer
            // with the session, so an attacker cannot make a victim finish the
            // attacker's sign-in (and register with the attacker's confirmed email).
            try {
                $userInfo = Socialite::driver($driver)->user();
            } catch (\Exception $e) {
                return redirect()->back()->with('error', __('Whoops, something went wrong!'));
            }

            $email = $userInfo->email ?? null;
            // The plan and period (not personal data) go back into the URL of the sign-up form.
            $query = session()->pull(self::PLAN_SESSION_KEY);

            // Google only (GitHub and X are off, and they keep the sign-up form with a
            // password): Google says if it confirmed the email (OpenID `email_verified`).
            $googleConfirmed = $provider === 'google' && is_string($email) && $email !== ''
                && filter_var($userInfo->getRaw()['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

            if ($provider === 'google' && is_string($email) && $email !== '') {
                $user = User::withTrashed()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->first();
                if ($user)
                    return $this->signInWithGoogle($user, $googleConfirmed);
            }

            // The name and email stay on the server, in the session (not in the URL:
            // a URL goes into server logs and the browser history).
            // RegisterController marks the email as confirmed only when the form
            // sends this same email and `confirmed` is true. With `passwordless`,
            // the form asks no password (Google confirmed the email).
            session()->put(RegisterController::OAUTH_SESSION_KEY, [
                'name' => $userInfo->name ?? $userInfo->nickname ?? null,
                'email' => $email,
                'provider' => $providerName,
                'confirmed' => $provider !== 'google' || $googleConfirmed,
                'passwordless' => $googleConfirmed,
                'expires_at' => now()->addHour()->getTimestamp(),
            ]);

            return redirect()->route('register', is_array($query) ? $query : []);
        }

        abort(404);
    }

    /**
     * A Google answer with the email of an existing account. The account signs in only
     * when Google confirmed the email (no account linking on an email that Google did
     * not confirm). Each refusal goes back to the login page with the reason, and signs
     * in nobody.
     */
    private function signInWithGoogle(User $user, bool $googleConfirmed): RedirectResponse
    {
        // The login page shows the `google` error above the "Continue with Google" button.
        $refuse = fn (string $message) => redirect()->route('login')->withErrors(['google' => $message]);

        if (!$googleConfirmed)
            return $refuse(__('Google did not confirm this email address. Log in with your email and password.'));

        // The business first: deleting a business also deletes its accounts, and its
        // message gives the restore date (as on the password login).
        $business = Business::withTrashed()->find($user->business_id);
        if (!$business)
            return $refuse(__('auth.failed'));
        if ($business->trashed())
            return $refuse($business->deletedMessage());

        if ($user->trashed())
            return $refuse(__('This account is deleted. The owner of the business can restore it.'));

        $passwordReplaced = false;
        if (!$user->hasVerifiedEmail()) {
            // Google links an account with an unconfirmed email only when the account
            // signed up a business that has nothing yet (no other account, product, or
            // bill): the account never got into the app. Other unconfirmed accounts are
            // refused: an account that a business added (that business could be unknown
            // to the person, and its owner knows the password), and an account whose
            // email changed (the new address could be a typo that another person owns).
            $businessHasData = User::withTrashed()->where('business_id', $business->id)->whereKeyNot($user->getKey())->exists()
                || DB::table('products')->where('business_id', $business->id)->exists()
                || DB::table('bills')->where('business_id', $business->id)->exists();
            if ($businessHasData)
                return $refuse(__('This account has not confirmed its email address yet. Open the link in the email from CornerTill, or use "Forgot your password?".'));

            // A person who signed up with this email before, without access to it, knows
            // the password: the account gets a new random password and "remember me"
            // token, and AuthenticateSession (web middleware group) ends each session
            // that has the old password.
            $user->forceFill([
                'email_verified_at' => now(),
                'password' => Str::random(64),
                'has_password' => false,
                'remember_token' => Str::random(60),
            ])->save();
            $passwordReplaced = true;
        }

        Auth::login($user);
        session()->regenerate();
        // The sign-up data of an earlier Google answer is not used any more.
        session()->forget(RegisterController::OAUTH_SESSION_KEY);

        // Only one message: the toast stays on the screen for a time that the length of
        // the first message sets.
        return $passwordReplaced
            ? redirect()->intended(RouteServiceProvider::HOME)->with('warning', __('Google confirmed your email address. Your old CornerTill password does not work any more: to log in with a password, choose a new one in your profile.'))
            : redirect()->intended(RouteServiceProvider::HOME)->with('message', __('Welcome :name', ['name' => $user->name]));
    }
}
