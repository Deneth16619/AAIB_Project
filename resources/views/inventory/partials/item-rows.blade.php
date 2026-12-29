{{-- items (id => text). Rows left empty are ignored. --}}
@php $rows = array_pad(array_values((array) old('items', [])), 3, []); @endphp

<fieldset class="mt-4">
    <legend class="font-medium">Items</legend>
    <div data-rows>
        @foreach ($rows as $index => $row)
            @include('inventory.partials.item-row', ['index' => $index, 'row' => $row])
        @endforeach
    </div>
    <template data-row-template>@include('inventory.partials.item-row', ['index' => '__INDEX__', 'row' => []])</template>
    <button class="btn mt-3" type="button" data-add-row>Add another item</button>
</fieldset>
<script>
    document.querySelector('[data-add-row]').addEventListener('click', () => {
        const rows = document.querySelector('[data-rows]');
        const html = document.querySelector('[data-row-template]').innerHTML.replaceAll('__INDEX__', rows.children.length);
        rows.insertAdjacentHTML('beforeend', html);
        rows.lastElementChild.querySelector('select').focus();
    });
</script>
