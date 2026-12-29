<?php

namespace App\Services\Ticketing;

use App\Models\User;
use App\Notifications\Ticketing\DeskNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/** Finds the people behind a permission and notifies them. */
class Staff
{
    /** Active people who can be given tickets. Administrators are left out unless they also hold another such role. */
    public function officers(): Collection
    {
        return $this->workers('tickets.work');
    }

    public function technicians(): Collection
    {
        return $this->workers('maintenance.manage');
    }

    /** People who direct tickets of this office, including those who see every office. */
    public function ticketManagers(?int $officeId): Collection
    {
        return $this->directors('tickets.assign', 'tickets.view_all', $officeId);
    }

    public function maintenanceManagers(?int $officeId, string $permission = 'maintenance.assign'): Collection
    {
        return $this->directors($permission, 'maintenance.view_all', $officeId);
    }

    public function withRoles(array $slugs): Collection
    {
        return User::where('is_active', true)->whereHas('roles', fn ($q) => $q->whereIn('slug', $slugs))->get();
    }

    /**
     * @param  iterable<User|int|null>  $people  duplicates, empty entries and inactive people are dropped
     * @param  User|null  $actor  the person who caused this; not notified
     */
    public function notify(iterable $people, string $kind, string $title, ?string $body, string $path, ?User $actor = null): void
    {
        $ids = collect($people)->map(fn ($p) => $p instanceof User ? $p->id : $p)->filter()->unique()->reject($actor?->id);
        if ($ids->isEmpty()) {
            return;
        }

        Notification::send(
            User::whereKey($ids->all())->where('is_active', true)->get(),
            new DeskNotification($kind, $title, Str::limit((string) $body, 200), $path),
        );
    }

    private function workers(string $permission): Collection
    {
        return User::where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('slug', '!=', 'administrator')
                ->whereHas('permissions', fn ($p) => $p->where('name', $permission)))
            ->with('department.office')
            ->orderBy('name')
            ->get();
    }

    private function directors(string $permission, string $everywhere, ?int $officeId): Collection
    {
        return User::where('is_active', true)
            ->whereHas('roles.permissions', fn ($q) => $q->where('name', $permission))
            ->with('roles.permissions')
            ->get()
            ->filter(fn (User $u) => $u->hasPermission($everywhere) || ($officeId && $u->office_id === $officeId))
            ->values();
    }
}
