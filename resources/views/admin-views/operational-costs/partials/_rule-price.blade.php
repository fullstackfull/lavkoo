{{-- What a contract rule charges, as the thing its method is: one sum, a share, stairs of weight, places, or tiers. Expects $rule (App\Models\OperationalCostRule) and $currency. --}}
@use('App\Enums\OperationalCosts\CalcMethod')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Http\Controllers\Admin\OperationalCosts\RuleInWords')
@php
    $params = (array) $rule->params;
    $method = $rule->method();
    $money = static fn ($amount): string => CostFormat::amount($amount, $currency);
@endphp
@switch($method)
    @case(CalcMethod::Fixed)
    @case(CalcMethod::PerUnit)
    @case(CalcMethod::PerShipment)
    @case(CalcMethod::PerOrder)
    @case(CalcMethod::PerDay)
        <p class="k-rule-price">
            <b class="k-num">{{ $money($params['amount'] ?? null) }}</b><span>{{ translate($method->labelKey()) }}</span>
            @if ($method === CalcMethod::PerDay)<small>{{ CostLabels::of('multiply_by', $params['multiply_by'] ?? 'none') }}</small>@endif
        </p>
        @break
    @case(CalcMethod::Percent)
    @case(CalcMethod::PercentPlusFixed)
        <p class="k-rule-price">
            <b class="k-num">{{ percentInFigures(figure: CostFormat::figure($params['percent'] ?? null)) }}</b>
            @if ($method === CalcMethod::PercentPlusFixed)<i aria-hidden="true">+</i><b class="k-num">{{ $money($params['amount'] ?? null) }}</b>@endif
            <span>{{ translate($method->labelKey()) }}</span>
            @isset($params['min'])<small>{{ translate('rule_minimum_charge') }}: <span class="k-num">{{ $money($params['min']) }}</span></small>@endisset
            @isset($params['max'])<small>{{ translate('rule_maximum_charge') }}: <span class="k-num">{{ $money($params['max']) }}</span></small>@endisset
        </p>
        @break
    @case(CalcMethod::ByWeight)
    @case(CalcMethod::ByVolume)
        @php
            $isWeight = $method === CalcMethod::ByWeight;
            $limitKey = $isWeight ? 'up_to_kg' : 'up_to_m3';
            $extraKey = $isWeight ? 'extra_per_kg' : 'extra_per_m3';
            $stepKey = $isWeight ? 'extra_step_kg' : 'extra_step_m3';
            $steps = array_values((array) ($params['steps'] ?? []));
            $heights = RuleInWords::heights(array_column($steps, 'amount'));
        @endphp
        <p class="k-rule-price__how">{{ translate($method->labelKey()) }}</p>
        <ol class="k-rule-stairs">
            @foreach ($steps as $place => $step)
                <li style="--k-high:{{ $heights[$place] ?? 0 }}"><b class="k-num">{{ $money($step['amount'] ?? null) }}</b><i aria-hidden="true"></i><span>{{ $isWeight ? translate('rule_up_to_kg') : translate('rule_up_to_m3') }} {{ CostFormat::figure($step[$limitKey] ?? null) }}</span></li>
            @endforeach
        </ol>
        @isset($params[$extraKey])
            <p class="k-rule-price__beyond">{{ translate('rule_beyond_the_last_step_each_extra') }} {{ CostFormat::figure($params[$stepKey] ?? null) }} {{ $isWeight ? translate('rule_kg') : translate('rule_m3') }}: <b class="k-num">{{ $money($params[$extraKey]) }}</b></p>
        @else
            <p class="k-rule-price__beyond is-open">{{ translate('rule_beyond_the_last_step') }}: {{ translate('rule_not_priced_so_the_cost_is_missing') }}</p>
        @endisset
        @break
    @case(CalcMethod::ByZone)
        <p class="k-rule-price__how">{{ translate($method->labelKey()) }}</p>
        <ul class="k-rule-places">
            @foreach ((array) ($params['zones'] ?? []) as $zone)
                <li>
                    <b><x-k.icon name="pin" :size="15" /><bdi>{{ ($zone['name'] ?? '') !== '' ? $zone['name'] : translate('rule_zone') }}</bdi></b>
                    <span>{{ CostLabels::listed(array_merge((array) ($zone['cities'] ?? []), array_map(RuleInWords::country(...), (array) ($zone['countries'] ?? [])))) }}</span>
                    <strong class="k-num">{{ $money($zone['amount'] ?? null) }}</strong>
                </li>
            @endforeach
        </ul>
        @break
    @case(CalcMethod::TieredQuantity)
    @case(CalcMethod::TieredValue)
        <p class="k-rule-price__how">{{ translate($method->labelKey()) }}</p>
        <ol class="k-rule-tiers">
            @foreach ((array) ($params['tiers'] ?? []) as $tier)
                @php
                    $isCounted = $method === CalcMethod::TieredQuantity;
                    $said = $isCounted ? CostFormat::figure(...) : $money;
                    $between = array_filter(['from' => $said($tier['from'] ?? null), 'to' => isset($tier['to']) ? $said($tier['to']) : null]);
                    $sentence = $isCounted
                        ? (isset($tier['to']) ? translate('rule_tier_of_units_from_to') : translate('rule_tier_of_units_from_on'))
                        : (isset($tier['to']) ? translate('rule_tier_of_value_from_to') : translate('rule_tier_of_value_from_on'));
                @endphp
                <li><span>{{ CostLabels::filled($sentence, $between) }}</span>
                    <b class="k-num">{{ isset($tier['percent']) ? percentInFigures(figure: CostFormat::figure($tier['percent'])) : $money($tier['amount'] ?? null) }}</b>
                    @if ($isCounted)<small>{{ CostLabels::of('tier_mode', $tier['mode'] ?? 'flat') }}</small>@endif</li>
            @endforeach
        </ol>
        @break
    @default
        <p class="k-rule-price"><span>{{ $rule->calc_method }}</span></p>
@endswitch
