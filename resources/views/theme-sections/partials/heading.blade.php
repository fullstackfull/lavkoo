{{-- The heading of a section: its words on one side, the ways on across from them. The words come from the section's own settings; `head` answers in their place where a section
     has something to say when the merchant wrote nothing (eyebrow, title), and brings what stands across: `way` (an address) with `said`, `row` (the id of the row its arrows
     move) and `pause`. --}}
@php
    $__head = $head ?? [];
    $__eyebrow = ($s['eyebrow'] ?? '') ?: ($__head['eyebrow'] ?? '');
    $__title = ($s['title'] ?? '') ?: ($__head['title'] ?? '');
    // The small line over a title that says the same words is not said twice, however their vowel signs and capitals are written.
    $__plain = static fn (string $words): string => mb_strtolower(trim((string) preg_replace(['~\p{Mn}+~u', '~\s+~u'], ['', ' '], $words)));
    $__eyebrow = $__title !== '' && $__plain($__eyebrow) === $__plain($__title) ? '' : $__eyebrow;
    $__under = ($s['subtitle'] ?? '') ?: ($__head['subtitle'] ?? '');
    $__row = $__head['row'] ?? ($rowId ?? null);
    $__across = $__row || !empty($__head['way']) || !empty($__head['pause']);
@endphp
@if ($__eyebrow !== '' || $__title !== '' || $__under !== '' || $__across)
    <div class="ml-sec-head ml-reveal">
        @if (!empty($__head['mark']))<span class="lk-plate ml-brand-mark"><img src="{{ $__head['mark'] }}" alt="" width="96" height="64" loading="lazy" decoding="async"></span>@endif
        <div>
            @if ($__eyebrow !== '')<span class="ml-eyebrow">{{ $__eyebrow }}</span>@endif
            @if ($__title !== '')<h2>{{ $__title }}</h2>@endif
            @if ($__under !== '')<p>{{ $__under }}</p>@endif
        </div>
        @if ($__across)
            <div class="ml-sec-head__across">
                @if (!empty($__head['pause']))@include('theme-sections.partials._pause', ['place' => 'is-beside'])@endif
                @if (!empty($__head['way']))<a class="ml-viewall" href="{{ $__head['way'] }}">{{ ($__head['said'] ?? '') ?: translate('view_all') }}</a>@endif
                @if ($__row)
                    <div class="ml-rail-btns">
                        <button type="button" class="ml-rail-btn" data-ml-rail="{{ $__row }}" data-dir="-1" aria-label="{{ translate('previous') }}"><x-lk.icon name="chevron-start" /></button>
                        <button type="button" class="ml-rail-btn" data-ml-rail="{{ $__row }}" data-dir="1" aria-label="{{ translate('next') }}"><x-lk.icon name="chevron-end" /></button>
                    </div>
                @endif
            </div>
        @endif
    </div>
@endif
