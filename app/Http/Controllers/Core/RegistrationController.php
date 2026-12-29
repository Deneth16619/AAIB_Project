<?php

namespace App\Http\Controllers\Core;

use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Core\Concerns\PlacesUsers;
use App\Http\Controllers\Core\Concerns\ProtectsAccess;
use App\Models\AuditLog;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Decides on accounts that people created with the public registration form. */
class RegistrationController extends Controller
{
    use PlacesUsers, ProtectsAccess;

    public function edit(Request $request, User $user): View
    {
        abort_unless($this->isUndecided($user), 404);

        return view('core.users.approve', [
            'user' => $user,
            'offices' => $this->officeOptions($user),
            'departments' => $this->departmentOptions($user),
            'roles' => $this->assignableRoles($request->user()),
        ]);
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate($this->placeRules($request, $user) + [
            'employee_no' => ['nullable', 'string', 'max:30', Rule::unique('users')->ignore($user->id)],
            'roles' => ['required', 'array'],
            'roles.*' => ['integer', Rule::in($this->assignableRoles($request->user())->modelKeys())],
        ], [
            'roles.required' => 'Choose at least one role.',
            'roles.*.in' => 'You can only give roles that have no more permissions than you.',
        ], ['office_id' => 'office', 'department_id' => 'department', 'employee_no' => 'employee number']);

        $this->decide($user, function (User $user) use ($data) {
            $user->fill([
                'office_id' => $data['office_id'],
                'department_id' => $data['department_id'] ?? null,
                'employee_no' => $data['employee_no'] ?? null,
                'is_active' => true,
            ])->forceFill(['registration_status' => RegistrationStatus::Approved])->save();
            $user->roles()->sync($data['roles']);
            AuditLog::record('registration.approved', $user, null, [
                'office_id' => $user->office_id, 'department_id' => $user->department_id,
                'roles' => $user->roles()->pluck('slug')->all(),
            ]);
        });

        return to_route('core.users.index')->with('status', "{$user->name} can log in now.");
    }

    public function reject(User $user): RedirectResponse
    {
        $this->decide($user, function (User $user) {
            $user->forceFill(['registration_status' => RegistrationStatus::Rejected])->save();
            AuditLog::record('registration.rejected', $user);
        });

        return to_route('core.users.index')->with('status', "Registration of {$user->name} is rejected. The account stays inactive.");
    }

    private function decide(User $user, Closure $change): void
    {
        DB::transaction(function () use ($user, $change) {
            $current = User::whereKey($user->id)->lockForUpdate()->sole();

            if (! $this->isUndecided($current)) {
                throw ValidationException::withMessages(['status' => 'This registration is already approved.']);
            }

            $change($current);
        });
    }

    /** A rejected registration can still be approved later. */
    private function isUndecided(User $user): bool
    {
        return in_array($user->registration_status, [RegistrationStatus::Pending, RegistrationStatus::Rejected], true);
    }
}
