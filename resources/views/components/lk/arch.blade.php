@props(['src', 'alt' => '', 'href' => null, 'width' => 400, 'height' => 500, 'early' => false])
{{-- A photograph in the niche: round above, small corners below. --}}
@php($tag = $href === null ? 'span' : 'a')
<{{ $tag }} @if ($href !== null) href="{{ $href }}" @endif {{ $attributes->class(['lk-arch']) }}><img src="{{ $src }}" alt="{{ $alt }}" width="{{ $width }}" height="{{ $height }}" @if (!$early) loading="lazy" @endif decoding="async">{{ $slot }}</{{ $tag }}>
