<x-k.way :label="translate('odoo_trade_title')">
    <x-k.way-to :href="route('admin.accounting.odoo.trade.index', ['scope' => $scope->id])" :open="Route::is('admin.accounting.odoo.trade.index')">{{ translate('odoo_trade_questions') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.accounting.odoo.trade.units', ['scope' => $scope->id])" :open="Route::is('admin.accounting.odoo.trade.units')">{{ translate('odoo_trade_units') }}</x-k.way-to>
</x-k.way>
@if (count($scopes) > 1)
    <x-k.tabs :items="array_map(static fn ($one): array => ['label' => sideBySide([$one->storefrontCountry, $one->channel, $one->companyId]), 'href' => request()->fullUrlWithQuery(['scope' => $one->id, 'page' => null]), 'active' => $one->id === $scope->id], array_values($scopes))" />
@endif
