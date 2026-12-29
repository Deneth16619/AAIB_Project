<?php

namespace App\Http\Controllers\Core;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Core\Concerns\ProtectsAccess;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RoleController extends Controller
{
    use ProtectsAccess;

    public function index(Request $request): View
    {
        return view('core.roles.index', [
            'roles' => Role::withCount(['permissions', 'users'])->orderBy('id')->get()
                ->each(fn (Role $role) => $role->setAttribute('lock_reason', $this->lockReason($request->user(), $role))),
        ]);
    }

    public function edit(Request $request, Role $role): View
    {
        $this->authorizeEditing($request, $role);

        return view('core.roles.edit', [
            'role' => $role->load('permissions'),
            'modules' => Permission::orderBy('id')->get()->groupBy('module'),
            'own' => $this->permissionsOf($request->user()),
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $this->authorizeEditing($request, $role);
        $ids = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'exists:permissions,id'],
        ])['permissions'] ?? [];

        DB::transaction(function () use ($request, $role, $ids) {
            $old = $role->permissions()->pluck('name');
            $new = Permission::whereKey($ids)->pluck('name');
            $changed = $old->diff($new)->merge($new->diff($old));

            if ($changed->diff($this->permissionsOf($request->user()))->isNotEmpty()) {
                throw ValidationException::withMessages(['permissions' => 'You can only add or remove permissions that you have.']);
            }

            if ($changed->isNotEmpty()) {
                $role->permissions()->sync($ids);
                AuditLog::record('role.permissions_changed', $role,
                    ['removed' => $old->diff($new)->values()->all()], ['added' => $new->diff($old)->values()->all()]);
            }
        });

        return to_route('core.roles.index')->with('status', "Permissions of {$role->name} saved.");
    }

    private function authorizeEditing(Request $request, Role $role): void
    {
        $reason = $this->lockReason($request->user(), $role);
        abort_if($reason !== null, 403, $reason ?? '');
    }

    private function lockReason(User $user, Role $role): ?string
    {
        return match (true) {
            $role->slug === 'administrator' => 'Always has every permission',
            $user->hasRole($role->slug) => 'You cannot change your own role',
            default => null,
        };
    }
}
