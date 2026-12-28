<x-k.part :title="translate('stock_and_warehouses')">
    @forelse ($shelves as $shelf)
        <p class="k-owned" data-shelf="{{ $shelf->id }}"><x-k.icon name="warehouse" :size="24" /><b dir="auto">{{ $shelf->name }}</b></p>
    @empty
        <p>{{ translate('this_market_has_no_warehouse_of_its_own') }}</p>
        @if ($mayPrepare && $mayDescribe)
            <form method="POST" action="{{ route('admin.storefronts.markets.warehouse', $code) }}">@csrf
                <x-k.step-up id="warehouse" action="store_switch" />
                <x-k.button type="submit" variant="primary">{{ translate('make_its_warehouse') }}</x-k.button>
            </form>
        @endif
    @endforelse
</x-k.part>
<x-k.part :title="translate('prices_and_products')" :lead="translate('a_product_belongs_to_one_market_and_is_sold_in_another_through_a_copy_with_a_price_in_its_currency_and_a_stock_of_its_own')">
    <p class="k-tally" data-products="{{ $products ?? 'unknown' }}"><b class="k-num">{{ $products === null ? translate('not_counted') : number_format($products) }}</b><span>{{ translate('products_that_can_be_sold_there') }}</span></p>
</x-k.part>
<x-k.part :title="translate('wallets_and_points')">
    <p class="k-owned" data-balances="{{ $balances_are_open ? 'open' : 'closed' }}"><x-k.icon :name="$balances_are_open ? 'wallet' : 'lock'" :size="24" /><span>{{ $balances_are_open ? translate('customers_have_a_wallet_and_points_of_this_market_apart_from_every_other') : translate('the_wallets_and_the_points_of_this_market_are_closed_and_it_can_sell_without_them') }}</span></p>
    @if (!$balances_are_open && $balances_are_on && $mayPrepareItsCountry && $mayDescribe)
        <form method="POST" action="{{ route('admin.storefronts.markets.balances', $code) }}">@csrf
            <x-k.step-up id="balances" action="store_switch" />
            <x-k.button type="submit">{{ translate('open_the_wallets_and_the_points') }}</x-k.button>
        </form>
    @endif
</x-k.part>
