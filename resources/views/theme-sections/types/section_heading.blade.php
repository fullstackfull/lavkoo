<div class="lk-title is-{{ $s['size'] }} has-{{ $s['ornament'] }} ml-reveal">
    @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
    @if (!empty($s['title']))<h2>{{ $s['title'] }}</h2>@endif
    @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
    @if (!empty($s['link']))<a class="ml-viewall" href="{{ $s['link'] }}">{{ $s['button_text'] ?: translate('view_all') }}</a>@endif
</div>
