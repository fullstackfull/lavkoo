@props(['name', 'height' => null, 'label' => null, 'drivenBy' => null])   {{-- drivenBy: a share from 0 to 1, for a scene that shows how far something is instead of playing --}}
{{-- One of the shop's own pictures. A picture that moves is a strip of frames, played by motion.js when it is seen and standing still for whoever asked for less motion. --}}
@php
    use App\Services\Theme\Scenes;

    $scene = Scenes::of(name: $name);
    $tall = (int) ($height ?? $scene['height']);
    $wide = (int) round($scene['width'] * $tall / $scene['height']);
    $source = dynamicAsset(path: 'public/assets/lavkoo/scenes/' . $scene['file']);
@endphp
@if ($scene['frames'] > 1)
    <span {{ $attributes->merge(['class' => 'k-scene']) }} data-k-frames="{{ $scene['frames'] }}" data-k-seconds="{{ $scene['seconds'] }}" data-k-rounds="{{ $scene['rounds'] }}"
          @if ($drivenBy !== null) data-k-frame="{{ (int) round(max(0, min(1, $drivenBy)) * ($scene['frames'] - 1)) }}" @endif
          style="width:{{ $wide }}px;height:{{ $tall }}px;background-image:url('{{ $source }}');background-size:{{ $wide * $scene['frames'] }}px {{ $tall }}px"
          @if ($label) role="img" aria-label="{{ $label }}" @else aria-hidden="true" @endif></span>
@else
    <img {{ $attributes->merge(['class' => 'k-scene']) }} src="{{ $source }}" width="{{ $wide }}" height="{{ $tall }}" alt="{{ $label }}" loading="lazy" decoding="async">
@endif
