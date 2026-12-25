@use('App\Services\Theme\Experience\ExperienceStyles')
@php
    $__fit = ExperienceStyles::picture(card: $card, section: $section ?? []);
    $__src = ($card['image'] ?? null) ?: ($card['image_mobile'] ?? null) ?: ($placeholder ?? null);
    $__alt = ($card['image_alt'] ?? null) ?: ($card['title'] ?? '');
    $__class = $class ?? '';
@endphp
@if ($__src)
    <picture class="lk-picture @if (!empty($card['image_dark'])) lk-in-light @endif">
        @if (!empty($card['image_mobile']))<source media="(max-width:767.98px)" srcset="{{ $card['image_mobile'] }}">@endif
        <img src="{{ $__src }}" alt="{{ $__alt }}" loading="{{ $loading ?? 'lazy' }}" decoding="async" class="{{ $__class }}" @if ($__fit) style="{{ $__fit }}" @endif>
    </picture>
    @if (!empty($card['image_dark']))
        <picture class="lk-picture lk-in-dark"><img src="{{ $card['image_dark'] }}" alt="{{ $__alt }}" loading="lazy" decoding="async" class="{{ $__class }}" @if ($__fit) style="{{ $__fit }}" @endif></picture>
    @endif
@endif
