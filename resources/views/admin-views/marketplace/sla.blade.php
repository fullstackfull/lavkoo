@extends('layouts.admin.app')

@section('title', translate('seller_sla'))

@php
    $pct = fn ($v) => percentInFigures(figure: rtrim(rtrim(number_format(((float) $v) * 100, 1), '0'), '.'));
    $window = max(1, $thresholds['processing_hours'] * 60);
    $red = min(1, $operations['ops_sla_closing_minutes'] / $window);
    $amber = min(1, $operations['ops_sla_soon_minutes'] / $window);
    $ofTheClock = ['ops_sla_soon_minutes', 'ops_sla_closing_minutes', 'ops_sla_urgent_fraction'];
    $sayings = ['cancellation_rate' => 'called_off', 'return_rate' => 'came_back', 'refund_rate' => 'refunded', 'avg_rating' => 'stars_from_customers'];
@endphp

@section('content')
    <x-k.area name="supply" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('seller_sla')" :subtitle="translate('do_the_shops_keep_the_time_and_the_limits_you_gave_them')">
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" href="#the-limits"><x-k.icon name="sliders" :size="16" />{{ translate('the_limits') }}</a>
                <form action="{{ route('admin.marketplace.sla.evaluate') }}" method="post">
                    @csrf <button class="k-btn k-btn--primary"><x-k.icon name="refresh" :size="16" />{{ translate('look_at_all_shops_now') }}</button>
                </form>
            </x-slot:actions>
        </x-k.page-header>

        <section class="k-pane k-night k-stage k-keeps" aria-label="{{ translate('orders_waiting_for_their_shop') }}">
            <div class="k-keeps__clock" role="img" aria-label="{{ translate('hours_to_process_an_order') }}: {{ $thresholds['processing_hours'] }}">
                <svg viewBox="0 0 220 220" aria-hidden="true">
                    <circle class="is-calm" cx="110" cy="110" r="96" pathLength="100" stroke-dasharray="{{ round((1 - $amber) * 100, 2) }} 100" />
                    <circle class="is-soon" cx="110" cy="110" r="96" pathLength="100" stroke-dasharray="{{ round(($amber - $red) * 100, 2) }} 100" stroke-dashoffset="-{{ round((1 - $amber) * 100, 2) }}" />
                    <circle class="is-now" cx="110" cy="110" r="96" pathLength="100" stroke-dasharray="{{ round($red * 100, 2) }} 100" stroke-dashoffset="-{{ round((1 - $red) * 100, 2) }}" />
                    @for ($mark = 0; $mark < 12; $mark++)<line x1="110" y1="28" x2="110" y2="{{ $mark % 3 ? 33 : 38 }}" transform="rotate({{ $mark * 30 }} 110 110)" />@endfor
                </svg>
                <p><strong class="k-num">{{ $thresholds['processing_hours'] }}</strong><span>{{ translate('hours_for_an_order') }}</span></p>
            </div>
            <div class="k-keeps__now">
                <h2>{{ translate('orders_waiting_for_their_shop') }}</h2>
                @if ($standing === null || array_sum($standing) === 0)
                    <p class="k-keeps__none">{{ translate('no_order_is_waiting_for_a_shop') }}</p>
                @else
                    <dl>
                        <div class="is-calm"><dt>{{ translate('in_good_time') }}</dt><dd class="k-num">{{ number_format($standing['kept']) }}</dd></div>
                        <div class="is-soon"><dt>{{ translate('the_time_is_running_out') }}</dt><dd class="k-num">{{ number_format($standing['close']) }}</dd></div>
                        <div class="is-now"><dt>{{ translate('the_time_is_over') }}</dt><dd class="k-num">{{ number_format($standing['missed']) }}</dd></div>
                    </dl>
                @endif
            </div>
        </section>

        <section class="k-crossed">
            <header>
                <h2 class="k-title">{{ translate('shops_that_crossed_a_limit') }}<b class="k-num">{{ number_format($openCount) }}</b></h2>
                <form method="get">
                    <x-k.choose for="crossed-status" look="words" :label="translate('shops_that_crossed_a_limit')">
                        <x-k.choice value="">{{ translate('all') }}</x-k.choice><x-k.choice value="open">{{ translate('still_over_it') }}</x-k.choice><x-k.choice value="cleared">{{ translate('back_inside') }}</x-k.choice>
                    </x-k.choose>
                    <select name="status" id="crossed-status" class="form-control" onchange="this.form.submit()" aria-label="{{ translate('shops_that_crossed_a_limit') }}">
                        <option value="">{{ translate('all') }}</option>
                        <option value="open" @selected($statusFilter === 'open')>{{ translate('still_over_it') }}</option>
                        <option value="cleared" @selected($statusFilter === 'cleared')>{{ translate('back_inside') }}</option>
                    </select>
                </form>
            </header>
            @if ($breaches->isEmpty())
                <x-k.empty scene="star" :title="translate($statusFilter ? 'no_shop_stands_here' : 'every_shop_is_inside_its_limits')" :text="translate('press_look_at_all_shops_now_to_measure_them_again')" />
            @else
                <ul>@foreach ($breaches as $b)@include('admin-views.marketplace.partials.supply._crossed')@endforeach</ul>
                @if ($paginator && $paginator->hasPages()){{ $paginator->links() }}@endif
            @endif
        </section>

        <form action="{{ route('admin.marketplace.sla.settings') }}" method="post" class="k-limits" id="the-limits">
            @csrf
            <h2 class="k-title">{{ translate('the_limits') }}</h2>
            <fieldset>
                <legend>{{ translate('the_clock_of_an_order') }}<small>{{ translate('the_shops_see_this_clock_count_down') }}</small></legend>
                <div>
                    <x-k.field :label="translate('hours_to_process_an_order')" for="sla_processing_hours" :error="$errors->first('sla_processing_hours')"><input type="number" step="1" min="1" max="720" name="sla_processing_hours" id="sla_processing_hours" value="{{ old('sla_processing_hours', $thresholds['processing_hours']) }}" class="form-control" inputmode="numeric"></x-k.field>
                    @foreach (array_intersect_key($operationFields, array_flip($ofTheClock)) as $key => $field)
                        <x-k.field :label="translate($field['label'])" :for="$key" :error="$errors->first($key)">@include('admin-views.settings.partials._policy-field', ['key' => $key, 'field' => $field, 'value' => $operations[$key]])</x-k.field>
                    @endforeach
                </div>
            </fieldset>
            <fieldset>
                <legend>{{ translate('what_a_shop_may_not_cross') }}<small>{{ translate('of_all_its_orders') }}. {{ translate('0.10_means_10_in_a_hundred') }}</small></legend>
                <div>
                    <x-k.field :label="translate('may_call_off_at_most')" for="sla_max_cancellation_rate" :hint="translate('now') . ': ' . $pct($thresholds['cancellation_rate'])" :error="$errors->first('sla_max_cancellation_rate')"><input type="number" step="0.01" min="0" max="1" name="sla_max_cancellation_rate" id="sla_max_cancellation_rate" value="{{ old('sla_max_cancellation_rate', $thresholds['cancellation_rate']) }}" class="form-control" inputmode="decimal"></x-k.field>
                    <x-k.field :label="translate('may_get_back_at_most')" for="sla_max_return_rate" :hint="translate('now') . ': ' . $pct($thresholds['return_rate'])" :error="$errors->first('sla_max_return_rate')"><input type="number" step="0.01" min="0" max="1" name="sla_max_return_rate" id="sla_max_return_rate" value="{{ old('sla_max_return_rate', $thresholds['return_rate']) }}" class="form-control" inputmode="decimal"></x-k.field>
                    <x-k.field :label="translate('may_refund_at_most')" for="sla_max_refund_rate" :hint="translate('now') . ': ' . $pct($thresholds['refund_rate'])" :error="$errors->first('sla_max_refund_rate')"><input type="number" step="0.01" min="0" max="1" name="sla_max_refund_rate" id="sla_max_refund_rate" value="{{ old('sla_max_refund_rate', $thresholds['refund_rate']) }}" class="form-control" inputmode="decimal"></x-k.field>
                    <x-k.field :label="translate('must_have_at_least_stars')" for="sla_min_rating" :hint="translate('counts_from_the_fifth_review_on')" :error="$errors->first('sla_min_rating')"><input type="number" step="0.1" min="0" max="5" name="sla_min_rating" id="sla_min_rating" value="{{ old('sla_min_rating', $thresholds['avg_rating']) }}" class="form-control" inputmode="decimal"></x-k.field>
                </div>
            </fieldset>
            <fieldset>
                <legend>{{ translate('when_a_shop_is_reminded') }}<small>{{ translate('it_reads_it_in_its_own_panel') }}</small></legend>
                <div>
                    @foreach (array_diff_key($operationFields, array_flip($ofTheClock)) as $key => $field)
                        <x-k.field :label="translate($field['label'])" :for="$key" :error="$errors->first($key)">@include('admin-views.settings.partials._policy-field', ['key' => $key, 'field' => $field, 'value' => $operations[$key]])</x-k.field>
                    @endforeach
                </div>
            </fieldset>
            <button class="k-btn k-btn--primary">{{ translate('save_the_limits') }}</button>
        </form>
    </div>
@endsection
