<x-k.way :label="translate('stock_and_orders_with_odoo')">
    <x-k.way-to :href="route('admin.odoo.stock-and-orders.shelves')" :open="Route::is('admin.odoo.stock-and-orders.shelves', 'admin.odoo.stock-and-orders.shelf')">{{ translate('shelves') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.odoo.stock-and-orders.sales')" :open="Route::is('admin.odoo.stock-and-orders.sales')">{{ translate('how_sales_are_told') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.odoo.stock-and-orders.deliveries')" :open="Route::is('admin.odoo.stock-and-orders.deliveries')">{{ translate('deliveries_in_odoo') }}</x-k.way-to>
    <x-k.way-to :href="route('admin.odoo.stock-and-orders.aside')" :open="Route::is('admin.odoo.stock-and-orders.aside')">{{ translate('set_aside') }}@if (($waiting ?? 0) > 0) <span class="k-num">({{ $waiting }})</span>@endif</x-k.way-to>
</x-k.way>
