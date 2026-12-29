<?php

namespace App\Http\Controllers\Core;

use App\Enums\OfficeType;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Core\Concerns\SavesWithAudit;
use App\Models\Office;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OfficeController extends Controller
{
    use SavesWithAudit;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(OfficeType::class)],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]) + ['q' => null, 'type' => null, 'status' => null];

        $offices = Office::with('parent')->withCount(['users', 'departments'])
            ->when($filters['q'], fn ($query, $search) => $query->where(fn ($query) => $query
                ->whereLike('name', "%$search%")->orWhereLike('code', "%$search%")))
            ->when($filters['type'], fn ($query, $type) => $query->where('type', $type))
            ->when($filters['status'], fn ($query, $status) => $query->where('is_active', $status === 'active'))
            ->orderBy('name')->get();

        return view('core.offices.index', [
            'offices' => $offices,
            // The tree needs every office, so a filtered result is shown as a plain list.
            'childrenOf' => array_filter($filters) ? null : $offices->groupBy(fn (Office $office) => $office->parent_id ?? 0),
            'filters' => $filters,
            'types' => $this->typeOptions(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Office);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->saveWithAudit($office = new Office, $this->validated($request, $office), 'office.created');

        return to_route('core.offices.index')->with('status', "Office \"{$office->name}\" added.");
    }

    public function edit(Office $office): View
    {
        return $this->form($office);
    }

    public function update(Request $request, Office $office): RedirectResponse
    {
        $this->saveWithAudit($office, $this->validated($request, $office), 'office.updated');

        return to_route('core.offices.index')->with('status', "Office \"{$office->name}\" saved.");
    }

    public function status(Request $request, Office $office): RedirectResponse
    {
        $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];
        $problem = $active ? $this->activationProblem($office) : $this->deactivationProblem($office);

        if ($problem) {
            return back()->withErrors(['status' => $problem]);
        }

        $this->saveWithAudit($office, ['is_active' => $active], $active ? 'office.activated' : 'office.deactivated');

        return back()->with('status', "Office \"{$office->name}\" ".($active ? 'activated.' : 'deactivated.'));
    }

    private function activationProblem(Office $office): ?string
    {
        return $office->parent && ! $office->parent->is_active ? "Activate \"{$office->parent->name}\" first." : null;
    }

    private function deactivationProblem(Office $office): ?string
    {
        if ($office->type === OfficeType::Head) {
            return 'The head office must stay active.';
        }

        foreach (['children' => 'offices under it', 'departments' => 'departments', 'users' => 'users'] as $relation => $label) {
            if ($office->$relation()->where('is_active', true)->exists()) {
                return "\"{$office->name}\" still has active $label. Move or deactivate them first.";
            }
        }

        return null;
    }

    private function form(Office $office): View
    {
        return view('core.offices.form', [
            'office' => $office,
            'types' => $this->typeOptions(),
            'parents' => $this->possibleParents($office)
                ->mapWithKeys(fn (Office $parent) => [$parent->id => "{$parent->name} ({$parent->type->name})"]),
        ]);
    }

    private function validated(Request $request, Office $office): array
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => Str::upper($request->input('code'))]);
        }

        // Laravel skips other rules for an empty value, so "is a parent needed?" is a separate rule.
        $needsParent = in_array($request->input('type'), [OfficeType::Regional->value, OfficeType::Branch->value], true);

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', 'alpha_dash:ascii', Rule::unique('offices')->ignore($office->id)],
            'type' => ['bail', 'required', Rule::enum(OfficeType::class), function (string $attribute, mixed $value, Closure $fail) use ($office) {
                $type = OfficeType::from($value);

                // With this and the parent rule below, offices can never form a loop.
                if ($office->exists && $office->type !== $type && $office->children()->exists()) {
                    $fail('This office has offices under it, so its type cannot change.');
                } elseif ($type === OfficeType::Head && Office::where('type', OfficeType::Head)->whereKeyNot($office->id)->exists()) {
                    $fail('There is already a head office.');
                }
            }],
            'parent_id' => ['bail', Rule::requiredIf($needsParent), 'nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($request, $office) {
                $needed = match ($request->input('type')) {
                    OfficeType::Regional->value => OfficeType::Head,
                    OfficeType::Branch->value => OfficeType::Regional,
                    default => null,
                };
                $parent = $this->possibleParents($office)->find((int) $value);

                if ($needed === null) {
                    $fail('A head office cannot be under another office.');
                } elseif ($parent?->type !== $needed) {
                    $fail($needed === OfficeType::Head
                        ? 'A regional office must be under the head office.'
                        : 'A branch office must be under an active regional office.');
                }
            }],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() -]+$/'],
        ], [
            'parent_id.required' => 'Choose the office this one is under.',
            'phone.regex' => 'Use only numbers, spaces and + ( ) - in the phone number.',
        ]);
    }

    /** Active head and regional offices, plus the parent the office already has. Never the office itself. */
    private function possibleParents(Office $office): Collection
    {
        return Office::whereIn('type', [OfficeType::Head, OfficeType::Regional])
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $office->parent_id))
            ->when($office->exists, fn ($query) => $query->whereKeyNot($office->id))
            ->orderBy('name')->get();
    }

    private function typeOptions(): Collection
    {
        return collect(OfficeType::cases())->mapWithKeys(fn (OfficeType $type) => [$type->value => $type->name]);
    }
}
