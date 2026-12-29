<?php

namespace App\Http\Requests;

use App\Enums\LoginStatus;
use App\Enums\RegistrationStatus;
use App\Models\LoginHistory;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    private const MAX_ATTEMPTS = 5;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ];
    }

    /** Logs the user in, or throws. Every attempt is written to login_history. */
    public function authenticate(): void
    {
        $user = User::where('email', $this->input('email'))->first();

        if (RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            $this->record(LoginStatus::Locked, $user);
            $seconds = RateLimiter::availableIn($this->throttleKey());

            throw ValidationException::withMessages(['email' => __('auth.throttle', ['seconds' => $seconds])]);
        }

        if (! Auth::validate($this->only('email', 'password'))) {
            RateLimiter::hit($this->throttleKey());
            $this->record(LoginStatus::Failed, $user);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if (! $user->is_active) {
            $this->record(LoginStatus::Inactive, $user);

            throw ValidationException::withMessages([
                'email' => $user->registration_status === RegistrationStatus::Pending
                    ? 'This account is waiting for approval by an administrator.'
                    : 'This account is inactive. Please contact an administrator.',
            ]);
        }

        RateLimiter::clear($this->throttleKey());
        Auth::login($user);
        $this->session()->regenerate();
        $this->session()->put('login_history_id', $this->record(LoginStatus::Success, $user)->id);
    }

    private function record(LoginStatus $status, ?User $user): LoginHistory
    {
        return LoginHistory::create([
            'user_id' => $user?->id,
            'email' => $this->input('email'),
            'status' => $status,
            'ip_address' => $this->ip(),
            'user_agent' => $this->userAgent(),
            'attempted_at' => now(),
        ]);
    }

    private function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->input('email')).'|'.$this->ip());
    }
}
