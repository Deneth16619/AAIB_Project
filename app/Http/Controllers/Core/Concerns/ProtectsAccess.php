<?php

namespace App\Http\Controllers\Core\Concerns;

use App\Models\Role;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Rules that stop people from giving themselves more access or locking everyone out. */
trait ProtectsAccess
{
    /** You may manage a user only if you have every permission that user has. */
    protected function mayManage(User $actor, User $target): bool
    {
        return $this->permissionsOf($target)->diff($this->permissionsOf($actor))->isEmpty();
    }

    /** Roles that give nothing beyond the actor's own permissions. */
    protected function assignableRoles(User $actor): Collection
    {
        $own = $this->permissionsOf($actor);

        return Role::with('permissions')->orderBy('id')->get()
            ->filter(fn (Role $role) => $role->permissions->pluck('name')->diff($own)->isEmpty())->values();
    }

    protected function permissionsOf(User $user): Collection
    {
        return $user->loadMissing('roles.permissions')->roles
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))->unique()->values();
    }

    /** Runs the change, and undoes it if no active administrator would be left. */
    protected function keepAnAdministrator(Closure $change): void
    {
        DB::transaction(function () use ($change) {
            // Locking the role makes two such changes wait for each other.
            $role = Role::where('slug', 'administrator')->lockForUpdate()->sole();
            $change();

            if (! $role->users()->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['status' => 'There must be at least one active administrator.']);
            }
        });
    }

    /** Signs the user out everywhere, except in the given session. */
    protected function endSessions(User $user, ?string $exceptSessionId = null): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table'))->where('user_id', $user->id)
                ->when($exceptSessionId, fn ($query, $id) => $query->where('id', '!=', $id))->delete();
        }
    }
}
