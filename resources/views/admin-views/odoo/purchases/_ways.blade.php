@use('App\Services\DirectSupply\Support\SupplySwitches')
<x-k.way :label="translate('goods_sent_by_suppliers')">
    @if (SupplySwitches::wasEverOn())
        <x-k.way-to :href="route('admin.odoo.purchases.orders.index')" :open="Route::is('admin.odoo.purchases.orders.*', 'admin.odoo.purchases.sales.*')">{{ translate('requests_to_suppliers') }}</x-k.way-to>
        <x-k.way-to :href="route('admin.odoo.purchases.bills.index')" :open="Route::is('admin.odoo.purchases.bills.*')">{{ translate('bills_of_suppliers') }}</x-k.way-to>
        <x-k.way-to :href="route('admin.odoo.purchases.accounts.index')" :open="Route::is('admin.odoo.purchases.accounts.*')">{{ translate('accounts_of_suppliers') }}</x-k.way-to>
        <x-k.way-to :href="route('admin.odoo.purchases.agreements.index')" :open="Route::is('admin.odoo.purchases.agreements.*')">{{ translate('agreements_with_suppliers') }}</x-k.way-to>
    @endif
    <x-k.way-to :href="route('admin.odoo.purchases.switches.index')" :open="Route::is('admin.odoo.purchases.switches.*')">{{ translate('switches') }}</x-k.way-to>
</x-k.way>
@if ($errors->any())
    <div class="k-cost-word is-warning" role="alert"><x-k.icon name="alert" :size="17" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
@endif
