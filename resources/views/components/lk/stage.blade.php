@props(['title' => null, 'text' => null, 'first' => false, 'level' => 1])
{{-- Night in both lights, for the one thing a page shows. `first`: it begins the page and lies under the header, which then wears the night too. Slots: scene, do, default. --}}
@if ($first)@push('begins_at_night') 1 @endpush @endif
<section {{ $attributes->class(['lk-stage', 'is-first' => $first]) }} data-lk-scheme="dark">
    <span class="lk-stage__cone" aria-hidden="true"></span>
    <div class="lk-stage__said">
        @if ($title)<h{{ $level }} class="lk-stage__title">{{ $title }}</h{{ $level }}>@endif
        @if ($text)<p class="lk-stage__text">{{ $text }}</p>@endif
        {{ $slot }}
        @isset($do)<div class="lk-stage__do">{{ $do }}</div>@endisset
    </div>
    @isset($scene)<div class="lk-stage__scene">{{ $scene }}</div>@endisset
</section>
