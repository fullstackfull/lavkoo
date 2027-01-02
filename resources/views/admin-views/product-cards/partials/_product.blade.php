{{-- One of two products that are looked at side by side. Expects $product, $panel, $isOther. --}}
@php($isTheShops = $product->added_by !== 'seller')
<div class="k-twin">
    <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="84" height="100" loading="lazy">
    <div>
        <h3><a href="{{ route('admin.products.view', ['addedBy' => $isTheShops ? 'in-house' : 'vendor', 'id' => $product->id]) }}" dir="auto">{{ $product->nameForItsReader() }}</a></h3>
        <x-k.facts lines :items="[
            [translate('seller'), $isTheShops ? getInHouseShopConfig(key: 'name') : $product->seller?->shop?->name],
            [translate('price'), $panel->money(amount: $product->unit_price, country: $product->storefront_country)],
            [translate('brand'), $product->brand?->name ?? translate('none')],
            [translate('category'), $product->category?->name],
            [translate('barcode'), $product->barcode ?: translate('none')],
        ]" />
    </div>
</div>
