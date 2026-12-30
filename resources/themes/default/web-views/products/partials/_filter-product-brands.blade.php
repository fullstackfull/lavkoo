@if($web_config['brand_setting'] && count($productBrands) > 0)
    @php
        $__ofABrand = !empty($brandPageHeader['brand']);
        // How many a brand has is said of the whole shop, so it is written only where the whole shop is what stands here.
        $__wholeShop = in_array($dataFrom ?? '', ['', 'default', 'shop-view', 'latest'], true) && !request()->hasAny(['name', 'category_id', 'sub_category_id', 'sub_sub_category_id', 'product_name', 'min_price', 'max_price']);
        $__chosen = array_map('intval', array_filter((array) request('brand_ids', []), 'is_numeric'));
        $__rows = [];
        foreach ($productBrands as $brand) {
            $__rows[] = [
                'id' => $brand['id'],
                'name' => $brand['name'],
                'count' => $__wholeShop ? $brand['brand_products_count'] : null,
                'on' => in_array((int) $brand['id'], $__chosen, true) || (int) request('brand_id') === (int) $brand['id'],
                'href' => match (true) {
                    ($dataFrom ?? '') === 'vendors' => app(\App\Services\Storefront\ChosenFilters::class)->addressWith(request: request(), chosen: ['brand_id' => $brand['id']]),
                    ($dataFrom ?? '') === 'shop-view' && isset($shopSlug) => route('vendor-shop', ['slug' => $shopSlug, 'brand_ids' => [$brand['id']]] + array_filter(['offer_type' => $data['offer_type'] ?? ''])),
                    ($dataFrom ?? '') === 'flash-deals' => route('flash-deals', ['id' => $deal['id'] ?? ($web_config['flash_deals']['id'] ?? 0), 'brand_ids' => [$brand['id']]]),
                    default => route('brand-products', ['slug' => $brand->wordInItsAddress()] + array_filter(['offer_type' => $data['offer_type'] ?? ''])),
                },
            ];
        }
    @endphp
    <div class="product-type-physical-section">
        @include('web-views.products.partials._filter-names', ['title' => translate('brands'), 'rows' => $__rows, 'key' => $__ofABrand || ($dataFrom ?? '') === 'vendors' ? null : 'brand_ids', 'search' => translate('search_by_brands')])
    </div>
@endif
