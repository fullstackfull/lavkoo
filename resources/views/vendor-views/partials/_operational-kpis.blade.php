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

<div class="row g-2 mb-3">
    {{-- Revenue this month --}}
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small">{{ translate('revenue_this_month') }}</div>
                @if($revenueRefused !== null)
                    @foreach($revenue['revenue_by_currency'] ?? [] as $earnedInCurrency)
                        <div class="h4 mb-1 text-nowrap" dir="ltr">
                            {{ amountWithCode($earnedInCurrency['revenue'], $earnedInCurrency['currency_code']) }}
                        </div>
                    @endforeach
                    <span class="text-muted small">{{ translate($revenueRefused) }}</span>
                @else
                    @if($revenueCurrency !== null && $revenueCurrency !== getCurrencyCode())
                        <div class="h4 mb-1"><span class="text-nowrap" dir="ltr">{{ accountMoney($revenueCurrency, $revenue['current']) }}</span></div>
                    @else
                        <div class="h4 mb-1"><x-ui.money :amount="$revenue['current'] ?? 0" /></div>
                    @endif
                    @if($revenueCurrency)
                        <div class="text-muted small">{{ $revenueCurrency }}</div>
                    @endif
                    @if(($revenue['state'] ?? '') === 'comparable' && $revenue['change'] !== null)
                        <span class="badge {{ $revenue['direction'] === 'up' ? 'badge-soft-success' : ($revenue['direction'] === 'down' ? 'badge-soft-danger' : 'badge-soft-secondary') }}">
                            {{ $revenue['change'] > 0 ? '+' : '' }}{{ $revenue['change'] }}% {{ translate('vs_previous_period') }}
                        </span>
                    @elseif(($revenue['state'] ?? '') === 'new')
                        <span class="badge badge-soft-info">{{ translate('first_sales_no_previous_period') }}</span>
                    @else
                        <span class="text-muted small">{{ translate('no_comparison_data_yet') }}</span>
                    @endif
                @endif
            </div>
        </div>
    </div>

    {{-- Orders this month --}}
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small">{{ translate('orders_this_month') }}</div>
                <div class="h4 mb-1">{{ (int) ($orders['current'] ?? 0) }}</div>
                @if(($orders['state'] ?? '') === 'comparable' && $orders['change'] !== null)
                    <span class="badge {{ $orders['direction'] === 'up' ? 'badge-soft-success' : ($orders['direction'] === 'down' ? 'badge-soft-danger' : 'badge-soft-secondary') }}">
                        {{ $orders['change'] > 0 ? '+' : '' }}{{ $orders['change'] }}% {{ translate('vs_previous_period') }}
                    </span>
                @elseif(($orders['state'] ?? '') === 'new')
                    <span class="badge badge-soft-info">{{ translate('first_orders_no_previous_period') }}</span>
                @else
                    <span class="text-muted small">{{ translate('no_comparison_data_yet') }}</span>
                @endif
            </div>
        </div>
    </div>

    {{-- Low stock --}}
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small">{{ translate('low_stock_products') }}</div>
                <div class="h4 mb-1 {{ ($inventoryAlerts['low_stock'] ?? 0) > 0 ? 'text-warning' : '' }}">
                    {{ (int) ($inventoryAlerts['low_stock'] ?? 0) }}
                </div>
                <span class="text-muted small">
                    {{ translate('at_or_below') }} {{ (int) ($inventoryAlerts['threshold'] ?? 5) }}
                </span>
            </div>
        </div>
    </div>

    {{-- Out of stock --}}
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small">{{ translate('out_of_stock_products') }}</div>
                <div class="h4 mb-1 {{ ($inventoryAlerts['out_of_stock'] ?? 0) > 0 ? 'text-danger' : '' }}">
                    {{ (int) ($inventoryAlerts['out_of_stock'] ?? 0) }}
                </div>
                <span class="text-muted small">{{ translate('needs_restocking') }}</span>
            </div>
        </div>
    </div>
</div>
