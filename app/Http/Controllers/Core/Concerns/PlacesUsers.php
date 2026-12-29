<?php

namespace App\Http\Controllers\Core\Concerns;

use App\Models\Department;
use App\Models\Office;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** The office and department part of the user forms. */
trait PlacesUsers
{
    protected function placeRules(Request $request, User $user): array
    {
        return [
            'office_id' => ['required', 'integer', Rule::in($this->officeOptions($user)->keys())],
            'department_id' => ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($request, $user) {
                $allowed = $this->allowedDepartments($user)->find((int) $value);

                if (! $allowed || $allowed->office_id !== $request->integer('office_id')) {
                    $fail('Choose an active department of the chosen office.');
                }
            }],
        ];
    }

    /** Active offices, plus the one the user already has. */
    protected function officeOptions(User $user): Collection
    {
        return Office::where('is_active', true)->orWhere('id', $user->office_id)->orderBy('name')->pluck('name', 'id');
    }

    protected function departmentOptions(User $user): Collection
    {
        return $this->allowedDepartments($user)
            ->mapWithKeys(fn (Department $department) => [$department->id => "{$department->office->name} / {$department->name}"])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE);
    }

    private function allowedDepartments(User $user): Collection
    {
        return Department::with('office')->where('is_active', true)->orWhere('id', $user->department_id)->get();
    }
}
