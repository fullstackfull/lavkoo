{{-- The clearance of a shop as the ribbon it hangs from: when it began, where today stands, when it ends, and by what it takes off. Expects `clearanceConfig`. --}}
@php
    $begins = $clearanceConfig?->duration_start_date;
    $ends = $clearanceConfig?->duration_end_date;
    $passed = $begins && $ends && $ends->gt($begins) ? min(100, max(0, round($begins->diffInMinutes(now(), false) / max(1, $begins->diffInMinutes($ends)) * 100, 1))) : 0;
    $stands = match (true) { !$clearanceConfig->is_active => 'paused', now()->lt($begins) => 'comes', now()->gt($ends) => 'over', default => 'runs' };
    $says = ['paused' => 'the_clearance_is_switched_off', 'comes' => 'the_clearance_has_not_begun', 'over' => 'the_clearance_is_over', 'runs' => 'the_clearance_is_running'][$stands];
@endphp
<section class="k-ribbon is-{{ $stands }}">
    <div class="k-ribbon__tag" aria-hidden="true"><x-k.icon name="percent" :size="30" /></div>
    <div class="k-ribbon__said">
        <h2 class="k-title">{{ translate($says) }}</h2>
        <div class="k-ribbon__band" style="--k-share: {{ $passed }}" aria-hidden="true"><i></i></div>
        <p class="k-ribbon__ends"><span>{{ translate('from') }} <time datetime="{{ $begins }}">{{ dateForItsReaders(date: $begins, format: 'd M Y') }}</time></span><span>{{ translate('to') }} <time datetime="{{ $ends }}">{{ dateForItsReaders(date: $ends, format: 'd M Y') }}</time></span></p>
    </div>
    <dl class="k-ribbon__rules">
        <div><dt>{{ translate('offer_active') }}</dt> <dd>
            @if($clearanceConfig?->offer_active_time == 'specific_time')
                {{ translate('every_day') }} {{ translate('from') }} <bdi>{{ dateForItsReaders(date: $clearanceConfig?->offer_active_range_start, format: 'h:i A') }}</bdi> {{ translate('to') }} <bdi>{{ dateForItsReaders(date: $clearanceConfig?->offer_active_range_end, format: 'h:i A') }}</bdi>
            @else{{ translate('all_day_long') }}@endif
        </dd></div>
        <div><dt>{{ translate('discount') }}</dt> <dd>
            @if($clearanceConfig?->discount_type == 'flat'){{ translate('the_same_for_every_product') }}: <b class="k-num">{{ percentInFigures(figure: $clearanceConfig?->discount_amount) }}</b>
            @else{{ translate('each_product_has_its_own') }}@endif
        </dd></div>
    </dl>
</section>
