@props([
    'title' => null,
    'note' => null,      // of which time or part it speaks
    'href' => null,      // the page that says more
    'hrefLabel' => null,
    'level' => 2,
])
<section {{ $attributes->merge(['class' => 'k-pane']) }} @if ($title) aria-label="{{ $title }}" @endif>
    @if ($title)
        <header class="k-pane__head">
            <h{{ $level }} class="k-title">{{ $title }}</h{{ $level }}>
            @if ($note !== null)<span class="k-note">{{ $note }}</span>@endif
            {{ $beside ?? '' }}
            @if ($href)<a class="k-round k-pane__more" href="{{ $href }}" aria-label="{{ $hrefLabel ?? translate('View_All') }}"><x-k.icon name="arrow-out" :size="17" :directional="true" /></a>@endif
        </header>
    @endif
    {{ $slot }}
</section>
