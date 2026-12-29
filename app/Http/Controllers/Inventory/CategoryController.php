<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Inventory\Concerns\SavesWithAudit;
use App\Models\Inventory\ItemCategory;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CategoryController extends Controller
{
    use SavesWithAudit;

    public function index(Request $request): View
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $search = $filters['q'] ?? null;

        $categories = ItemCategory::with('parent')->withCount('items')
            ->when($search, fn ($query) => $query->where(fn ($query) => $query
                ->whereLike('name', "%$search%")
                ->orWhereHas('parent', fn ($parent) => $parent->whereLike('name', "%$search%"))))
            ->get()
            ->sortBy(fn (ItemCategory $category) => mb_strtolower($category->fullName()));

        return view('inventory.categories.index', compact('categories', 'search'));
    }

    public function create(): View
    {
        return $this->form(new ItemCategory);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->saveWithAudit($category = new ItemCategory, $this->validated($request, $category), 'item_category.created');

        return to_route('inventory.categories.index')->with('status', "Category \"{$category->name}\" added.");
    }

    public function edit(ItemCategory $category): View
    {
        return $this->form($category);
    }

    public function update(Request $request, ItemCategory $category): RedirectResponse
    {
        $this->saveWithAudit($category, $this->validated($request, $category), 'item_category.updated');

        return to_route('inventory.categories.index')->with('status', "Category \"{$category->name}\" saved.");
    }

    public function status(Request $request, ItemCategory $category): RedirectResponse
    {
        $active = $request->validate(['is_active' => ['required', 'boolean']])['is_active'];

        if (! $active && ($category->children()->where('is_active', true)->exists()
            || $category->items()->where('is_active', true)->exists() || $category->assets()->exists())) {
            return back()->withErrors(['status' => "\"{$category->name}\" still has active subcategories, items or assets. Move or deactivate them first."]);
        }

        if ($active && $category->parent && ! $category->parent->is_active) {
            return back()->withErrors(['status' => "Activate the main category \"{$category->parent->name}\" first."]);
        }

        $this->saveWithAudit($category, ['is_active' => $active], $active ? 'item_category.activated' : 'item_category.deactivated');

        return back()->with('status', "Category \"{$category->name}\" ".($active ? 'activated.' : 'deactivated.'));
    }

    private function form(ItemCategory $category): View
    {
        return view('inventory.categories.form', [
            'category' => $category,
            'parents' => $this->allowedParents($category)->pluck('name', 'id'),
        ]);
    }

    private function validated(Request $request, ItemCategory $category): array
    {
        return $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('item_categories')->where('parent_id', $request->integer('parent_id') ?: null)->ignore($category->id),
            ],
            'parent_id' => ['bail', 'nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($category) {
                if (! $this->allowedParents($category)->contains('id', (int) $value)) {
                    $fail('Choose an active main category.');
                } elseif ($category->exists && $category->children()->exists()) {
                    $fail('This category has subcategories, so it must stay a main category.');
                }
            }],
            'description' => ['nullable', 'string', 'max:255'],
        ], ['name.unique' => 'This name is already used at the same level.']);
    }

    /** Only two levels are allowed, so a parent must be a main category. */
    private function allowedParents(ItemCategory $category): Collection
    {
        return ItemCategory::whereNull('parent_id')
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $category->parent_id))
            ->when($category->exists, fn ($query) => $query->whereKeyNot($category->id))
            ->orderBy('name')->get();
    }
}
