@props(['title', 'text' => null, 'to' => null])
{{-- What this page is. `to` is the way back for <x-lk.trail>; the slot stands at the end of the line. --}}
@if ($to !== null)<x-lk.trail :to="$to" />@endif
<header {{ $attributes->class(['lk-page-head']) }}>
    <div><h1 class="lk-page-head__title">{{ $title }}</h1>@if ($text)<p class="lk-page-head__text">{{ $text }}</p>@endif</div>
    @if (trim($slot) !== '')<div class="lk-page-head__end">{{ $slot }}</div>@endif
</header>
