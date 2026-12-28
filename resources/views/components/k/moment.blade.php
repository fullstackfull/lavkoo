@props([
    'name',
    'when' => null,
    'state' => null,    // now | bad | ahead
    'icon' => null,
])
<li {{ $attributes->merge(['class' => $state ? 'is-' . $state : '']) }} @if ($state === 'now') aria-current="step" @endif>
    <span class="k-story__mark" aria-hidden="true">@if ($icon)<x-k.icon :name="$icon" :size="14" />@endif</span>
    <div class="k-story__said">
        <span class="k-story__name">{{ $name }}</span>
        @if ($when)<span class="k-story__when">{{ $when }}</span>@endif
        @if (trim($slot) !== '')<div class="k-story__more">{{ $slot }}</div>@endif
    </div>
</li>
