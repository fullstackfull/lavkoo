@use('App\Services\Theme\Studio\PictureTones')
{{-- The promotional banners: tiles in a grid, a row that is pushed along (`rail`, `swipe`), or tiles that stand a step apart (`overlap`). The words of a tile stand on the
     ground its own photograph ends in. --}}
@php
    $cards = array_values(array_filter($cards ?? [], fn ($card) => !empty($card['image']) || !empty($card['title'])));
    // Fewer banners than places share the row; none stands beside an empty one.
    $columns = min(max(1, (int) ($columns ?? 2)), max(1, count($cards)));
    $gap = max(0, (int) ($gap ?? 24));
    $ratio = $settings['ratio'] ?? 'wide';
    $aspect = match ($ratio) {
        'square' => '1 / 1',
        'portrait' => '3 / 4',
        'auto' => 'auto',
        default => '16 / 9',
    };
    $showText = (bool) ($settings['overlay'] ?? true);
    $style = $style ?? ($settings['style'] ?? 'tiles');
    // 'rail' runs on when the tiles are more than fit; 'swipe' is one row of a chosen height, each tile as wide as its own shape.
    $swipe = $style === 'swipe';
    $rotateMs = max(1500, (int) ($settings['rotate_ms'] ?? 4000));
    $isAlone = $style === 'tiles' && count($cards) === 1;
    // One banner left over for the last row stands in the middle of it.
    $isOver = $style === 'tiles' && $columns > 1 && count($cards) > $columns && count($cards) % $columns === 1;
    // The photographs of the shop leave their right side free, in both languages, unless the merchant has them turned round with the language.
    $wordsStandLeft = \App\Services\Theme\Experience\ExperienceStyles::turned(section: $settings) !== '' && session('direction') !== 'rtl';
    $tones = app(PictureTones::class);
@endphp

@if (count($cards))
    <div class="{{ $swipe ? 'ml-mswipe' : ($style === 'rail' ? 'ml-rail' : 'ml-mosaic') }} ml-banners--{{ $style }} lk-items {{ $isAlone ? 'is-alone' . ($wordsStandLeft ? ' is-left' : '') : '' }} {{ ($settings['columns_tablet'] ?? '') !== '' && (int) $settings['columns_tablet'] < count($cards) ? 'is-counted-on-a-tablet' : '' }} {{ $isOver ? 'is-over' : '' }} @if (empty($settings['columns_mobile'])) {{ $columns > 2 ? 'is-many' : ($ratio === 'wide' ? 'is-wide' : '') }} @endif"
         @if ($swipe)
             style="--ml-sh:{{ max(120, (int) ($settings['height'] ?? 240)) }}px;gap:{{ $gap }}px"
         @elseif ($style !== 'rail')
             style="grid-template-columns:repeat({{ count($cards) <= $columns ? $columns : "var(--tb-cols,{$columns})" }},minmax(0,1fr));gap:{{ $gap }}px{{ $isOver ? ';--lk-one:calc((100% - ' . ($columns - 1) * $gap . "px) / {$columns})" : '' }}"
         @else
             style="--tb-gap:{{ $gap }}px"
         @endif>
        @foreach ($cards as $card)
            @php
                $frames = array_values(array_filter($card['images'] ?? [$card['image'] ?? null]));
                $shape = in_array($card['span'] ?? null, ['small', 'square', 'wide', 'tall', 'large', 'strip'], true) ? $card['span'] : null;
                $picture = ($card['image'] ?? null) ?: ($frames[0] ?? null);
                $tone = count($frames) > 1 ? '' : ($isAlone
                    ? $tones->style(address: $picture, edge: 'right', as: '-wide') . $tones->style(address: ($card['image_mobile'] ?? null) ?: $picture, edge: 'bottom')
                    : $tones->style(address: $picture, edge: 'bottom'));
                $isSaid = $showText && (!empty($card['title']) || !empty($card['subtitle']));
            @endphp
            <a class="ml-tile ml-reveal {{ count($frames) > 1 ? 'ml-tile--frames' : '' }} {{ $swipe && $shape ? 'ml-tile--' . $shape : '' }}"
               data-delay="{{ $loop->index % 6 }}" @if (count($frames) > 1) data-rotate="{{ $rotateMs }}" @endif
               @if (!empty($card['link'])) href="{{ $card['link'] }}" @endif
               style="{{ $tone }}{{ $aspect !== 'auto' && !$swipe ? "--lk-shape:{$aspect}" : '' }}">
                @include('theme-sections.partials.tile-picture')
                @if (!empty($card['badge']))<span class="ml-tile__badge">{{ $card['badge'] }}</span>@endif
                @if ($isSaid)
                    <span class="ml-tile__body">
                        <span class="ml-tile__words">
                            @if (!empty($card['title']))<h4>{{ $card['title'] }}</h4>@endif
                            @if (!empty($card['subtitle']))<p>{{ $card['subtitle'] }}</p>@endif
                        </span>
                        @if (!empty($card['button_text']))<span class="ml-btn">{{ $card['button_text'] }}</span>@endif
                    </span>
                @endif
            </a>
        @endforeach
    </div>
    @if (collect($cards)->contains(fn (array $card): bool => count(array_filter($card['images'] ?? [])) > 1))
        @include('theme-sections.partials._pause', ['place' => 'is-under'])
    @endif
@endif
