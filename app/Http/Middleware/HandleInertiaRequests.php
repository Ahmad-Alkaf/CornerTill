<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Tighten\Ziggy\Ziggy;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): string|null
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                // `has_password` is hidden in other places (for example the receipt page).
                'user' => $request->user()?->makeVisible('has_password'),
                'business' => $request->user()?->business,
            ],
            'flash' => [
                'message' => fn() => $request->session()->get('message'),
                'success' => fn() => $request->session()->get('success'),
                'error' => fn() => $request->session()->get('error'),
                'warning' => fn() => $request->session()->get('warning'),
            ],
            // Launch switches (config/features.php) for the React pages.
            'features' => [
                'paymentsEnabled' => (bool) config('features.payments_enabled'),
                'social' => [
                    'google' => (bool) config('features.social.google'),
                    'github' => (bool) config('features.social.github'),
                    'x' => (bool) config('features.social.x'),
                ],
            ],
            'ziggy' => fn() => [
                ...(new Ziggy)->toArray(),
                'location' => $request->url(),
            ],
        ];
    }
}
