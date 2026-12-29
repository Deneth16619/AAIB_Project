<?php

namespace App\Http\Controllers\Core;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Core\Concerns\ProtectsAccess;
use App\Http\Controllers\Core\Concerns\SavesWithAudit;
use App\Models\AuditLog;
use App\Support\PasswordRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Always works on the logged in user, so nobody can open another person's profile. */
class ProfileController extends Controller
{
    use ProtectsAccess, SavesWithAudit;

    public function edit(Request $request): View
    {
        return view('core.profile.edit', ['user' => $request->user()->loadMissing(['roles', 'office', 'department'])]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() -]+$/'],
        ], ['phone.regex' => 'Use only numbers, spaces and + ( ) - in the phone number.']);
        $this->saveWithAudit($request->user(), $data, 'profile.updated');

        return to_route('core.profile.edit')->with('status', 'Your details are saved.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
            'password' => [...PasswordRule::rules(), 'different:current_password'],
        ]);
        $user = $request->user();

        DB::transaction(function () use ($user, $data) {
            $user->update(['password' => $data['password']]);
            AuditLog::record('user.password_changed', $user);
        });

        $request->session()->regenerate();
        $this->endSessions($user, $request->session()->getId());

        return to_route('core.profile.edit')->with('status', 'Your password is changed. Other devices are signed out.');
    }
}
