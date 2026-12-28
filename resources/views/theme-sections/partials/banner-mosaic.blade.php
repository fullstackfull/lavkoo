{{-- Asymmetric mosaic: each tile chooses its span (small / wide / tall / large), so one large
     campaign image can sit beside two smaller category tiles. --}}
@php
    $cards = array_values(array_filter($cards ?? [], fn ($card) => !empty($card['image']) || !empty($card['title'])));
    $rowHeight = max(120, (int) ($settings['height'] ?? 240));
    $gap = max(0, (int) ($gap ?? 16));

    // Locked mode: the composition scales like ONE PICTURE instead of reflowing. The ratio pins
    // each grid cell to the shape it has at the 1140px design width — rows then track the real
    // container width (container queries), so a phone shows the same four-column arrangement
    // smaller, and a wide monitor shows it larger, never rearranged. 1140 is Bootstrap's xl
    // container, the width the merchant composed against in the builder preview.
    $locked = !empty($settings['layout_lock']);
    $cellRatio = round($rowHeight / max(1, (1140 - 3 * $gap) / 4), 4);
@endphp

@php
    // swipe = ONE horizontally swipeable, snap-scrolling row: small squares side by side that
    // scroll, in the merchant's words. Shapes set each card's width against the shared row height.
    $swipe = ($settings['display'] ?? 'grid') === 'swipe';
    $rotateMs = max(1500, (int) ($settings['rotate_ms'] ?? 4000));
    $isBelow = ($settings['words_place'] ?? 'over') === 'below';
    $tones = app(\App\Services\Theme\Studio\PictureTones::class);
    $shapes = ['small', 'square', 'wide', 'tall', 'large', 'strip'];
@endphp

@if (count($cards))
    @if ($locked && !$swipe)<div class="ml-mosaic-lockwrap">@endif
    <div class="{{ $swipe ? 'ml-mswipe' : 'ml-mosaic ' . ($locked ? 'ml-mosaic--locked' : '') }}{{ $isBelow ? ' lk-words-below' : '' }} lk-items"
         style="{{ $swipe ? '--ml-sh:' . $rowHeight . 'px;' : 'grid-auto-rows:var(--tb-h,' . $rowHeight . 'px);' }}gap:{{ $gap }}px;--ml-mgap:{{ $gap }}px;--ml-mratio:{{ $cellRatio }}">
        @foreach ($cards as $card)
            @php
                $span = in_array($card['span'] ?? 'small', $shapes, true) ? $card['span'] : 'small';
                $frames = array_values(array_filter($card['images'] ?? [$card['image'] ?? null]));
                // How far the ground of the words rises over the photograph; no shade lies over the rest of it.
                $rise = max(0, min(90, (int) ($card['overlay'] ?? 30))) / 100;
                $ground = $tones->styleUnder(ink: ($card['text_color'] ?? null) ?: '#ffffff', address: count($frames) > 1 ? null : ($frames[0] ?? null), edge: 'bottom');
            @endphp
            <a class="ml-tile ml-tile--{{ $span }}{{ !empty($card['first_on_phone']) ? ' lk-first-on-phone' : '' }} ml-reveal {{ count($frames) > 1 ? 'ml-tile--frames' : '' }}"
               data-delay="{{ $loop->index % 6 }}" @if (count($frames) > 1) data-rotate="{{ $rotateMs }}" @endif
               @if (!empty($card['link'])) href="{{ $card['link'] }}" @endif
               @if (!$isBelow) style="{{ $ground }}--lk-over:{{ $rise }}" @endif>
                @if ($isBelow)<span class="lk-tile-picture">@endif
                @include('theme-sections.partials.tile-picture')
                @if ($isBelow)</span>@endif
                <span class="ml-tile__body">
                    <span class="ml-tile__words">
                        @if (!empty($card['eyebrow']))<span class="ml-eyebrow">{{ $card['eyebrow'] }}</span>@endif
                        @if (!empty($card['title']))<h4>{{ $card['title'] }}</h4>@endif
                    </span>
                    @if (!empty($card['button_text']))
                        @if ($isBelow)<span class="lk-tile-more">{{ $card['button_text'] }}</span>@else<span class="ml-btn">{{ $card['button_text'] }}<x-lk.icon name="arrow-end" directional /></span>@endif
                    @endif
                </span>
            </a>
        @endforeach
    </div>
    @if ($locked && !$swipe)</div>@endif
    @if (collect($cards)->contains(fn (array $card): bool => count(array_filter($card['images'] ?? [])) > 1))
        @include('theme-sections.partials._pause', ['place' => 'is-under'])
    @endif
@endif
