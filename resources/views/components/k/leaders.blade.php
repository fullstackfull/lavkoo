@props([
    'title',
    'note' => null,      // which part of the store the list speaks of
    'all' => null,       // address of the whole list
    'empty' => null,     // what to say when there is nobody to list
])
<section {{ $attributes->merge(['class' => 'k-leaders']) }}>
    <header class="k-leaders__head">
        <h3 class="k-leaders__title">{{ $title }}@if ($note) <small>{{ $note }}</small>@endif</h3>
        @if ($all && !$empty)<a href="{{ $all }}">{{ translate('View_All') }}</a>@endif
    </header>
    @if ($empty)
        <p class="k-leaders__none">{{ $empty }}</p>
    @else
        <ol class="k-leaders__list" tabindex="0" aria-label="{{ $title }}">{{ $slot }}</ol>
    @endif
</section>
