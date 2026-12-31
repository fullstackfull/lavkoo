{{--
    Seller operational KPIs.

    Two rules this deliberately follows:
    1. NO FABRICATED TRENDS. When there is no comparable prior period it says so instead of
       showing an invented percentage — one made-up number makes a seller distrust all of them.
    2. Inventory alerts link straight to the filtered product list, so the figure is an action, not
       a decoration.
    3. NO MIXED-CURRENCY TOTAL (E-18). While `gcc.seller.revenue_by_currency` is on the figure says which currency
       it is in, and a month whose orders were taken in more than one carries each currency's own figure and the
       reason there is no single one -- never a riyals-plus-dirhams number under the store's own symbol. Both keys
       are absent while the switch is off, so the figure is then exactly what it has always been.
--}}
@php
    $doors = app(\App\Services\Marketplace\OpenDoors::class);
    $revenue = $salesComparison['revenue'] ?? null;
    $orders  = $salesComparison['orders'] ?? null;
    $revenueRefused = $revenue['revenue_refused_because'] ?? null;
    $revenueCurrency = $revenue['currency_code'] ?? null;
    $wayOf = static fn (array $compared): string => ['up' => 'is-good', 'down' => 'is-bad'][$compared['direction']] ?? '';
    $lowStock = (int) ($inventoryAlerts['low_stock'] ?? 0);
    $outOfStock = (int) ($inventoryAlerts['out_of_stock'] ?? 0);
@endphp

<div class="k-so-far">
    @if ($doors->may('finance.view'))
        <div class="k-so-far__one">
            <span class="k-so-far__name">{{ translate('revenue_this_month') }}</span>
            @if($revenueRefused !== null)
                <div class="k-so-far__each">
                    @foreach($revenue['revenue_by_currency'] ?? [] as $earnedInCurrency)
                        <b class="k-num" dir="ltr">{{ amountWithCode($earnedInCurrency['revenue'], $earnedInCurrency['currency_code']) }}</b>
                    @endforeach
                </div>
                <span class="k-so-far__note">{{ translate($revenueRefused) }}</span>
            @else
                <b class="k-num">
                    @if($revenueCurrency !== null && $revenueCurrency !== getCurrencyCode())
                        <span dir="ltr">{{ accountMoney($revenueCurrency, $revenue['current']) }}</span>
                    @else
                        <x-ui.money :amount="$revenue['current'] ?? 0" />
                    @endif
                    @if($revenueCurrency)
                        <small>{{ $revenueCurrency }}</small>
                    @endif
                </b>
                <span class="k-so-far__note">
                    @if(($revenue['state'] ?? '') === 'comparable' && $revenue['change'] !== null)
                        <span class="k-change {{ $wayOf($revenue) }}">{{ $revenue['change'] > 0 ? '+' : '' }}{{ percentInFigures(figure: $revenue['change']) }}</span> {{ translate('vs_previous_period') }}
                    @elseif(($revenue['state'] ?? '') === 'new')
                        {{ translate('first_sales_no_previous_period') }}
                    @else
                        {{ translate('no_comparison_data_yet') }}
                    @endif
                </span>
            @endif
        </div>
    @endif
    @if ($doors->may('orders.view'))
        <div class="k-so-far__one">
            <span class="k-so-far__name">{{ translate('orders_this_month') }}</span>
            <b class="k-num">{{ (int) ($orders['current'] ?? 0) }}</b>
            <span class="k-so-far__note">
                @if(($orders['state'] ?? '') === 'comparable' && $orders['change'] !== null)
                    <span class="k-change {{ $wayOf($orders) }}">{{ $orders['change'] > 0 ? '+' : '' }}{{ percentInFigures(figure: $orders['change']) }}</span> {{ translate('vs_previous_period') }}
                @elseif(($orders['state'] ?? '') === 'new')
                    {{ translate('first_orders_no_previous_period') }}
                @else
                    {{ translate('no_comparison_data_yet') }}
                @endif
            </span>
        </div>
    @endif
    @if ($doors->may('products.view'))
        <a class="k-so-far__one k-so-far__stock" href="{{ route('vendor.products.stock-limit-list') }}">
            <i data-k-bottle="square" data-k-level=".16" data-k-state="{{ $lowStock > 0 ? 'low' : 'full' }}" aria-hidden="true"></i>
            <span class="k-so-far__name">{{ translate('low_stock_products') }}</span>
            <b class="k-num">{{ $lowStock }}</b>
            <span class="k-so-far__note">{{ translate('at_or_below') }} {{ (int) ($inventoryAlerts['threshold'] ?? 5) }}</span>
        </a>
        <a class="k-so-far__one k-so-far__stock" href="{{ route('vendor.products.stock-limit-list') }}">
            <i data-k-bottle="drop" data-k-level="{{ $outOfStock > 0 ? 0 : 1 }}" data-k-state="{{ $outOfStock > 0 ? 'gone' : 'full' }}" aria-hidden="true"></i>
            <span class="k-so-far__name">{{ translate('out_of_stock_products') }}</span>
            <b class="k-num">{{ $outOfStock }}</b>
            <span class="k-so-far__note">{{ translate('needs_restocking') }}</span>
        </a>
    @endif
</div>
