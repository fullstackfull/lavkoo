@props(['title' => null, 'tag' => 'section', 'lamp' => false, 'open' => false])
{{-- A sheet of light with one subject. `lamp` is the lit card (one to a page), `open` has no frame. --}}
<{{ $tag }} {{ $attributes->class(['lk-pane', 'is-lamp' => $lamp, 'is-open' => $open]) }}>
    @if ($title || isset($end))<div class="lk-pane__head">@if ($title)<h2 class="lk-pane__title">{{ $title }}</h2>@endif{{ $end ?? '' }}</div>@endif
    {{ $slot }}
</{{ $tag }}>
