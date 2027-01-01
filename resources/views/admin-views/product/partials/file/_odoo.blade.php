@use('App\Services\Odoo\Trade\Questions\TradeBoard')
@use('App\Services\Odoo\Trade\Questions\TradeWords')
@use('App\Utils\Helpers')
{{-- How the product stands in Odoo. While no connection is open for goods there is nothing here. --}}
@php $standing = Helpers::module_permission_check('operational_costs') ? app(TradeBoard::class)->standingOf(productId: $product->id, country: (string) $product->storefront_country) : []; @endphp
@foreach ($standing as $one)
    <section aria-label="{{ translate('odoo_trade_in_odoo') }}">
        <h2 class="k-title">{{ translate('odoo_trade_in_odoo') }}</h2>
        <p>
            <x-k.badge :tone="$one['question'] ? 'warning' : ($one['remote'] ? 'success' : 'neutral')">{{ $one['question'] ? translate('odoo_trade_state_waits') : ($one['remote'] ? translate('odoo_trade_state_tied') : translate('odoo_trade_state_not_tied')) }}</x-k.badge>
        </p>
        @if ($one['question'])
            <p>{{ TradeWords::why($one['question']->reason) }} <a href="{{ route('admin.accounting.odoo.trade.index', ['scope' => $one['scope']->id, 'kind' => $one['question']->kind]) }}">{{ translate('odoo_trade_questions') }}</a></p>
        @endif
        <p>{{ translate('odoo_trade_reference') }}: <bdi dir="ltr">{{ $one['reference'] }}</bdi></p>
        @if ($one['remote'])
            <p>{{ translate('odoo_trade_number_there') }}: <bdi dir="ltr" class="k-num">{{ $one['remote'] }}</bdi></p>
        @endif
        @if ($one['agreed_at'])
            <p>{{ translate('odoo_trade_last_agreed') }}: <bdi dir="ltr" class="k-num">{{ $one['agreed_at']->format('Y-m-d H:i') }}</bdi></p>
        @endif
    </section>
@endforeach
