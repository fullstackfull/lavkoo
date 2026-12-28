@use('App\Services\Theme\Studio\PictureTones')
@use('App\Services\Theme\Experience\ExperienceStyles')
{{-- A film of the shop with its poster in front of it; the lamp plays and stops it, and the ring round the lamp shows how far it is. --}}
<div class="lk-film ml-reveal is-{{ $s['content_position'] ?? 'start' }}" data-lk-film style="{{ app(PictureTones::class)->style(address: ($s['image_mobile'] ?? null) ?: ($s['image'] ?? null), edge: 'bottom') }}--lk-over:{{ (int) ($s['overlay'] ?? 65) / 100 }}">
    <div class="lk-film__media">
        @include('theme-sections.partials.picture', ['card' => $s, 'section' => $s])
        @if (!empty($s['video']))
            <video src="{{ $s['video'] }}" muted playsinline preload="none" tabindex="-1" aria-hidden="true"
                   @if ($s['loop'] ?? true) loop @endif data-autoplay="{{ ($s['autoplay'] ?? true) ? 1 : 0 }}"
                   style="{{ ExperienceStyles::picture(card: [], section: $s) }}"></video>
        @endif
    </div>
    @if (!empty($s['title']) || !empty($s['subtitle']) || !empty($s['link']))
        <div class="lk-film__words">
            @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
            @if (!empty($s['title']))<h2>{{ $s['title'] }}</h2>@endif
            @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
            @if (!empty($s['link']))<a href="{{ $s['link'] }}" class="ml-btn">{{ $s['button_text'] ?: translate('discover') }}<x-lk.icon name="arrow-end" directional /></a>@endif
        </div>
    @endif
    @if (!empty($s['video']))
        <button type="button" class="lk-film__play" data-play="{{ translate('play_the_film') }}" data-pause="{{ translate('stop_the_film') }}" aria-label="{{ translate('play_the_film') }}"></button>
    @endif
</div>
