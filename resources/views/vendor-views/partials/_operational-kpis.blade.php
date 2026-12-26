{{--
    Seller operational KPIs.

    Two rules this deliberately follows:
    1. NO FABRICATED TRENDS. When there is no comparable prior period the card says so instead of
       showing an invented percentage — one made-up number makes a seller distrust all of them.
    2. Inventory alerts link straight to the filtered product list, so the card is an action, not
       a decoration.
    3. NO MIXED-CURRENCY TOTAL (E-18). While `gcc.seller.revenue_by_currency` is on the figure says which currency
       it is in, and a month whose orders were taken in more than one carries each currency's own figure and the
       reason there is no single one -- never a riyals-plus-dirhams number under the store's own symbol. Both keys
       are absent while the switch is off, so the card is then exactly what it has always been.
--}}
@php
    $revenue = $salesComparison['revenue'] ?? null;
    $orders  = $salesComparison['orders'] ?? null;
    $revenueRefused = $revenue['revenue_refused_because'] ?? null;
    $revenueCurrency = $revenue['currency_code'] ?? null;
@endphp

<div class="k-stats k-overview__totals">
    <div class="k-stat">
        <div class="k-stat__head">
            <span>{{ translate('revenue_this_month') }}</span>
            <span class="k-stat__icon"><x-k.icon name="trend-up" :size="15" /></span>
        </div>
        @if($revenueRefused !== null)
            @foreach($revenue['revenue_by_currency'] ?? [] as $earnedInCurrency)
                <div class="k-stat__value k-num text-nowrap" dir="ltr">{{ amountWithCode($earnedInCurrency['revenue'], $earnedInCurrency['currency_code']) }}</div>
            @endforeach
            <div class="k-stat__foot">{{ translate($revenueRefused) }}</div>
        @else
            <div class="k-stat__value k-num">
                @if($revenueCurrency !== null && $revenueCurrency !== getCurrencyCode())
                    <span class="text-nowrap" dir="ltr">{{ accountMoney($revenueCurrency, $revenue['current']) }}</span>
                @else
                    <x-ui.money :amount="$revenue['current'] ?? 0" />
                @endif
                @if($revenueCurrency)
                    <small>{{ $revenueCurrency }}</small>
                @endif
            </div>
            <div class="k-stat__foot">
                @if(($revenue['state'] ?? '') === 'comparable' && $revenue['change'] !== null)
                    <span class="badge {{ $revenue['direction'] === 'up' ? 'badge-soft-success' : ($revenue['direction'] === 'down' ? 'badge-soft-danger' : 'badge-soft-secondary') }}">
                        {{ $revenue['change'] > 0 ? '+' : '' }}{{ $revenue['change'] }}% {{ translate('vs_previous_period') }}
                    </span>
                @elseif(($revenue['state'] ?? '') === 'new')
                    <span class="badge badge-soft-info">{{ translate('first_sales_no_previous_period') }}</span>
                @else
                    <span>{{ translate('no_comparison_data_yet') }}</span>
                @endif
            </div>
        @endif
    </div>
    <div class="k-stat">
        <div class="k-stat__head">
            <span>{{ translate('orders_this_month') }}</span>
            <span class="k-stat__icon"><x-k.icon name="orders" :size="15" /></span>
        </div>
        <div class="k-stat__value k-num">{{ (int) ($orders['current'] ?? 0) }}</div>
        <div class="k-stat__foot">
            @if(($orders['state'] ?? '') === 'comparable' && $orders['change'] !== null)
                <span class="badge {{ $orders['direction'] === 'up' ? 'badge-soft-success' : ($orders['direction'] === 'down' ? 'badge-soft-danger' : 'badge-soft-secondary') }}">
                    {{ $orders['change'] > 0 ? '+' : '' }}{{ $orders['change'] }}% {{ translate('vs_previous_period') }}
                </span>
            @elseif(($orders['state'] ?? '') === 'new')
                <span class="badge badge-soft-info">{{ translate('first_orders_no_previous_period') }}</span>
            @else
                <span>{{ translate('no_comparison_data_yet') }}</span>
            @endif
        </div>
    </div>
    <a class="k-stat k-stat--link" href="{{ route('vendor.products.stock-limit-list') }}">
        <div class="k-stat__head">
            <span>{{ translate('low_stock_products') }}</span>
            <span class="k-stat__icon"><x-k.icon name="alert" :size="15" /></span>
        </div>
        <div class="k-stat__value k-num {{ ($inventoryAlerts['low_stock'] ?? 0) > 0 ? 'text-warning' : '' }}">{{ (int) ($inventoryAlerts['low_stock'] ?? 0) }}</div>
        <div class="k-stat__foot">{{ translate('at_or_below') }} {{ (int) ($inventoryAlerts['threshold'] ?? 5) }}</div>
    </a>
    <a class="k-stat k-stat--link" href="{{ route('vendor.products.stock-limit-list') }}">
        <div class="k-stat__head">
            <span>{{ translate('out_of_stock_products') }}</span>
            <span class="k-stat__icon"><x-k.icon name="catalog" :size="15" /></span>
        </div>
        <div class="k-stat__value k-num {{ ($inventoryAlerts['out_of_stock'] ?? 0) > 0 ? 'text-danger' : '' }}">{{ (int) ($inventoryAlerts['out_of_stock'] ?? 0) }}</div>
        <div class="k-stat__foot">{{ translate('needs_restocking') }}</div>
    </a>
</div>
