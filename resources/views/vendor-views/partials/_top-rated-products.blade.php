<x-k.leaders :title="translate('Most_Rated_Products')" :all="route('vendor.products.list', ['type' => 'all', 'filter_sort_by' => 'most-favorite'])"
             :empty="$topRatedProducts && count($topRatedProducts) > 0 ? null : translate('No_Product_Available')">
    @foreach($topRatedProducts ?? [] as $product)
        @continue(!isset($product['id']))
        <x-k.leader :href="route('vendor.products.view', [$product['id']])"
                    :image="getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product')" :name="$product['name'] ?? translate('not_exist')">
            <x-slot:sub>{{ $product['reviews_count'] }} {{ translate('reviews') }}</x-slot:sub>
            {{ round($product['ratings_average'], 2) }} <span class="k-leader__star" aria-hidden="true">★</span>
        </x-k.leader>
    @endforeach
</x-k.leaders>
