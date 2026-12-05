<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),

            'auth' => fn () => [
                'user' => $request->user(),
                'role' => $request->user()?->role?->label(),
            ],

            'flash' => fn () => [
                'error' => session('error'),
                'success' => session('success'),
                'demo_otp' => fn () => $request->session()->get('demo_otp'),
                'demo_otp_expires_in' => fn () => $request->session()->get('demo_otp_expires_in'),
                'otp_id' => fn () => $request->session()->get('otp_id'),
            ],

            'throttle' => fn () => [
                'seconds' => session('throttle_seconds'),
                'attempts' => session('throttle_attempts'),
                'max' => session('throttle_max'),
            ],
        ];
    }
}
