<?php

namespace App\Http\Controllers\Core;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Core\Concerns\SavesWithAudit;
use App\Models\Department;
use App\Models\Office;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DepartmentController extends Controller
{
    use SavesWithAudit;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'office' => ['nullable', 'integer'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]) + ['q' => null, 'office' => null, 'status' => null];

        return view('core.departments.index', [
            'departments' => Department::with('office')->withCount('users')
                ->when($filters['q'], fn ($query, $search) => $query->where(fn ($query) => $query
                    ->whereLike('name', "%$search%")->orWhereLike('code', "%$search%")))
                ->when($filters['office'], fn ($query, $office) => $query->where('office_id', $office))
                ->when($filters['status'], fn ($query, $status) => $query->where('is_active', $status === 'active'))
                ->orderBy('name')->orderBy('id')->paginate(20)->withQueryString(),
            'filters' => $filters,
            'offices' => Office::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Department);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->saveWithAudit($department = new Department, $this->validated($request, $department), 'department.created');

        return to_route('core.departments.index')->with('status', "Department \"{$department->name}\" added.");
    }

    public function edit(Department $department): View
    {
        return $this->form($department);
    }

    public function update(Request $request, Department $department): RedirectResponse
    {
        $this->saveWithAudit($department, $this->validated($request, $department), 'department.updated');

        return to_route('core.departments.index')->with('status', "Department \"{$department->name}\" saved.");
    }

    public function status(Request $request, Department $department): RedirectResponse
    {
        $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];

        if (! $active && $department->users()->where('is_active', true)->exists()) {
            return back()->withErrors(['status' => "\"{$department->name}\" still has active users. Move or deactivate them first."]);
        }

        if ($active && ! $department->office->is_active) {
            return back()->withErrors(['status' => "Activate \"{$department->office->name}\" first."]);
        }

        $this->saveWithAudit($department, ['is_active' => $active], $active ? 'department.activated' : 'department.deactivated');

        return back()->with('status', "Department \"{$department->name}\" ".($active ? 'activated.' : 'deactivated.'));
    }

    private function form(Department $department): View
    {
        return view('core.departments.form', ['department' => $department, 'offices' => $this->allowedOffices($department)]);
    }

    private function validated(Request $request, Department $department): array
    {
        if (is_string($request->input('code'))) {
            $request->merge(['code' => Str::upper($request->input('code'))]);
        }

        return $request->validate([
            'office_id' => [
                'bail', 'required', 'integer', Rule::in($this->allowedOffices($department)->keys()),
                function (string $attribute, mixed $value, Closure $fail) use ($department) {
                    if ($department->exists && (int) $value !== $department->office_id && $department->users()->exists()) {
                        $fail('This department has users, so it cannot move to another office.');
                    }
                },
            ],
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'required', 'string', 'max:20', 'alpha_dash:ascii',
                Rule::unique('departments')->where('office_id', $request->integer('office_id'))->ignore($department->id),
            ],
        ], ['code.unique' => 'This office already has a department with this code.'], ['office_id' => 'office']);
    }

    /** Active offices, plus the one the department already has. */
    private function allowedOffices(Department $department): Collection
    {
        return Office::where('is_active', true)->orWhere('id', $department->office_id)->orderBy('name')->pluck('name', 'id');
    }
}
