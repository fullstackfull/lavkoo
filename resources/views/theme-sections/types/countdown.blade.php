@php $isOver = $__ready->isOver($s['ends_on']); @endphp
<div class="lk-count is-{{ $s['style'] }} ml-reveal">
    <div>
        @if (!empty($s['eyebrow']))<span class="ml-eyebrow">{{ $s['eyebrow'] }}</span>@endif
        @if (!empty($s['title']))<h2>{{ $s['title'] }}</h2>@endif
        @if (!empty($s['subtitle']))<p>{{ $s['subtitle'] }}</p>@endif
    </div>
    @if ($isOver)
        <b class="lk-count__over">{{ $s['over_text'] ?: translate('the_time_is_over') }}</b>
    @else
        <div class="lk-count__clock" role="timer" data-ml-countdown="{{ \Illuminate\Support\Carbon::parse($s['ends_on'])->getTimestamp() }}">
            @foreach (['days', 'hours', 'minutes', 'seconds'] as $unit)
                @continue($unit === 'seconds' && !$s['show_seconds'])
                <span><b data-unit="{{ $unit }}">00</b><small>{{ translate($unit) }}</small></span>
            @endforeach
        </div>
    @endif
    @if (!empty($s['link']))<a class="ml-btn" href="{{ $s['link'] }}">{{ $s['button_text'] ?: translate('shop_now') }}</a>@endif
</div>
