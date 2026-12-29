{{-- Plain inputs: old() would fill every form on the page with the values of the one that failed. --}}
<div class="fields">
    <div class="field"><label for="name-{{ $key }}">Name</label><input id="name-{{ $key }}" name="name" value="{{ $category->name }}" maxlength="80" required></div>
    <div class="field"><label for="description-{{ $key }}">Description</label><input id="description-{{ $key }}" name="description" value="{{ $category->description }}" maxlength="255"></div>
    <div class="field"><label for="sort-{{ $key }}">Position in the list</label><input id="sort-{{ $key }}" name="sort_order" type="number" min="0" max="1000" value="{{ $category->sort_order }}" required></div>
</div>
<div class="actions">
    <button class="btn">Save</button>
    <label class="check"><input type="checkbox" name="is_active" value="1" @checked($category->is_active)> Can be chosen for new tickets</label>
</div>
