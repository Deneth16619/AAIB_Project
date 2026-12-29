<?php

namespace App\Http\Controllers\Auth;

use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\PasswordRule;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        $this->ensureOpen();

        return view('auth.register');
    }

    /** Creates an inactive account without a role. It cannot log in until it is approved. */
    public function store(Request $request): RedirectResponse
    {
        $this->ensureOpen();

        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() -]+$/'],
            'password' => PasswordRule::rules(),
        ], ['phone.regex' => 'Use only numbers, spaces and + ( ) - in the phone number.']);

        DB::transaction(function () use ($data) {
            $user = new User(['is_active' => false] + $data);
            $user->forceFill(['registration_status' => RegistrationStatus::Pending])->save();
            AuditLog::record('registration.created', $user, null, ['name' => $user->name, 'email' => $user->email]);
        });

        return to_route('login')->with('status', 'Your account is waiting for approval. You can log in after an administrator approves it.');
    }

    private function ensureOpen(): void
    {
        abort_unless((bool) Settings::get('registration_open'), 404);
    }
}
