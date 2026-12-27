<x-k.leaders :title="translate('Top_Selling_Products')" :all="route('vendor.products.list', ['type' => 'all', 'filter_sort_by' => 'best-selling'])"
             :empty="isset($topSell) && count($topSell) > 0 ? null : translate('No_Product_Available')">
    @foreach($topSell ?? [] as $product)
        @continue(!isset($product['id']))
        <x-k.leader :href="route('vendor.products.view', [$product['id']])"
                    :image="getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product')" :name="$product['name']">
            <x-slot:sub>{{ translate('sold') }}: <span class="sold-count k-num">{{ $product->total_qty_sold ?? 0 }}</span></x-slot:sub>
            <span title="{{ translate('Total_Sold_Price') }}">{{ productMoney(product: $product, amount: $product->totalSoldAmount) }}</span>
        </x-k.leader>
    @endforeach
</x-k.leaders>
