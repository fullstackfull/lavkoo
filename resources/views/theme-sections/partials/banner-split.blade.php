@use('App\Services\Theme\Studio\PictureTones')
{{-- A photograph on one side and what is said on the other; the seam between them is the arch of the house, lying down. The words stand on the merchant's own colour, or on the
     one the photograph ends in. --}}
@php
    $cards = array_values(array_filter($cards ?? [], fn ($card) => !empty($card['image']) || !empty($card['title'])));
    $height = max(160, (int) ($settings['height'] ?? 460));
    $gap = max(0, (int) ($gap ?? 0));
    $tones = app(PictureTones::class);
@endphp

@if (count($cards))
    <div class="ml-splits" style="gap:{{ $gap }}px">
        @foreach ($cards as $card)
            @php
                $isAtTheEnd = ($card['media_side'] ?? 'start') === 'end';
                $ground = !empty($card['background'])
                    ? "--lk-foot:{$card['background']};--lk-said:" . app(\App\Services\Theme\Experience\ExperienceContrast::class)->inkOn(ground: $card['background']) . ';'
                    : $tones->style(address: $card['image'] ?? null, edge: PictureTones::edgeUnder(place: $isAtTheEnd ? 'start' : 'end', section: $settings));
            @endphp
            <div class="ml-split ml-reveal {{ $isAtTheEnd ? 'is-reversed' : '' }}" data-delay="{{ $loop->index % 6 }}" style="{{ $ground }}min-height:var(--tb-h,{{ $height }}px)">
                <div class="ml-split__media">
                    @include('theme-sections.partials.picture', ['card' => $card, 'section' => $settings])
                </div>
                <div class="ml-split__body">
                    @if (!empty($card['eyebrow']))<span class="ml-eyebrow">{{ $card['eyebrow'] }}</span>@endif
                    @if (!empty($card['title']))<h2>{{ $card['title'] }}</h2>@endif
                    @if (!empty($card['subtitle']))<p>{{ $card['subtitle'] }}</p>@endif
                    @if (!empty($card['link']))
                        <a href="{{ $card['link'] }}" class="ml-btn">{{ ($card['button_text'] ?? null) ?: translate('discover') }}<x-lk.icon name="arrow-end" directional /></a>
                    @endif
                </div>

                @include('theme-sections.partials._card-link', [
                    'link' => $card['link'] ?? null,
                    'label' => $card['title'] ?? null,
                    'bannerId' => $card['banner_id'] ?? null,
                ])
            </div>
        @endforeach
    </div>
@endif
