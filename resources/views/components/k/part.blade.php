@props(['title', 'lead' => null, 'scene' => null, 'level' => 2])
{{-- One chapter of a sheet: its name, what it is about, and its lines. `beside` holds what belongs to the whole chapter: a switch, a link. --}}
<section {{ $attributes->merge(['class' => 'k-part']) }} data-k-part="{{ $title }}">
    <header class="k-part__head">
        <h{{ $level }} class="k-part__title">{{ $title }}</h{{ $level }}>
        @if ($lead)<p class="k-part__lead">{{ $lead }}</p>@endif
        @if ($scene || isset($beside))
            <div class="k-part__beside">{{ $beside ?? '' }}@if ($scene)<x-k.scene :name="$scene" :height="72" />@endif</div>
        @endif
    </header>
    {{ $slot }}
</section>
