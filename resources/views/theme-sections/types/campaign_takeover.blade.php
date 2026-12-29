@use('App\Services\Theme\Studio\PictureSizes')
@use('App\Services\Theme\Studio\PictureTones')
{{-- A campaign of its own: the photograph is seen whole, standing on the lower edge, and what is above it is the photograph's own air. How much of the screen it takes is the
     merchant's; it never grows so high that the picture would have to be cut to fill it. --}}
@php
    $__tones = app(PictureTones::class);
    $__onPhone = $s['image_mobile'] ?? null;
    $__shape = static fn (?string $picture): ?string => ($size = PictureSizes::of($picture)) ? round($size['width'] / $size['height'], 4) : null;
    $__beside = $__tones->style(address: $s['image'], edge: $s['place'] === 'center' ? 'top' : PictureTones::edgeUnder(place: $s['place'], section: $s));
    $__below = $__tones->style(address: $__onPhone ?: $s['image'], edge: 'bottom', as: '-below');
    $__isNight = PictureTones::isNight($__beside);
    $__stepsAside = $s['style'] !== 'panel' && $s['place'] !== 'center' && $__tones->wouldLieUnder(place: $s['place'], address: $s['image'], section: $s);
@endphp
<div class="lk-takeover is-{{ $s['style'] }} is-at-{{ $s['place'] }} {{ $__stepsAside ? 'is-aside' : '' }} ml-reveal {{ $__isNight ? 'is-night' : '' }}"
     style="--lk-share:{{ (int) $s['screen_share'] }};--lk-over:{{ $s['overlay'] / 100 }};{{ $__beside }}{{ $__below }}@if ($wide = $__shape($s['image']))--lk-shape:{{ $wide }};@endif @if ($high = $__shape($__onPhone ?: $s['image']))--lk-shape-sm:{{ $high }};@endif">
    <div class="lk-takeover__media">
        @include('theme-sections.partials.picture', ['card' => $s, 'section' => $s, 'loading' => $loop->first ? 'eager' : 'lazy', 'opensThePage' => $loop->first])
    </div>
    @if ($s['title'] || $s['subtitle'] || $s['link'])
        <div class="lk-takeover__words" @if ($s['style'] === 'open') data-lk-scheme="{{ $__isNight ? 'dark' : 'light' }}" @endif>
            @if ($s['eyebrow'])<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
            @if ($s['title'])<h2>{{ $s['title'] }}</h2>@endif
            @if ($s['subtitle'])<p>{{ $s['subtitle'] }}</p>@endif
            @if ($s['ends_on'] && !$__ready->isOver($s['ends_on']))
                @include('theme-sections.partials.clock', ['endsOn' => $s['ends_on'], 'withSeconds' => true])
            @endif
            @if ($s['link'] || $s['second_link'])
                <div class="lk-takeover__ways">
                    @if ($s['link'])<a class="ml-btn" href="{{ $s['link'] }}">{{ $s['button_text'] ?: translate('shop_now') }}</a>@endif
                    @if ($s['second_link'])<a class="lk-takeover__second" href="{{ $s['second_link'] }}">{{ $s['second_button_text'] ?: translate('read_more') }}</a>@endif
                </div>
            @endif
        </div>
    @endif
</div>
