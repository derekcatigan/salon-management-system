<?php

namespace App\Http\Controllers\Website;

use App\Enum\RoleEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Website\ForgotPasswordRequest;
use App\Http\Requests\Website\ResetPasswordWebRequest;
use App\Http\Requests\Website\VerifyOtpRequest;
use App\Models\PasswordResetOtp;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetController extends Controller
{
    private const OTP_LENGTH = 6;

    private const OTP_TTL_MINUTES = 10;

    private const SEND_COOLDOWN_SECONDS = 60;

    private const SEND_MAX_PER_HOUR = 5;

    /* ================================================================== */
    /* Step 1 — Forgot password form (email input) */
    /* ================================================================== */
    public function showForgot(): Response
    {
        return Inertia::render('Website/ForgotPasswordWeb');
    }

    public function sendOtp(ForgotPasswordRequest $request): RedirectResponse
    {
        $email = $request->input('email');

        /* Throttle: cooldown + max per hour per email */
        $cooldownKey = 'pw-otp-send|'.$email;
        $hourKey = 'pw-otp-send-hour|'.$email;

        if (RateLimiter::tooManyAttempts($hourKey, self::SEND_MAX_PER_HOUR)) {
            $seconds = RateLimiter::availableIn($hourKey);

            throw ValidationException::withMessages([
                'email' => 'Too many code requests. Please try again in '.ceil($seconds / 60).' minute(s).',
            ]);
        }

        if (RateLimiter::tooManyAttempts($cooldownKey, 1)) {
            $seconds = RateLimiter::availableIn($cooldownKey);

            throw ValidationException::withMessages([
                'email' => "Please wait {$seconds} seconds before requesting another code.",
            ]);
        }

        $user = User::where('email', $email)->first();

        /* Never reveal whether the account exists (anti-enumeration). */
        if (! $user || $user->role !== RoleEnum::Customer) {
            RateLimiter::hit($cooldownKey, self::SEND_COOLDOWN_SECONDS);
            RateLimiter::hit($hourKey, 3600);

            return redirect()
                ->route('password.otp.verify.form', ['email' => $email])
                ->with('info', 'If this email is registered, a code has been generated.');
        }

        /* Invalidate any previous unconsumed OTPs for this user */
        PasswordResetOtp::query()
            ->where('user_id', $user->id)
            ->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        $otp = $this->generateOtp();
        $record = PasswordResetOtp::create([
            'user_id' => $user->id,
            'email' => $email,
            'otp_hash' => $this->hashOtp($otp),
            'attempts' => 0,
            'max_attempts' => 5,
            'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES),
            'ip_address' => $request->ip(),
        ]);

        RateLimiter::hit($cooldownKey, self::SEND_COOLDOWN_SECONDS);
        RateLimiter::hit($hourKey, 3600);

        /*
         * DEMO ONLY — persist the OTP on the session so the user can still
         * see it after a refresh (flash is one-shot). In production, remove
         * this persistence AND the flash, and send the OTP via email/SMS.
         */
        $otpExpiresAt = now()->addMinutes(self::OTP_TTL_MINUTES)->timestamp;

        $request->session()->put('demo_otp_persist', [
            'email' => $email,
            'otp' => $otp,
            'expires_at' => $otpExpiresAt,
            'otp_id' => $record->id,
        ]);

        return redirect()
            ->route('password.otp.verify.form', ['email' => $email])
            ->with('success', 'We generated a 6-digit code for your account.')
            ->with('demo_otp', $otp)
            ->with('demo_otp_expires_in', self::OTP_TTL_MINUTES * 60)
            ->with('otp_id', $record->id);
    }

    /* ================================================================== */
    /* Step 2 — OTP verification */
    /* ================================================================== */
    public function showVerify(Request $request): Response
    {
        $email = (string) $request->query('email', '');
        $persisted = $request->session()->get('demo_otp_persist');

        /* Restore the demo OTP if it matches the email and hasn't expired. */
        $demoOtp = null;
        $demoExpiresIn = null;
        $otpId = null;

        if (
            is_array($persisted)
            && ($persisted['email'] ?? null) === $email
            && ($persisted['expires_at'] ?? 0) > now()->timestamp
        ) {
            $demoOtp = $persisted['otp'];
            $demoExpiresIn = (int) ($persisted['expires_at'] - now()->timestamp);
            $otpId = $persisted['otp_id'];
        }

        return Inertia::render('Website/VerifyOtpWeb', [
            'email' => $email,
            /* Passed as page props (not flash) so they survive refreshes */
            'demo_otp' => $demoOtp,
            'demo_otp_expires_in' => $demoExpiresIn,
            'otp_id' => $otpId,
        ]);
    }

    public function verify(VerifyOtpRequest $request): RedirectResponse
    {
        $email = $request->input('email');
        $otp = $request->input('otp');

        $ipKey = 'pw-otp-verify-ip|'.$request->ip();
        if (RateLimiter::tooManyAttempts($ipKey, 10)) {
            $seconds = RateLimiter::availableIn($ipKey);

            throw ValidationException::withMessages([
                'otp' => "Too many attempts. Please try again in {$seconds} seconds.",
            ]);
        }

        $record = PasswordResetOtp::query()
            ->where('email', $email)
            ->whereNull('consumed_at')
            ->orderByDesc('created_at')
            ->first();

        if (! $record) {
            RateLimiter::hit($ipKey, 600);

            throw ValidationException::withMessages([
                'otp' => 'No active code found. Please request a new one.',
            ]);
        }

        if ($record->isExpired()) {
            throw ValidationException::withMessages([
                'otp' => 'This code has expired. Please request a new one.',
            ]);
        }

        if ($record->isExhausted()) {
            throw ValidationException::withMessages([
                'otp' => 'Too many incorrect attempts. Please request a new code.',
            ]);
        }

        if (! hash_equals($record->otp_hash, $this->hashOtp($otp))) {
            $record->increment('attempts');
            RateLimiter::hit($ipKey, 600);

            $remaining = max(0, $record->max_attempts - $record->attempts);

            throw ValidationException::withMessages([
                'otp' => $remaining > 0
                    ? "Incorrect code. {$remaining} attempt(s) left."
                    : 'Too many incorrect attempts. Please request a new code.',
            ]);
        }

        /* Mark this OTP consumed — one-time use only */
        $record->update(['consumed_at' => now()]);

        /* Clear the demo persistence — no longer needed */
        $request->session()->forget('demo_otp_persist');

        /* Issue a short-lived signed URL for the reset step */
        $resetUrl = URL::temporarySignedRoute(
            'password.reset.form',
            now()->addMinutes(15),
            ['email' => $email, 'otp' => $record->id],
        );

        return redirect($resetUrl)->with('success', 'Code verified. Set your new password.');
    }

    /* ================================================================== */
    /* Step 3 — Reset password */
    /* ================================================================== */
    public function showReset(Request $request): Response
    {
        /* Signature is validated by the `signed` middleware on the route */
        return Inertia::render('Website/ResetPasswordWeb', [
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(ResetPasswordWebRequest $request): RedirectResponse
    {
        $email = $request->input('email');

        $user = User::where('email', $email)->first();

        if (! $user || $user->role !== RoleEnum::Customer) {
            throw ValidationException::withMessages([
                'email' => 'This account cannot reset its password here.',
            ]);
        }

        DB::transaction(function () use ($user, $request) {
            $user->update([
                'password' => Hash::make($request->input('password')),
            ]);

            /* Invalidate any lingering OTPs for this user */
            PasswordResetOtp::query()
                ->where('user_id', $user->id)
                ->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);
        });

        /* Clear demo persistence if still present */
        $request->session()->forget('demo_otp_persist');

        /* Auto-login the customer */
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()
            ->route('web.home')
            ->with('success', 'Your password has been reset. You are now signed in.');
    }

    /* ================================================================== */
    /* Helpers */
    /* ================================================================== */
    private function generateOtp(): string
    {
        return str_pad((string) random_int(0, 10 ** self::OTP_LENGTH - 1), self::OTP_LENGTH, '0', STR_PAD_LEFT);
    }

    private function hashOtp(string $otp): string
    {
        return hash_hmac('sha256', $otp, (string) config('app.key'));
    }
}
