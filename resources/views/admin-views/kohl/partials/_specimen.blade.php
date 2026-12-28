@php($line = html_entity_decode($use ?? ''))
{{-- One part of the design system: what it is called, what it is for, the thing itself, and the line that brings it onto a page. --}}
<article class="k-specimen {{ $wide ?? false ? 'is-wide' : '' }}">
    <header class="k-specimen__head">
        <h3 dir="ltr">{{ $name }}</h3>
        <p>{{ $says }}</p>
    </header>
    <div class="k-specimen__stage {{ $on ?? '' }}">{{ $slot }}</div>
    @if ($line !== '')
        <footer class="k-specimen__use">
            <code dir="ltr">{{ $line }}</code>
            <button type="button" class="k-round k-round--small" data-k-copies="{{ $line }}" aria-label="{{ translate('copy') }}" data-k-tip="{{ translate('copy') }}"><x-k.icon name="copy" :size="16" /></button>
        </footer>
    @endif
</article>
