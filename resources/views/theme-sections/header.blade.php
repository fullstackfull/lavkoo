{{-- Storefront renderer for the Theme Builder's HEADER sections.
     Renders above the storefront header when the published (or previewed) version has visible
     header sections; outputs nothing otherwise, leaving the built-in header untouched.
     Same contract as theme-sections.home: a broken section must never take the page down. --}}
@php
    $__headerSections = app(\App\Services\Theme\StorefrontThemeRenderer::class)->sectionsFor('header');
@endphp

@if (!empty($__headerSections))
    @foreach ($__headerSections as $__section)
        @php $s = $__section['settings'] ?? []; @endphp
        @continue(($s['visible'] ?? true) === false)

        @if (($__section['type'] ?? null) === 'announcement_bar' && trim((string) ($s['text'] ?? '')) !== '')
            @php $__ownWidths = theme_section_breakpoint_css(settings: $s, selector: '.tb-announcement[data-tb-section="' . (int) ($__section['id'] ?? 0) . '"]'); @endphp
            @if ($__ownWidths)<style>{!! $__ownWidths !!}</style>@endif
            <div class="lk-strip tb-announcement"
                 data-tb-section="{{ $__section['id'] ?? '' }}"
                 data-tb-dismiss-key="tb-announcement-{{ $__section['id'] ?? 0 }}"
                @if ($s['background']) style="--lk-strip:{{ $s['background'] }};--lk-strip-ink:{{ app(\App\Services\Theme\Experience\ExperienceContrast::class)->inkOn($s['background']) }}" @endif>
                @if (!empty($s['link']))
                    <a href="{{ $s['link'] }}">{{ $s['text'] }}</a>
                @else
                    <span>{{ $s['text'] }}</span>
                @endif
                @if ($s['dismissible'] ?? true)
                    <button type="button" class="lk-strip__shut tb-announcement__close" aria-label="{{ translate('close') }}"><x-lk.icon name="close" size="18" /></button>
                @endif
            </div>
        @elseif (($__section['type'] ?? null) === 'ticker')
            @php $__ownWidths = theme_section_breakpoint_css(settings: $s, selector: '.lk-ticker-row[data-tb-section="' . (int) ($__section['id'] ?? 0) . '"]'); @endphp
            @if ($__ownWidths)<style>{!! $__ownWidths !!}</style>@endif
            <div class="lk-ticker-row" data-tb-section="{{ $__section['id'] ?? '' }}">@include('theme-sections.partials.ticker', ['messages' => $__section['blocks'] ?? []])</div>
        @elseif (($__section['type'] ?? null) === 'product_signs')
            @once
                @include('theme-sections.partials.product-signs-sheet')
            @endonce
        {{-- 'main_menu' is drawn by the menu itself, in layouts/front-end/partials/_header. --}}
        @endif
    @endforeach

    <script>
        "use strict";
        (function () {
            document.querySelectorAll('.tb-announcement').forEach(function (bar) {
                var key = bar.dataset.tbDismissKey;
                try { if (key && localStorage.getItem(key) === '1') { bar.remove(); return; } } catch (e) {}
                var close = bar.querySelector('.tb-announcement__close');
                if (close) close.addEventListener('click', function () {
                    try { if (key) localStorage.setItem(key, '1'); } catch (e) {}
                    bar.remove();
                });
            });
        })();
    </script>
@endif
