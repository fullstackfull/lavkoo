@use('App\Services\Theme\Experience\ExperienceStyles')
@use('App\Services\Theme\Studio\PictureSizes')
@php
    $__fit = ExperienceStyles::picture(card: $card, section: $section ?? []);
    $__src = ($card['image'] ?? null) ?: ($card['image_mobile'] ?? null) ?: ($placeholder ?? null);
    $__alt = ($card['image_alt'] ?? null) ?: ($card['title'] ?? '');
    $__class = $class ?? '';
    $__loading = $loading ?? 'lazy';
    $__sizes = $__loading === 'lazy' ? 'auto, 100vw' : '100vw';
    $__size = PictureSizes::of($__src);
    $__phone = PictureSizes::of($card['image_mobile'] ?? null);
    $__dark = PictureSizes::of($card['image_dark'] ?? null);
@endphp
@if ($__src)
    @if ($opensThePage ?? false)
        @push('first_pictures')
            @if (!empty($card['image_mobile']))
                <link rel="preload" as="image" fetchpriority="high" media="(max-width:767.98px)" href="{{ $card['image_mobile'] }}" @if (!empty($__phone['srcset'])) imagesrcset="{{ $__phone['srcset'] }}" imagesizes="{{ $__sizes }}" @endif>
            @endif
            <link rel="preload" as="image" fetchpriority="high" @if (!empty($card['image_mobile'])) media="(min-width:768px)" @endif href="{{ $__src }}" @if (!empty($__size['srcset'])) imagesrcset="{{ $__size['srcset'] }}" imagesizes="{{ $__sizes }}" @endif>
        @endpush
    @endif
    <picture class="lk-picture @if (!empty($card['image_dark'])) lk-in-light @endif">
        @if (!empty($card['image_mobile']))<source media="(max-width:767.98px)" srcset="{{ ($__phone['srcset'] ?? '') ?: $card['image_mobile'] }}" @if(!empty($__phone['srcset'])) sizes="{{ $__sizes }}" @endif>@endif
        <img src="{{ $__src }}" alt="{{ $__alt }}" @if ($__size) width="{{ $__size['width'] }}" height="{{ $__size['height'] }}" @endif @if (!empty($__size['srcset'])) srcset="{{ $__size['srcset'] }}" sizes="{{ $__sizes }}" @endif loading="{{ $__loading }}" @if ($opensThePage ?? false) fetchpriority="high" @endif decoding="async" class="{{ $__class }}" @if ($__fit) style="{{ $__fit }}" @endif>
    </picture>
    @if (!empty($card['image_dark']))
        <picture class="lk-picture lk-in-dark"><img src="{{ $card['image_dark'] }}" alt="{{ $__alt }}" @if (!empty($__dark['srcset'])) srcset="{{ $__dark['srcset'] }}" sizes="auto, 100vw" @endif loading="lazy" decoding="async" class="{{ $__class }}" @if ($__fit) style="{{ $__fit }}" @endif></picture>
    @endif
@endif
