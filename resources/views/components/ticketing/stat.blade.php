@props(['label', 'value', 'href' => null, 'alert' => false])
@php($tag = $href ? 'a' : 'div')
<{{ $tag }} @if ($href) href="{{ $href }}" @endif class="stat @if ($alert && $value) is-alert @endif"><span>{{ $label }}</span><strong>{{ $value }}</strong></{{ $tag }}>
