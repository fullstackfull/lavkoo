{{-- The shops as the stalls of a street: the more orders a shop took the higher its stall stands. Under it every shop by itself, and those whose own running needs somebody. --}}
@php
    use Illuminate\Support\Facades\Route;

    $shops = collect($data['shops']['rows'] ?? [])->where('orders', '>', 0)->sortByDesc('orders')->values();
    $stalls = $shops->where('deleted', false)->take(7)->values();
    $most = max(1, (int) $stalls->max('orders'));
    $attention = $data['attention'] ?? [];
@endphp
<section class="k-pane k-market-street" aria-label="{{ translate('vendors') }}">
    @if ($stalls->isEmpty())
        @include('admin-views.analytics.sections._empty', ['state' => $data['shops']['state'] ?? 'no_traffic'])
    @else
        <header class="k-market-street__head"><p>{{ translate('sold_most_often') }}<strong><bdi>{{ $stalls[0]['name'] }}</bdi></strong></p><p>{{ translate('shops_that_sold') }}<b class="k-num">{{ number_format($shops->count()) }}</b></p></header>
        <ol class="k-market-street__row">
            @foreach ($stalls as $shop)
                <li style="--k-tall: {{ round(sqrt($shop['orders'] / $most), 3) }}; --k-turn: {{ $loop->index }}">
                    <span class="k-market-street__sign"><strong><bdi>{{ $shop['name'] }}</bdi></strong></span>
                    <i class="k-market-street__awning" aria-hidden="true"></i>
                    <span class="k-market-street__stall"><img src="{{ $shop['picture'] }}" alt="" loading="lazy"><b class="k-num">{{ number_format($shop['orders']) }}</b><small>{{ translate('orders') }}</small></span>
                </li>
            @endforeach
        </ol>
    @endif
</section>
@includeWhen($shops->isNotEmpty(), 'admin-views.analytics.sections._breakdown', ['breakdown' => $data['shops'], 'title' => translate('vendors'), 'label' => translate('vendor'), 'dimension' => 'vendor', 'counts' => 'orders', 'counted' => translate('orders'), 'showEngagement' => false, 'showOrders' => false])

@if (!empty($attention))
    <section class="k-pane k-need" data-k-few aria-label="{{ translate('shops_needing_attention') }}">
        <header class="k-pane__head"><h2 class="k-title">{{ translate('shops_needing_attention') }}</h2><span class="k-note">{{ translate('operational_state_beside_the_traffic') }}</span></header>
        <ul>
            @foreach ($attention as $sellerId => $state)
                <li @if ($loop->index >= 8) hidden @endif>
                    <strong><bdi>{{ $state['name'] ?? '#' . $sellerId }}</bdi></strong>
                    <span class="k-need__why">
                        @if ($state['critical'] > 0)<x-k.badge tone="danger">{{ translate('critical') }}: {{ $state['critical'] }}</x-k.badge>@endif
                        @if ($state['issues'] > 0)<x-k.badge tone="neutral">{{ translate('open_issues') }}: {{ $state['issues'] }}</x-k.badge>@endif
                        @if ($state['suspended_rules'] > 0)<x-k.badge tone="warning">{{ translate('stopped_rules') }}: {{ $state['suspended_rules'] }}</x-k.badge>@endif
                        @if ($state['failing_webhooks'] > 0)<x-k.badge tone="warning">{{ translate('failing_endpoints') }}: {{ $state['failing_webhooks'] }}</x-k.badge>@endif
                    </span>
                    @if (Route::has('admin.marketplace.seller-operations.index'))
                        <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.marketplace.seller-operations.automation', ['seller_id' => $sellerId]) }}">{{ translate('open') }}</a>
                    @endif
                </li>
            @endforeach
        </ul>
        @if (count($attention) > 8)<button type="button" class="k-btn k-btn--ghost" data-k-few-more>{{ translate('show_all') }}: {{ count($attention) }}</button>@endif
    </section>
@endif
