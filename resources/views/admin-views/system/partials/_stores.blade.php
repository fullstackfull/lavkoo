<x-k.leaders data-of="stores-loved" :title="translate('Most_Popular_Stores')" :all="route('admin.vendors.vendor-list', ['sort_by' => 'most-favorite'])"
             :empty="$topVendorListByWishlist && count($topVendorListByWishlist) > 0 ? null : translate('No_stores_available')">
    @foreach($topVendorListByWishlist ?? [] as $vendorItem)
        @continue(!isset($vendorItem?->shop))
        <x-k.leader :href="route('admin.vendors.view', $vendorItem['id'])" :round="true"
                    :image="getStorageImages(path: $vendorItem?->shop?->image_full_url, type: 'backend-basic')"
                    :name="$vendorItem?->shop?->name ?? translate('not_exist')">
            {{ $vendorItem['wishlist_count'] ?? 0 }} <span class="k-leader__heart" role="img" aria-label="{{ translate('wishlist') }}">♥</span>
        </x-k.leader>
    @endforeach
</x-k.leaders>
<x-k.leaders data-of="stores-sold" :title="translate('top_selling_stores')" :all="route('admin.vendors.vendor-list', ['sort_by' => 'orders_count'])"
             :empty="$topVendorByEarning && count($topVendorByEarning) > 0 ? null : translate('No_stores_available')">
    @foreach($topVendorByEarning ?? [] as $vendor)
        @continue(!isset($vendor->seller->shop))
        <x-k.leader :href="route('admin.vendors.view', $vendor['seller_id'])" :round="true"
                    :image="getStorageImages(path: $vendor->seller->shop->image_full_url, type: 'backend-basic')"
                    :name="$vendor->seller->shop['name'] ?? translate('not_exist')">
            <x-slot:sub>{{ countOf(of: 'order', count: $vendor['orders_count']) }}</x-slot:sub>
            {{ $topVendorMoney[$vendor['seller_id']]->isTheStoresOwn() ? setCurrencySymbol(amount: currencyConverter(amount: $vendor['total_earning'])) : $topVendorMoney[$vendor['seller_id']]->written(amount: $vendor['total_earning']) }}
        </x-k.leader>
    @endforeach
</x-k.leaders>
