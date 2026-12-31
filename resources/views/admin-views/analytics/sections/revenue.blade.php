{{-- What the visits bought for. Every currency has a till of its own, with its own line of days, because amounts of different currencies are never added. --}}
@php
    use App\Services\Analytics\Reporting\WordsOfTheVisits;
    use App\Services\Storefront\StorefrontChoice;

    $tills = $data['currencies'];
    $totals = $data['totals'];
@endphp
@if ($tills === [])
    <section class="k-pane">@include('admin-views.analytics.sections._empty', ['state' => ($totals['state'] ?? 'ok') === 'ok' ? 'no_traffic' : $totals['state']])</section>
@else
    <ol class="k-tills" data-k-metric="revenue">
        @foreach ($tills as $code => $till)
            @php
                $market = WordsOfTheVisits::marketOf($code);
                $change = $till['before'] > 0 ? round(100 * ($till['revenue'] - $till['before']) / $till['before'], 1) : null;
            @endphp
            <li @class(['k-pane k-tills__till', 'k-night k-stage' => $loop->first])>
                <span class="k-tills__of">@if ($market)<x-k.flag :market="$market" :size="26" />{{ StorefrontChoice::nameOf(country: $market) }}@else<x-k.icon name="coins" :size="22" />{{ $code }}@endif
                    @if ($change !== null)<bdi @class(['k-tills__moved k-num', 'is-more' => $change > 0, 'is-less' => $change < 0]) tabindex="0" data-k-tip="{{ translate('the_period_before') }}: {{ amountWithCode(amount: $till['before'], currencyCode: $code) }}">{{ percentInFigures(figure: ($change > 0 ? '+' : '') . $change) }}</bdi>@endif
                </span>
                <strong dir="ltr">{{ amountWithCode(amount: $till['revenue'], currencyCode: $code) }}</strong>
                <span class="k-tills__more">
                    @if ($till['orders'])
                        <span>{{ translate('orders') }}: <b class="k-num">{{ number_format($till['orders']) }}</b></span>
                        <span>{{ translate('average_order_value') }}: <b class="k-num" dir="ltr">{{ amountWithCode(amount: $till['revenue'] / $till['orders'], currencyCode: $code) }}</b></span>
                    @endif
                    @if ($till['lost'] > 0)
                        <span>{{ translate('what_is_left_of_it') }}: <b class="k-num" dir="ltr">{{ amountWithCode(amount: $till['revenue'] - $till['lost'], currencyCode: $code) }}</b></span>
                    @endif
                </span>
                @if (count($till['days']) > 1)<span class="k-tills__days" aria-hidden="true" data-k-spark="{{ json_encode($till['days']) }}" data-k-colour="{{ $loop->first ? '--p-sand-hi' : '--p-em' }}"></span>@endif
            </li>
        @endforeach
    </ol>
@endif
<section class="k-pane k-line-of-figures" aria-label="{{ translate('orders') }}">
    @include('admin-views.analytics.sections._metric', ['label' => 'orders', 'metric' => $totals['orders']])
    @includeWhen($totals['average_order_value']['value'] !== null, 'admin-views.analytics.sections._metric', ['label' => 'average_order_value', 'metric' => $totals['average_order_value'], 'format' => 'money'])
    @include('admin-views.analytics.sections._metric', ['label' => 'conversion_rate', 'metric' => $totals['conversion_rate'], 'suffix' => '%'])
    @include('admin-views.analytics.sections._metric', ['label' => 'carts_started', 'metric' => $totals['cart_adds']])
    @include('admin-views.analytics.sections._metric', ['label' => 'checkouts_started', 'metric' => $totals['checkouts']])
</section>
@include('admin-views.analytics.partials._from-whom', ['title' => translate('revenue_by_source'), 'label' => translate('source'), 'dimension' => 'source', 'breakdown' => $data['sources'], 'earned' => $data['earned'], 'codes' => array_keys($tills)])
@include('admin-views.analytics.partials._from-whom', ['title' => translate('revenue_by_campaign'), 'label' => translate('campaign'), 'dimension' => 'campaign', 'breakdown' => $data['campaigns'], 'earned' => $data['earned_by_campaign'], 'codes' => array_keys($tills)])
@include('admin-views.analytics.partials._as-far-as-events')
