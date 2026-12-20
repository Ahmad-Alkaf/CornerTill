<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\User;
use App\Providers\RouteServiceProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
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
            // password): true when Google owns the email address (googleOwnsEmail()).
            $googleConfirmed = $provider === 'google' && is_string($email) && $email !== ''
                && self::googleOwnsEmail($userInfo->getRaw(), $email);

            if ($provider === 'google' && is_string($email) && $email !== '') {
                // MySQL compares with utf8mb4_unicode_ci: accents are ignored, and "ß" is
                // "ss". So the query can also find a different address ("sara@exämple.com"
                // for "sara@example.com"); only the same address signs in.
                $candidates = User::withTrashed()->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->get();
                $user = self::sameEmail($candidates, $email);
                if ($user)
                    return $this->signInWithGoogle($user, $googleConfirmed);
                // A look-alike address exists: no sign-in (and the sign-up would refuse the
                // email as taken).
                if ($candidates->isNotEmpty())
                    return self::refuse(__('CornerTill cannot sign you in with Google for this email address. Log in with your email and password, or contact support@kaflabs.com.'));
            }

            // The name and email stay on the server, in the session (not in the URL:
            // a URL goes into server logs and the browser history).
            // RegisterController marks the email as confirmed only when the form
            // sends this same email and `confirmed` is true. With `passwordless`,
            // the form asks no password (Google owns the email address).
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
     * True when Google owns the email address, as Google's "Verify the Google ID token"
     * guide says: a Gmail address, or a confirmed address with `hd` (Google Workspace).
     * For another address, `email_verified` tells only that Google checked the address
     * when the Google account was made; the mailbox can have another owner now.
     */
    public static function googleOwnsEmail(array $claims, string $email): bool
    {
        if (!filter_var($claims['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN))
            return false;
        $domain = mb_strtolower(substr((string) strrchr($email, '@'), 1));
        return in_array($domain, ['gmail.com', 'googlemail.com'], true)
            || (is_string($claims['hd'] ?? null) && $claims['hd'] !== '');
    }

    /**
     * The account with exactly this email address (only the case of the ASCII letters
     * ignored, as RegisterController::isOAuthEmail()), not an address that the database
     * collation or a Unicode case folding thinks is equal (accents, "ß" and "ss", the
     * Kelvin sign and "k").
     *
     * @param iterable<User> $candidates
     */
    public static function sameEmail(iterable $candidates, string $email): ?User
    {
        foreach ($candidates as $candidate) {
            if (strcasecmp((string) $candidate->email, $email) === 0)
                return $candidate;
        }
        return null;
    }

    /** Back to the login page; it shows the `google` error above the "Continue with Google" button. */
    private static function refuse(string $message): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['google' => $message]);
    }

    /**
     * A Google answer with the email of an existing account. The account signs in only
     * when Google owns the email address (no account linking on another address) and the
     * account confirmed its email before. Each refusal signs in nobody and changes nothing.
     */
    private function signInWithGoogle(User $user, bool $googleConfirmed): RedirectResponse
    {
        // First, so that the answer tells nothing about the account to a person who
        // does not own the address.
        if (!$googleConfirmed)
            return self::refuse(__('CornerTill cannot sign you in with Google for this email address. Log in with your email and password, or contact support@kaflabs.com.'));

        // The business first: deleting a business also deletes its accounts, and its
        // message gives the restore date (as on the password login).
        $business = Business::withTrashed()->find($user->business_id);
        if (!$business)
            return self::refuse(__('auth.failed'));
        if ($business->trashed())
            return self::refuse($business->deletedMessage());

        if ($user->trashed())
            return self::refuse(__('This account is deleted. The owner of the business can restore it.'));

        // An account with an unconfirmed email is not linked: a business can add an
        // address that the person does not know, an owner can change the email to an
        // address with a typo, and a person can sign up with an address of another
        // person. The confirmation link (or a password reset) confirms the email; after
        // that, Google signs the account in.
        if (!$user->hasVerifiedEmail())
            return self::refuse(__('This account has not confirmed its email address yet. Open the link in the email from CornerTill, or use "Forgot your password?".'));

        Auth::login($user);
        session()->regenerate();
        // The sign-up data of an earlier Google answer is not used any more.
        session()->forget(RegisterController::OAUTH_SESSION_KEY);

        return redirect()->intended(RouteServiceProvider::HOME)
            ->with('message', __('Welcome :name', ['name' => $user->name]));
    }
}
