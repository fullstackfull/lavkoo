{{-- A section of a page, small, as one version writes it. Pass $says and $changes (the fields that differ from what is published). --}}
@php
    $columns = min(6, (int) ($says['columns'] ?? 0));
    $marked = static fn (string $field): string => in_array($field, $changes, true) ? 'is-changed' : '';
@endphp
<div class="k-version__frame {{ in_array('image', $changes, true) ? 'is-changed' : '' }}">
    <img data-k-says="image" src="{{ $says['image'] ?? '' }}" alt="" loading="lazy" @if (empty($says['image'])) hidden @endif>
    <div class="k-version__words">
        <b dir="auto" data-k-says="title" class="{{ $marked('title') }}">{{ $says['title'] ?? '' }}</b>
        <p dir="auto" data-k-says="subtitle" class="{{ $marked('subtitle') }}">{{ $says['subtitle'] ?? '' }}</p>
        <span dir="auto" data-k-says="button_text" class="{{ $marked('button_text') }}">{{ $says['button_text'] ?? '' }}</span>
    </div>
    <div class="k-version__goods {{ $marked('columns') }}" data-k-says="columns" style="--k-columns:{{ $columns }}" @if (!$columns) hidden @endif>@for ($place = 0; $place < 6; $place++)<i></i>@endfor</div>
</div>
