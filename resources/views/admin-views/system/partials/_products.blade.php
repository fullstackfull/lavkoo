<x-k.leaders data-of="own-rated" :title="translate('Most_Rated_Products')" :note="translate('Inhouse_Products')" :all="route('admin.products.list', ['type' => 'in-house', 'filter_sort_by' => 'most-favorite'])"
             :empty="$mostRatedProducts && count($mostRatedProducts) > 0 ? null : translate('No_Product_Available')">
    @foreach($mostRatedProducts ?? [] as $product)
        @continue(!isset($product['id']))
        <x-k.leader :href="route('admin.products.view', ['addedBy' => ($product['added_by'] == 'seller' ? 'vendor' : 'in-house'), 'id' => $product['id']])"
                    :image="getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product')" :name="$product->translations->firstWhere('key', 'name')?->value ?? $product['name'] ?? translate('not_exist')">
            <x-slot:sub><span class="k-leader__star" aria-hidden="true">★</span> <span class="k-num">{{ round($product['ratings_average'], 2) }}</span></x-slot:sub>
            {{ number_format($product['reviews_count']) }}<small>{{ countedWord(of: 'review', count: $product['reviews_count']) }}</small>
        </x-k.leader>
    @endforeach
</x-k.leaders>
<x-k.leaders data-of="own-sold" :title="translate('Top_Selling_Products')" :note="translate('Inhouse_Products')" :all="route('admin.products.list', ['type' => 'in-house', 'filter_sort_by' => 'best-selling'])"
             :empty="isset($topSellProduct) && count($topSellProduct) > 0 ? null : translate('No_Product_Available')">
    @foreach($topSellProduct ?? [] as $product)
        @continue(!isset($product['id']))
        <x-k.leader :href="route('admin.products.view', ['addedBy' => ($product['added_by'] == 'seller' ? 'vendor' : 'in-house'), 'id' => $product['id']])"
                    :image="getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product')" :name="$product->translations->firstWhere('key', 'name')?->value ?? $product['name']">
            <x-slot:sub>{{ translate('sold') }}: <span class="sold-count k-num">{{ $product->total_qty_sold ?? 0 }}</span></x-slot:sub>
            <span title="{{ translate('Total_Sold_Price') }}">{{ productMoney(product: $product, amount: $product->totalSoldAmount) }}</span>
        </x-k.leader>
    @endforeach
</x-k.leaders>
