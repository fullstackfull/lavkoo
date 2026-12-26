<div class="lk-takeover is-{{ $s['style'] }} is-at-{{ $s['place'] }} ml-reveal" style="--lk-share:{{ (int) $s['screen_share'] }}">
    <div class="lk-takeover__media">
        @include('theme-sections.partials.picture', ['card' => $s, 'section' => $s, 'loading' => $loop->first ? 'eager' : 'lazy', 'opensThePage' => $loop->first])
    </div>
    <div class="lk-takeover__veil" style="opacity:{{ $s['overlay'] / 100 }}"></div>
    @if ($s['title'] || $s['subtitle'] || $s['link'])
        <div class="lk-takeover__words">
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
