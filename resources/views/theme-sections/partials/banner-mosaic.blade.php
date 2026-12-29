@use('App\Services\Theme\Studio\PictureTones')
@use('App\Services\Theme\Studio\TileRooms')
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
    $tones = app(PictureTones::class);
    $shapes = ['small', 'square', 'wide', 'tall', 'large', 'strip'];
    $spans = array_map(static fn (array $card): string => in_array($card['span'] ?? 'small', $shapes, true) ? $card['span'] ?? 'small' : 'small', $cards);
    // A tile takes the empty place its neighbours would leave beside it; a locked arrangement stays as it was put together.
    $isFilled = !$swipe && !$locked;
    $widths = $isFilled ? TileRooms::widths(spans: $spans, columns: TileRooms::WIDE) : [];
    $onPhone = collect($cards)->map(static fn (array $card, int $at): string => empty($card['first_on_phone']) ? $spans[$at] : 'strip')->sortBy(static fn (string $span, int $at): bool => empty($cards[$at]['first_on_phone']))->all();
    $widthsOnPhone = $isFilled ? TileRooms::widths(spans: $onPhone, columns: TileRooms::PHONE) : [];
@endphp

@if (count($cards))
    @if ($locked && !$swipe)<div class="ml-mosaic-lockwrap">@endif
    <div class="{{ $swipe ? 'ml-mswipe' : 'ml-mosaic ' . ($locked ? 'ml-mosaic--locked' : '') }}{{ $isBelow ? ' lk-words-below' : '' }} lk-items"
         style="{{ $swipe ? '--ml-sh:' . $rowHeight . 'px;' : 'grid-auto-rows:var(--tb-h,' . $rowHeight . 'px);' }}gap:{{ $gap }}px;--ml-mgap:{{ $gap }}px;--ml-mratio:{{ $cellRatio }}">
        @foreach ($cards as $card)
            @php
                $span = $spans[$loop->index];
                $isWide = in_array($span, ['wide', 'strip'], true) || ($span === 'large' && $swipe) || ($span !== 'tall' && $span !== 'large' && ($widths[$loop->index] ?? 1) > 1);
                $frames = array_values(array_filter($card['images'] ?? [$card['image'] ?? null]));
                // How far the ground of the words rises over the photograph; no shade lies over the rest of it.
                $rise = max(0, min(90, (int) ($card['overlay'] ?? 30))) / 100;
                $ink = ($card['text_color'] ?? null) ?: '#ffffff';
                $picture = count($frames) > 1 ? null : ($frames[0] ?? null);
                $ground = $tones->styleUnder(ink: $ink, address: $picture, edge: 'bottom');
                // A wide tile says its words on the side its photograph leaves free. Where the things stand in the middle the photograph takes one side for itself. Words too long for one side stay at the foot.
                $isWide = $isWide && (($widths[$loop->index] ?? 1) > 2 || mb_strlen(($card['title'] ?? '') . ($card['subtitle'] ?? '')) <= 40);
                $rooms = ($widths[$loop->index] ?? 1) > 1 || ($widthsOnPhone[$loop->index] ?? 1) > 1 ? "--lk-of-4:{$widths[$loop->index]};--lk-of-2:{$widthsOnPhone[$loop->index]};" : '';
                $free = $isWide && !$locked ? $tones->freeSideOf(address: $picture, section: $settings) : null;
                $isBeside = $isWide && !$locked && !$free && $tones->things(address: $picture) !== null;
                $ground .= $free || $isBeside ? $tones->styleUnder(ink: $ink, address: $picture, edge: $free['edge'] ?? PictureTones::edgeUnder(place: 'start', section: $settings), as: '-wide') : '';
                $ground .= $free ? "--lk-free:{$free['share']}%;" : '';
            @endphp
            <a class="ml-tile ml-tile--{{ $span }}{{ $isBelow ? '' : ($free ? ' is-free-' . $free['side'] : ($isBeside ? ' is-beside' : '')) }}{{ !empty($card['first_on_phone']) ? ' lk-first-on-phone' : '' }} ml-reveal {{ count($frames) > 1 ? 'ml-tile--frames' : '' }}"
               data-delay="{{ $loop->index % 6 }}" @if (count($frames) > 1) data-rotate="{{ $rotateMs }}" @endif
               @if (!empty($card['link'])) href="{{ $card['link'] }}" @endif
               @if (!$isBelow) style="{{ $rooms }}{{ $ground }}--lk-over:{{ $rise }}" @elseif ($rooms) style="{{ $rooms }}" @endif>
                @if ($isBelow)<span class="lk-tile-picture">@endif
                @include('theme-sections.partials.tile-picture')
                @if ($isBelow)</span>@endif
                <span class="ml-tile__body">
                    <span class="ml-tile__words">
                        @if (!empty($card['eyebrow']))<span class="ml-eyebrow">{{ $card['eyebrow'] }}</span>@endif
                        @if (!empty($card['title']))<h4>{{ $card['title'] }}</h4>@endif
                    </span>
                    @if (!empty($card['button_text']))
                        @if ($isBelow)<span class="lk-tile-more">{{ $card['button_text'] }}</span>@else<span class="ml-btn">{{ $card['button_text'] }}</span>@endif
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
