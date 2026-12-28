<x-k.way>
    <x-k.way-to :href="route('admin.report.all-product')" :open="Request::is('admin/report/all-product')">{{translate('all_Products')}}</x-k.way-to>
    <x-k.way-to :href="route('admin.stock.product-stock')" :open="Request::is('admin/stock/product-stock')">{{translate('product_Stock')}}</x-k.way-to>
    <x-k.way-to :href="route('admin.stock.product-in-wishlist')" :open="Request::is('admin/stock/product-in-wishlist')">{{translate('wish_Listed_Products')}}</x-k.way-to>
</x-k.way>
