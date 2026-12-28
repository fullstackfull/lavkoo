@props([
    'title',
    'said' => null,     // what stands beside the name while it is closed: a count, a state
    'lead' => null,     // one sentence at its head
    'open' => false,
    'tone' => null,     // bad | warn : something in it wants to be read
])
{{-- The details of a room, folded under its instrument. --}}
<details {{ $attributes->merge(['class' => 'k-mr-fold']) }} @if ($open) open @endif @if ($tone) data-tone="{{ $tone }}" @endif>
    <summary>
        <span class="k-mr-fold__title">{{ $title }}</span>
        @if ($said !== null)<span class="k-mr-fold__said">{{ $said }}</span>@endif
        <x-k.icon name="chevron-down" :size="18" />
    </summary>
    <div class="k-mr-fold__inside">
        @if ($lead)<p class="k-mr-lead">{{ $lead }}</p>@endif
        {{ $slot }}
    </div>
</details>
