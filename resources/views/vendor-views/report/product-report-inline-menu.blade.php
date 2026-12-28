<x-k.way>
    <x-k.way-to :href="route('vendor.report.all-product')" :open="Request::is('vendor/report/all-product')">{{ translate('all_Products') }}</x-k.way-to>
    <x-k.way-to :href="route('vendor.report.stock-product-report')" :open="Request::is('vendor/report/stock-product-report')">{{ translate('products_Stock') }}</x-k.way-to>
</x-k.way>
