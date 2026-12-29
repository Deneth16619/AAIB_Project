{{-- One office and, inside it, the offices under it. --}}
<li>
    @include('core.offices.row', ['office' => $office, 'showParent' => false])
    @if ($childrenOf->has($office->id))
        <ul class="ml-3 border-l-2 border-[#d8e0dd] pl-4 sm:ml-5 sm:pl-6">
            @foreach ($childrenOf[$office->id] as $child)
                @include('core.offices.node', ['office' => $child])
            @endforeach
        </ul>
    @endif
</li>
