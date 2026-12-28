@props(['value', 'count' => null])
{{-- How it was found, from 0 to 5; `count` is how many said so, written. --}}
<span {{ $attributes->class(['lk-stars']) }}><span class="lk-stars__line" role="img" aria-label="{{ $value }} / 5" style="--lk-share:{{ round(max(0, min(5, (float) $value)) * 20, 1) }}%"></span>@if ($count !== null)<span>{{ $value }}</span><small>({{ $count }})</small>@endif</span>
