<x-k.leaders data-of="shops-rated" :title="translate('Most_Rated_Products')" :note="translate('Vendor_Products')" :all="route('admin.products.list', ['type' => 'vendor', 'filter_sort_by' => 'most-favorite', 'request_status' => 1])"
             :empty="$vendorMostRatedProducts && count($vendorMostRatedProducts) > 0 ? null : translate('No_Product_Available')">
    @foreach($vendorMostRatedProducts ?? [] as $product)
        @continue(!isset($product['id']))
        <x-k.leader :href="route('admin.products.view', ['addedBy' => ($product['added_by'] == 'seller' ? 'vendor' : 'in-house'), 'id' => $product['id']])"
                    :image="getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product')" :name="$product->translations->firstWhere('key', 'name')?->value ?? $product['name'] ?? translate('not_exist')">
            <x-slot:sub><span class="k-leader__star" aria-hidden="true">★</span> <span class="k-num">{{ round($product['ratings_average'], 2) }}</span></x-slot:sub>
            {{ number_format($product['reviews_count']) }}<small>{{ countedWord(of: 'review', count: $product['reviews_count']) }}</small>
        </x-k.leader>
    @endforeach
</x-k.leaders>
<x-k.leaders data-of="shops-sold" :title="translate('Top_Selling_Products')" :note="translate('Vendor_Products')" :all="route('admin.products.list', ['type' => 'vendor', 'filter_sort_by' => 'best-selling', 'request_status' => 1])"
             :empty="isset($vendorTopSellProduct) && count($vendorTopSellProduct) > 0 ? null : translate('No_Product_Available')">
    @foreach($vendorTopSellProduct ?? [] as $product)
        @continue(!isset($product['id']))
        <x-k.leader :href="route('admin.products.view', ['addedBy' => ($product['added_by'] == 'seller' ? 'vendor' : 'in-house'), 'id' => $product['id']])"
                    :image="getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product')" :name="$product->translations->firstWhere('key', 'name')?->value ?? $product['name']">
            <x-slot:sub>{{ translate('sold') }}: <span class="sold-count k-num">{{ $product->total_qty_sold ?? 0 }}</span></x-slot:sub>
            <span title="{{ translate('Total_Sold_Price') }}">{{ productMoney(product: $product, amount: $product->totalSoldAmount) }}</span>
        </x-k.leader>
    @endforeach
</x-k.leaders>
