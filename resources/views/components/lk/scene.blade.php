@props(['name', 'height' => null, 'label' => null, 'driven' => null, 'early' => false])
{{-- One of the shop's own pictures (App\Services\Theme\Scenes). A strip of frames plays when it is seen, as often as the scene says, and stands still for whoever asked for less movement. `driven` (0 to 1) shows how
     far something is; lk.follow() takes it further. --}}
@php
    $scene = \App\Services\Theme\Scenes::of(name: $name);
    $tall = (int) ($height ?? $scene['height']);
    $wide = (int) round($scene['width'] * $tall / $scene['height']);
    $source = dynamicAsset(path: 'public/assets/lavkoo/scenes/' . $scene['file']);
    $at = $driven === null ? null : (int) round(max(0, min(1, $driven)) * ($scene['frames'] - 1));
@endphp
@if ($scene['frames'] > 1)
    <span {{ $attributes->class(['lk-scene']) }} data-lk-frames="{{ $scene['frames'] }}" @if ($at === null) data-lk-seconds="{{ $scene['seconds'] }}" data-lk-rounds="{{ $scene['rounds'] }}" @endif
          style="width:{{ $wide }}px;height:{{ $tall }}px;background-image:url('{{ $source }}');background-size:{{ $wide * $scene['frames'] }}px {{ $tall }}px;background-position-x:{{ -$wide * ($at ?? $scene['frames'] - 1) }}px"
          @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" @endif></span>
@else
    <img {{ $attributes->class(['lk-scene']) }} src="{{ $source }}" width="{{ $wide }}" height="{{ $tall }}" alt="{{ $label }}" @if (!$early) loading="lazy" @endif decoding="async">
@endif
