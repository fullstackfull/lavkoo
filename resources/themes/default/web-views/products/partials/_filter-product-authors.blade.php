@if($web_config['digital_product_setting'] && count($productAuthors) > 0)
    @php
        $__rows = [];
        foreach ($productAuthors as $productAuthor) {
            $__params = ['author_id' => $productAuthor['id'], 'product_type' => 'digital'] + array_filter(['offer_type' => $data['offer_type'] ?? '']);
            $__rows[] = [
                'id' => $productAuthor['id'],
                'name' => $productAuthor['name'],
                'count' => $productAuthor['digital_product_author_count'],
                'on' => request('author_id') != '' && request('author_id') == $productAuthor['id'],
                'href' => match (true) {
                    ($dataFrom ?? '') === 'vendors' => app(\App\Services\Storefront\ChosenFilters::class)->addressWith(request: request(), chosen: ['author_id' => $__params['author_id'], 'product_type' => 'digital']),
                    ($dataFrom ?? '') === 'shop-view' && isset($shopSlug) => route('vendor-shop', ['slug' => $shopSlug] + $__params),
                    ($dataFrom ?? '') === 'flash-deals' => route('flash-deals', ['id' => $deal['id'] ?? ($web_config['flash_deals']['id'] ?? 0)] + $__params),
                    default => route('products', $__params),
                },
            ];
        }
    @endphp
    <div class="product-type-digital-section">
        @include('web-views.products.partials._filter-names', ['title' => translate('authors_and_artists'), 'rows' => $__rows, 'search' => translate('search_by_name')])
    </div>
@endif
