@use('App\Services\Theme\Experience\ExperienceStyles')
<div class="lk-film ml-reveal" data-lk-film>
    <div class="lk-film__media">
        @include('theme-sections.partials.picture', ['card' => $s, 'section' => $s])
        @if (!empty($s['video']))
            <video src="{{ $s['video'] }}" muted playsinline preload="none" tabindex="-1" aria-hidden="true"
                   @if ($s['loop'] ?? true) loop @endif data-autoplay="{{ ($s['autoplay'] ?? true) ? 1 : 0 }}"
                   style="{{ ExperienceStyles::picture(card: [], section: $s) }}"></video>
        @endif
    </div>
    <div class="lk-film__veil" style="opacity:{{ (int) ($s['overlay'] ?? 65) / 100 }}"></div>
    @if (!empty($s['title']) || !empty($s['subtitle']) || !empty($s['link']))
        <div class="lk-film__words is-{{ $s['content_position'] ?? 'start' }}">
            @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
            @if (!empty($s['title']))<h2>{{ $s['title'] }}</h2>@endif
            @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
            @if (!empty($s['link']))<a href="{{ $s['link'] }}" class="ml-btn ml-btn-light">{{ $s['button_text'] ?: translate('discover') }}</a>@endif
        </div>
    @endif
    @if (!empty($s['video']))
        <button type="button" class="lk-film__play" data-play="{{ translate('play_the_film') }}" data-pause="{{ translate('stop_the_film') }}" aria-label="{{ translate('play_the_film') }}"></button>
    @endif
</div>
