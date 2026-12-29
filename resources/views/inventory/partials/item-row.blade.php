<div class="mt-2 grid-cols-[minmax(0,1fr)_7rem] gap-3 sm:grid">
    <select name="items[{{ $index }}][inventory_item_id]" aria-label="Item" class="w-full rounded border border-[#8a9d97] bg-white px-3 py-2">
        <option value="">Choose an item</option>
        @foreach ($items as $id => $text)
            <option value="{{ $id }}" @selected((string) ($row['inventory_item_id'] ?? '') === (string) $id)>{{ $text }}</option>
        @endforeach
    </select>
    <input name="items[{{ $index }}][quantity]" type="number" min="1" max="1000000" step="1" aria-label="Quantity" placeholder="Quantity" value="{{ $row['quantity'] ?? '' }}">
</div>
