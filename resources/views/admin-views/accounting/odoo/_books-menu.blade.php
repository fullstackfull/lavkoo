<x-k.way :label="translate('Odoo_Accounting')">
    @if (\App\Services\Odoo\Engine\Installation::isReady())<x-k.way-to :href="route('admin.accounting.odoo.shops.index')">{{ translate('odoo_the_shops_and_odoo') }}</x-k.way-to>@endif
    <x-k.way-to :href="route('admin.accounting.odoo.index', $books)" :open="Route::is('admin.accounting.odoo.index')">{{ translate('the_connection') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.mapping.index', $books)" :open="Route::is('admin.accounting.odoo.mapping.index')">{{ translate('Odoo_Account_Mapping') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.outbox.index', $books)" :open="Route::is('admin.accounting.odoo.outbox.index')">{{ translate('Odoo_Posting_Outbox') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.reconciliation.index', $books)" :open="Route::is('admin.accounting.odoo.reconciliation.index')">{{ translate('Odoo_Three_Way_Reconciliation') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.matching.index')" :open="Route::is('admin.accounting.odoo.matching.*')">{{ translate('documents_and_matching') }}</x-k.way-to>
    @if (app(\App\Services\Odoo\Trade\Questions\TradeBoard::class)->scopes() !== [])
        <x-k.way-to :href="route('admin.accounting.odoo.trade.index')">{{ translate('odoo_trade_title') }}</x-k.way-to>
    @endif
</x-k.way>
