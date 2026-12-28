@props([
    'name',
    'logo' => null,     // the address of its mark
    'lit' => false,     // it is linked and works
    'note' => null,
    'level' => 3,
])
{{-- A provider, a brand, a channel: its mark on a plate of ivory. Slots: `sign` over the plate, `beside` its name (a switch), the default one for what can be done. --}}
<article {{ $attributes->merge(['class' => 'k-plate' . ($lit ? ' is-lit' : '')]) }}>
    <div class="k-plate__face">
        @isset($sign)<span class="k-plate__sign">{{ $sign }}</span>@endisset
        @if ($logo)<img src="{{ $logo }}" alt="" loading="lazy">@else{{ $face ?? '' }}@endif
    </div>
    <div class="k-plate__body">
        <h{{ $level }} class="k-plate__name"><span dir="auto">{{ $name }}</span>{{ $beside ?? '' }}</h{{ $level }}>
        @if ($note)<p class="k-plate__note">{{ $note }}</p>@endif
        @if (trim($slot) !== '')<div class="k-plate__do">{{ $slot }}</div>@endif
    </div>
</article>
