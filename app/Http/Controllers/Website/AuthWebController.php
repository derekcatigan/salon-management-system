<?php

namespace App\Http\Controllers\Website;

use App\Enum\RoleEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\LoginWebRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AuthWebController extends Controller
{
    public function index()
    {
        return Inertia::render('Website/LoginWeb');
    }

    public function store(LoginWebRequest $request): RedirectResponse
    {
        $config = config('auth_web.login');
        $maxAttempts = (int) $config['attempts'];
        $decaySeconds = (int) $config['decay_minutes'] * 60;
        $throttleKey = $this->throttleKey($request->input('email'), $request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ])->status(429);
        }

        $credentials = $request->only('email', 'password');
        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($throttleKey, $decaySeconds);

            $attemptsLeft = RateLimiter::remaining($throttleKey, $maxAttempts);
            $retryAfter = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'email' => $attemptsLeft > 0
                    ? "Invalid credentials. You have {$attemptsLeft} attempt(s) left."
                    : "Too many login attempts. Please try again in {$retryAfter} seconds.",
            ]);
        }

        if ($user->role !== RoleEnum::Customer) {
            RateLimiter::hit($throttleKey, $decaySeconds);

            throw ValidationException::withMessages([
                'email' => 'This portal is for customers only. Please use the staff login.',
            ]);
        }

        if (\in_array($user->status, ['inactive', 'suspended'], true)) {
            throw ValidationException::withMessages([
                'email' => $user->status === 'suspended'
                    ? 'Your account has been suspended. Please contact support.'
                    : 'Your account is inactive. Please contact support.',
            ]);
        }

        RateLimiter::clear($throttleKey);

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->route('web.home');
    }

    protected function throttleKey(string $email, ?string $ip): string
    {
        return Str::transliterate(Str::lower($email).'|'.$ip);
    }
}
