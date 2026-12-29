<?php

namespace App\Http\Controllers\Core;

use App\Enums\RegistrationStatus;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Core\Concerns\PlacesUsers;
use App\Http\Controllers\Core\Concerns\ProtectsAccess;
use App\Http\Controllers\Core\Concerns\SavesWithAudit;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Office;
use App\Models\Role;
use App\Models\User;
use App\Support\PasswordRule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    use PlacesUsers, ProtectsAccess, SavesWithAudit;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'office' => ['nullable', 'integer'],
            'department' => ['nullable', 'integer'],
            'role' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'inactive', 'pending'])],
        ]) + ['q' => null, 'office' => null, 'department' => null, 'role' => null, 'status' => null];

        $users = User::with(['office', 'department', 'roles.permissions'])
            ->when($filters['q'], fn ($query, $search) => $query->where(fn ($query) => $query
                ->whereLike('name', "%$search%")->orWhereLike('email', "%$search%")->orWhereLike('employee_no', "%$search%")))
            ->when($filters['office'], fn ($query, $id) => $query->where('office_id', $id))
            ->when($filters['department'], fn ($query, $id) => $query->where('department_id', $id))
            ->when($filters['role'], fn ($query, $id) => $query->whereHas('roles', fn ($role) => $role->whereKey($id)))
            ->when($filters['status'], fn ($query, $status) => $status === 'pending'
                ? $query->where('registration_status', RegistrationStatus::Pending)
                : $query->where('is_active', $status === 'active')->where(fn ($query) => $query
                    ->whereNull('registration_status')->orWhere('registration_status', '!=', RegistrationStatus::Pending)))
            ->orderBy('name')->orderBy('id')->paginate(20)->withQueryString();

        return view('core.users.index', [
            'users' => $users,
            'filters' => $filters,
            'offices' => Office::orderBy('name')->pluck('name', 'id'),
            'departments' => Department::with('office')->get()
                ->mapWithKeys(fn ($department) => [$department->id => "{$department->office->name} / {$department->name}"])->sort(),
            'roles' => Role::orderBy('id')->pluck('name', 'id'),
            'pendingCount' => User::where('registration_status', RegistrationStatus::Pending)->count(),
            'mayManage' => fn (User $user) => $this->mayManage($request->user(), $user),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new User);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, new User) + $request->validate(['password' => PasswordRule::rules()]);
        $roleIds = $request->user()->can('roles.manage') ? $this->validatedRoles($request) : [];

        $user = DB::transaction(function () use ($data, $roleIds) {
            $this->saveWithAudit($user = new User, $data, 'user.created');
            $this->saveRoles($user, $roleIds);

            return $user;
        });

        return to_route('core.users.index')->with('status', "{$user->name} added.");
    }

    public function edit(Request $request, User $user): View
    {
        $this->authorizeManaging($request, $user);

        return $this->form($request, $user);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorizeManaging($request, $user);
        $this->saveWithAudit($user, $this->validated($request, $user), 'user.updated');

        return to_route('core.users.index')->with('status', "{$user->name} saved.");
    }

    public function status(Request $request, User $user): RedirectResponse
    {
        $this->authorizeManaging($request, $user);
        $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];

        if (! $active && $user->is($request->user())) {
            return back()->withErrors(['status' => 'You cannot deactivate your own account.']);
        }

        if ($active && in_array($user->registration_status, [RegistrationStatus::Pending, RegistrationStatus::Rejected], true)) {
            return back()->withErrors(['status' => "Approve {$user->name}'s registration instead."]);
        }

        $this->keepAnAdministrator(fn () => $this->saveWithAudit(
            $user, ['is_active' => $active], $active ? 'user.activated' : 'user.deactivated'
        ));

        if (! $active) {
            $this->endSessions($user);
        }

        return back()->with('status', "{$user->name} ".($active ? 'activated.' : 'deactivated.'));
    }

    public function editPassword(Request $request, User $user): View
    {
        $this->authorizeManaging($request, $user);

        return view('core.users.password', ['user' => $user]);
    }

    public function updatePassword(Request $request, User $user): RedirectResponse
    {
        $this->authorizeManaging($request, $user);
        abort_if($user->is($request->user()), 403, 'Change your own password on your profile page.');
        $data = $request->validate(['password' => PasswordRule::rules()]);

        DB::transaction(function () use ($user, $data) {
            $user->update($data);
            AuditLog::record('user.password_reset', $user);
        });
        $this->endSessions($user);

        return to_route('core.users.index')->with('status', "Password of {$user->name} is reset. Give them the new password in person.");
    }

    public function editRoles(Request $request, User $user): View
    {
        $this->authorizeRoles($request, $user);

        return view('core.users.roles', ['user' => $user, 'roles' => $this->assignableRoles($request->user())]);
    }

    public function updateRoles(Request $request, User $user): RedirectResponse
    {
        $this->authorizeRoles($request, $user);
        $roleIds = $this->validatedRoles($request);
        $this->keepAnAdministrator(fn () => $this->saveRoles($user, $roleIds));

        return to_route('core.users.index')->with('status', "Roles of {$user->name} saved.");
    }

    private function authorizeManaging(Request $request, User $user): void
    {
        abort_unless($this->mayManage($request->user(), $user), 403, 'This user has permissions that you do not have.');
    }

    private function authorizeRoles(Request $request, User $user): void
    {
        abort_if($user->is($request->user()), 403, 'You cannot change your own roles.');
        abort_if($user->registration_status === RegistrationStatus::Pending, 403, 'Approve the registration first.');
        $this->authorizeManaging($request, $user);
    }

    private function saveRoles(User $user, array $roleIds): void
    {
        $old = $user->roles()->pluck('slug')->all();
        $user->roles()->sync($roleIds);
        $new = $user->roles()->pluck('slug')->all();

        if ($old !== $new) {
            AuditLog::record('user.roles_changed', $user, ['roles' => $old], ['roles' => $new]);
        }
    }

    private function validatedRoles(Request $request): array
    {
        return $request->validate([
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', Rule::in($this->assignableRoles($request->user())->modelKeys())],
        ], ['roles.*.in' => 'You can only give roles that have no more permissions than you.'])['roles'] ?? [];
    }

    private function form(Request $request, User $user): View
    {
        return view('core.users.form', [
            'user' => $user,
            'offices' => $this->officeOptions($user),
            'departments' => $this->departmentOptions($user),
            'roles' => ! $user->exists && $request->user()->can('roles.manage') ? $this->assignableRoles($request->user()) : null,
        ]);
    }

    private function validated(Request $request, User $user): array
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower($request->input('email'))]);
        }

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'employee_no' => ['nullable', 'string', 'max:30', Rule::unique('users')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() -]+$/'],
        ] + $this->placeRules($request, $user), [
            'phone.regex' => 'Use only numbers, spaces and + ( ) - in the phone number.',
        ], ['office_id' => 'office', 'department_id' => 'department', 'employee_no' => 'employee number']);
    }
}
