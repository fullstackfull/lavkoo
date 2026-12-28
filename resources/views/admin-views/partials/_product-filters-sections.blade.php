{{-- What a list of products can be narrowed to. Every answer is a word that is pressed; `filterSection` says which questions this page asks. --}}
@php
    use App\Services\Fulfillment\ProductSource;
    use App\Services\Storefront\ProductCountry;
    use Illuminate\Support\Arr;
@endphp
@if (isset($filterSection) && in_array('sorting', $filterSection))
    <fieldset class="k-asks__part">
        <legend>{{ translate('Sorting') }}</legend>
        <div class="k-answers">
            <label class="k-answer"><input type="radio" name="filter_sort_by" id="productSortBy1" value="latest" {{ empty(request('filter_sort_by')) || request('filter_sort_by') == 'latest' ? 'checked' : '' }}><span>{{ translate('Default') }} ({{ translate('Recent_Created') }})</span></label>
            <label class="k-answer"><input type="radio" name="filter_sort_by" id="productSortBy2" value="oldest" {{ request('filter_sort_by') == 'oldest' ? 'checked' : '' }}><span>{{ translate('Show_Older_First') }}</span></label>
            <label class="k-answer"><input type="radio" name="filter_sort_by" id="productSortBy3" value="best-selling" {{ request('filter_sort_by') == 'best-selling' ? 'checked' : '' }}><span>{{ translate('Top_Selling_Products') }}</span></label>
            <label class="k-answer"><input type="radio" name="filter_sort_by" id="productSortBy4" value="most-favorite" {{ request('filter_sort_by') == 'most-favorite' ? 'checked' : '' }}><span>{{ translate('Most_Popular_Products') }}</span></label>
        </div>
    </fieldset>
@endif

@if (isset($filterSection) && in_array('product_status', $filterSection))
    <fieldset class="k-asks__part">
        <legend>{{ translate('Status') }}</legend>
        <div class="k-answers">
            <label class="k-answer"><input type="checkbox" name="product_status[]" id="productStatus1" value="1" {{ in_array('1', request('product_status', [])) ? 'checked' : '' }}><span>{{ translate('Active') }}</span></label>
            <label class="k-answer"><input type="checkbox" name="product_status[]" id="productStatus2" value="0" {{ in_array('0', request('product_status', [])) ? 'checked' : '' }}><span>{{ translate('Inactive') }}</span></label>
        </div>
    </fieldset>
@endif

@if (isset($filterSection) && in_array('product_type', $filterSection))
    <fieldset class="k-asks__part">
        <legend>{{ translate('product_Type') }}</legend>
        <div class="k-answers">
            <label class="k-answer"><input type="checkbox" name="filter_product_types[]" id="productType1" value="physical" {{ in_array('physical', request('filter_product_types', [])) ? 'checked' : '' }}><span>{{ translate('Physical') }}</span></label>
            <label class="k-answer"><input type="checkbox" name="filter_product_types[]" id="productType2" value="digital" {{ in_array('digital', request('filter_product_types', [])) ? 'checked' : '' }}><span>{{ translate('Digital') }}</span></label>
        </div>
    </fieldset>
@endif

@if (isset($filterSection) && in_array('storefront_country', $filterSection))
    <fieldset class="k-asks__part">
        <legend>{{ translate('product_country') }}</legend>
        <div class="k-answers">
            @foreach (ProductCountry::options() as $storefrontCountry)
                <label class="k-answer"><input type="checkbox" name="filter_storefront_countries[]" id="storefrontCountry{{ $storefrontCountry }}" value="{{ $storefrontCountry }}" {{ in_array($storefrontCountry, Arr::wrap(request('filter_storefront_countries')), true) ? 'checked' : '' }}><span>{{ ProductCountry::label(country: $storefrontCountry) }}</span></label>
            @endforeach
        </div>
    </fieldset>
@endif

@if (isset($filterSection) && in_array('fulfillment_source', $filterSection))
    <fieldset class="k-asks__part">
        <legend>{{ translate('fulfillment_source') }}</legend>
        <div class="k-answers">
            @foreach (ProductSource::options() as $fulfillmentSource)
                <label class="k-answer"><input type="checkbox" name="filter_fulfillment_sources[]" id="fulfillmentSource{{ $fulfillmentSource }}" value="{{ $fulfillmentSource }}" {{ in_array($fulfillmentSource, Arr::wrap(request('filter_fulfillment_sources')), true) ? 'checked' : '' }}><span>{{ ProductSource::label(source: $fulfillmentSource) }}</span></label>
            @endforeach
        </div>
    </fieldset>
@endif

@if (isset($filterSection) && in_array('store', $filterSection) && isset($productStores) && count($productStores) > 0)
    <fieldset class="k-asks__part">
        <legend>{{ translate('Store') }}</legend>
        <div class="k-answers" id="load-more-filter-stores-view">
            @foreach ($productStores as $productStore)
                <label class="k-answer"><input type="checkbox" name="filter_shop_ids[]" id="productStoreId{{ $productStore['id'] }}" value="{{ $productStore['id'] }}" {{ in_array($productStore['id'], request('filter_shop_ids', [])) ? 'checked' : '' }}><span>{{ $productStore['name'] }}</span></label>
            @endforeach
        </div>
        @if ($productStores->total() > $productStores->perPage())
            <div class="load-more-product-stores-container">
                <div class="load-more-product-stores-spinner d-none"><x-k.waiting /></div>
                <button type="button" class="k-btn k-btn--ghost k-btn--sm load-more-product-stores" data-route="{{ route('admin.vendors.load-more-stores') }}">{{ translate('See_More') }}</button>
            </div>
        @endif
    </fieldset>
@endif

@if (isset($filterSection) && in_array('brand', $filterSection) && isset($productBrands) && count($productBrands) > 0)
    <fieldset class="k-asks__part">
        <legend>{{ translate('Brand') }}</legend>
        <div class="k-answers" id="load-more-filter-brands-view">
            @foreach (collect($productBrands)->take(8) as $productBrand)
                <label class="k-answer"><input type="checkbox" name="filter_brand_ids[]" id="productBrandId{{ $productBrand['id'] }}" value="{{ $productBrand['id'] }}" {{ in_array($productBrand['id'], request('filter_brand_ids', [])) ? 'checked' : '' }}><span>{{ $productBrand['defaultname'] }}</span></label>
            @endforeach
            <input type="hidden" name="filter_brand_old_ids" value="{{ json_encode(request('filter_brand_ids', [])) }}">
        </div>
        @if (count($productBrands) > 8)
            <div class="load-more-product-brands-container">
                <div class="load-more-product-brands-spinner d-none"><x-k.waiting /></div>
                <button type="button" class="k-btn k-btn--ghost k-btn--sm load-more-product-brands" data-route="{{ route('admin.brand.load-more-brands') }}">{{ translate('See_More') }}</button>
            </div>
        @endif
    </fieldset>
@endif

@if (isset($filterSection) && in_array('category', $filterSection) && isset($productCategories) && count($productCategories) > 0)
    <fieldset class="k-asks__part">
        <legend>{{ translate('Category') }}</legend>
        <ul class="k-tree category-collapse-wrap">
            @foreach ($productCategories as $productCategory)
                <li>
                    <div class="k-tree__row category-header {{ in_array($productCategory['id'], request('filter_category_ids', [])) ? 'active' : '' }}">
                        <input type="checkbox" id="filter-category-id-{{ $productCategory['id'] }}" name="filter_category_ids[]" value="{{ $productCategory['id'] }}" {{ in_array($productCategory['id'], request('filter_category_ids', [])) ? 'checked' : '' }}>
                        <label for="filter-category-id-{{ $productCategory['id'] }}">{{ $productCategory['defaultname'] }}</label>
                        @if (!empty($productCategory['childes']) && count($productCategory['childes']) > 0)
                            <label for="filter-category-id-{{ $productCategory['id'] }}" class="arrow-icon"><x-k.icon name="chevron-end" :size="16" :directional="true" /></label>
                        @endif
                    </div>
                    @if (!empty($productCategory['childes']) && count($productCategory['childes']) > 0)
                        <ul class="category-has-item" {!! in_array($productCategory['id'], request('filter_category_ids', [])) ? 'style="display: block"' : '' !!}>
                            @foreach ($productCategory['childes'] as $productSubCategory)
                                <li>
                                    <div class="k-tree__row category-header {{ in_array($productSubCategory['id'], request('filter_sub_category_ids', [])) ? 'active' : '' }}">
                                        <input type="checkbox" id="filter-category-id-{{ $productSubCategory['id'] }}" name="filter_sub_category_ids[]" value="{{ $productSubCategory['id'] }}" {{ in_array($productSubCategory['id'], request('filter_sub_category_ids', [])) ? 'checked' : '' }}>
                                        <label for="filter-category-id-{{ $productSubCategory['id'] }}">{{ $productSubCategory['defaultname'] }}</label>
                                        @if (!empty($productSubCategory['childes']) && count($productSubCategory['childes']) > 0)
                                            <label for="filter-category-id-{{ $productSubCategory['id'] }}" class="arrow-icon"><x-k.icon name="chevron-end" :size="16" :directional="true" /></label>
                                        @endif
                                    </div>
                                    @if (!empty($productSubCategory['childes']) && count($productSubCategory['childes']) > 0)
                                        <ul class="category-has-sub" {!! in_array($productSubCategory['id'], request('filter_sub_category_ids', [])) ? 'style="display: block"' : '' !!}>
                                            @foreach ($productSubCategory['childes'] as $productSubSubCategory)
                                                <li>
                                                    <div class="k-tree__row">
                                                        <input type="checkbox" id="filter-category-id-{{ $productSubSubCategory['id'] }}" name="filter_sub_sub_category_ids[]" value="{{ $productSubSubCategory['id'] }}" {{ in_array($productSubSubCategory['id'], request('filter_sub_sub_category_ids', [])) ? 'checked' : '' }}>
                                                        <label for="filter-category-id-{{ $productSubSubCategory['id'] }}">{{ $productSubSubCategory['defaultname'] }}</label>
                                                    </div>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    </fieldset>
@endif
