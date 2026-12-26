<x-k.card :title="translate('stock_and_warehouses')" class="mb-3">
    @forelse ($shelves as $shelf)
        <p class="mb-1" data-shelf="{{ $shelf->id }}">{{ $shelf->name }}</p>
    @empty
        <p class="mb-3">{{ translate('this_market_has_no_warehouse_of_its_own') }}</p>
        @if ($mayPrepare && $mayDescribe)
            <form method="POST" action="{{ route('admin.storefronts.markets.warehouse', $code) }}">@csrf
                <x-k.step-up id="warehouse" action="store_switch" />
                <button class="btn btn-primary btn-sm" type="submit">{{ translate('make_its_warehouse') }}</button>
            </form>
        @endif
    @endforelse
</x-k.card>
<x-k.card :title="translate('prices_and_products')" class="mb-3">
    <p class="mb-3" data-products="{{ $products ?? 'unknown' }}">{{ translate('products_that_can_be_sold_there') }}: <span class="k-num">{{ $products ?? translate('not_counted') }}</span></p>
    <p class="fs-12 text-muted mb-0">{{ translate('a_product_belongs_to_one_market_and_is_sold_in_another_through_a_copy_with_a_price_in_its_currency_and_a_stock_of_its_own') }}</p>
</x-k.card>
<x-k.card :title="translate('wallets_and_points')" class="mb-3">
    <p class="mb-3" data-balances="{{ $balances_are_open ? 'open' : 'closed' }}">{{ $balances_are_open ? translate('customers_have_a_wallet_and_points_of_this_market_apart_from_every_other') : translate('the_wallets_and_the_points_of_this_market_are_closed_and_it_can_sell_without_them') }}</p>
    @if (!$balances_are_open && $balances_are_on && $mayPrepareItsCountry && $mayDescribe)
        <form method="POST" action="{{ route('admin.storefronts.markets.balances', $code) }}">@csrf
            <x-k.step-up id="balances" action="store_switch" />
            <button class="btn btn-outline-primary btn-sm" type="submit">{{ translate('open_the_wallets_and_the_points') }}</button>
        </form>
    @endif
</x-k.card>
