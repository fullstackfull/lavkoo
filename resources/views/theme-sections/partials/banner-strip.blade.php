@use('App\Services\Theme\Studio\PictureSizes')
@use('App\Services\Theme\Studio\PictureTones')
{{-- One photograph from edge to edge and one thing to say. At the start or the end the words stand on the ground the photograph itself ends in on that side; in the middle they
     stand in an arch, and the photograph stays clear to its left and right. Where they would lie on what the photograph shows, it steps aside. --}}
@php
    $card = $card ?? [];
    $height = max(140, (int) ($settings['height'] ?? 320));
    $overlay = max(0, min(90, (int) ($settings['overlay'] ?? 45))) / 100;
    $place = $settings['place'] ?? 'center';
    $ink = ($settings['text_color'] ?? null) ?: '#ffffff';
    $image = $card['image'] ?? null;
    $tones = app(PictureTones::class);
    $ground = $place === 'center' ? $tones->styleUnder(ink: $ink, address: $image, edge: 'top') : $tones->styleUnder(ink: $ink, address: $image, edge: PictureTones::edgeUnder(place: $place, section: $settings));
    $stepsAside = $place !== 'center' && $tones->wouldLieUnder(place: $place, address: $image, section: $settings);
@endphp

@if (!empty($image) || !empty($card['title']))
    @if (empty($image))<x-lk.area name="drawn" />@endif
    <div class="ml-strip is-placed-{{ $place }} {{ $stepsAside ? 'is-aside' : '' }} ml-reveal {{ ($settings['parallax'] ?? true) ? 'is-parallax' : '' }}" style="min-height:var(--tb-h,{{ $height }}px);{{ $ground }}--lk-over:{{ $overlay }}@if ($size = PictureSizes::of(($card['image_mobile'] ?? null) ?: $image));--lk-shape-sm:{{ max(1, round($size['width'] / $size['height'], 3)) }}@endif">
        <div class="ml-strip__bg">@include('theme-sections.partials.picture', ['card' => $card, 'section' => $settings, 'placeholder' => $placeholder])</div>
        @if (!empty($card['title']) || !empty($card['subtitle']) || !empty($card['eyebrow']) || !empty($card['link']))
            <div class="ml-strip__body">
                @if (!empty($card['eyebrow']))<span class="ml-eyebrow">{{ $card['eyebrow'] }}</span>@endif
                @if (!empty($card['title']))<h2>{{ $card['title'] }}</h2>@endif
                @if (!empty($card['subtitle']))<p>{{ $card['subtitle'] }}</p>@endif
                @if (!empty($card['link']))
                    <a href="{{ $card['link'] }}" class="ml-btn">{{ ($card['button_text'] ?? null) ?: translate('shop_now') }}</a>
                @endif
            </div>
        @endif

        @include('theme-sections.partials._card-link', [
            'link' => $card['link'] ?? null,
            'label' => $card['title'] ?? null,
            'bannerId' => $card['banner_id'] ?? null,
        ])
    </div>
@endif
