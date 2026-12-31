@use('App\Services\Theme\SectionDataResolver')
{{-- The home of the app as it opens in this shop: its mark, its departments and what it sells today, with today's prices of this market. It is a picture for the eye only; everything
     on it stands on the page itself, so it is said to nobody and led to by nothing. --}}
@php
    $__finder = app(SectionDataResolver::class);
    $__departments = $__finder->categories(limit: 4);
    $__sold = $__finder->products(['source' => 'latest', 'limit' => 4])->take(3);
@endphp
<div class="ml-phone" aria-hidden="true" inert>
    <div class="ml-phone__screen">
        <div class="ml-phone__night">
            <div class="ml-phone__bar"><img src="{{ getStorageImages(path: $web_config['footer_logo'] ?? null, type: 'own-logo-on-dark') }}" alt="" width="92" height="34" loading="lazy"><span><x-lk.icon name="bell" size="15" /><x-lk.icon name="user" size="15" /></span></div>
            <div class="ml-phone__find"><x-lk.icon name="search" size="14" />{{ translate('search') }}</div>
            <x-lk.scene name="gift" height="116" />
        </div>
        <div class="ml-phone__departments">
            @foreach ($__departments as $department)
                <span><x-lk.arch :src="getStorageImages(path: $department->icon_full_url, type: 'category')" :width="64" :height="80" /><small>{{ $department->name }}</small></span>
            @endforeach
        </div>
        <div class="ml-phone__sold">
            @foreach ($__sold as $product)
                <span><img {{ sizedPicture(getStorageImages(path: $product->thumbnail_full_url, type: 'product'), sizes: '130px') }} alt="" width="130" height="130" loading="lazy"><small>{{ Str::limit($product->name, 26) }}</small><x-lk.price :now="getProductPriceByType(product: $product, type: 'discounted_unit_price', result: 'string')" size="small" /></span>
            @endforeach
        </div>
        <div class="ml-phone__foot">@foreach (['home', 'grid', 'search', 'heart', 'cart'] as $place)<i><x-lk.icon :name="$place" size="16" /></i>@endforeach</div>
    </div>
</div>
