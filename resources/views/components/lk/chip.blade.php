@props(['href' => null, 'on' => false, 'count' => null])
{{-- A short word one presses: a link with `href`, a label around a raw field when it has the slot `input`, a button otherwise. --}}
@php($tag = $href !== null ? 'a' : (isset($input) ? 'label' : 'button'))
<{{ $tag }} @if ($tag === 'a') href="{{ $href }}" @if ($on) aria-current="true" @endif @elseif ($tag === 'button') type="button" aria-pressed="{{ $on ? 'true' : 'false' }}" @endif {{ $attributes->class(['lk-chip']) }}>{{ $input ?? '' }}{{ $slot }}@if ($count !== null)<span class="lk-chip__count">{{ $count }}</span>@endif</{{ $tag }}>
