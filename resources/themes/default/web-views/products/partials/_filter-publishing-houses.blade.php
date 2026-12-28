@if($web_config['digital_product_setting'] && count($productPublishingHouses) > 0)
    @php
        $__rows = [];
        foreach ($productPublishingHouses as $publishingHouseItem) {
            $__params = ['publishing_house_id' => $publishingHouseItem['id'], 'product_type' => 'digital'] + array_filter(['offer_type' => $data['offer_type'] ?? '']);
            $__rows[] = [
                'id' => $publishingHouseItem['id'],
                'name' => $publishingHouseItem['name'],
                'count' => $publishingHouseItem['publishing_house_products_count'],
                'on' => request('publishing_house_id') != '' && request('publishing_house_id') == $publishingHouseItem['id'],
                'href' => match (true) {
                    ($dataFrom ?? '') === 'vendors' => app(\App\Services\Storefront\ChosenFilters::class)->addressWith(request: request(), chosen: ['publishing_house_id' => $__params['publishing_house_id'], 'product_type' => 'digital']),
                    ($dataFrom ?? '') === 'shop-view' && isset($shopSlug) => route('vendor-shop', ['slug' => $shopSlug] + $__params),
                    ($dataFrom ?? '') === 'flash-deals' => route('flash-deals', ['id' => $deal['id'] ?? ($web_config['flash_deals']['id'] ?? 0)] + $__params),
                    default => route('products', $__params),
                },
            ];
        }
    @endphp
    <div class="product-type-digital-section">
        @include('web-views.products.partials._filter-names', ['title' => translate('Publishing_House'), 'rows' => $__rows, 'search' => translate('search_by_name')])
    </div>
@endif
