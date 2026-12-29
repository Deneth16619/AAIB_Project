<?php

namespace App\Http\Controllers\Ticketing;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Ticketing\TicketCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(): View
    {
        return view('ticketing.categories.index', ['categories' => TicketCategory::ordered()->withCount('tickets')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, new TicketCategory);
    }

    /** Categories are switched off instead of deleted, because old tickets refer to them. */
    public function update(Request $request, TicketCategory $category): RedirectResponse
    {
        return $this->save($request, $category);
    }

    private function save(Request $request, TicketCategory $category): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('ticket_categories')->ignore($category)],
            'description' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['required', 'integer', 'between:0,1000'],
        ]);
        $old = $category->exists ? $category->only(['name', 'description', 'sort_order', 'is_active']) : null;
        $category->fill($data + ['is_active' => $request->boolean('is_active')])->save();
        AuditLog::record($old ? 'ticket_category.updated' : 'ticket_category.created', $category, $old, $category->only(['name', 'description', 'sort_order', 'is_active']));

        return redirect()->route('ticketing.categories.index')->with('status', "Category {$category->name} has been saved.");
    }
}
