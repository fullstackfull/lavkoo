@extends('layouts.admin.app')

@section('title', translate('Product_Gallery'))

@section('content')
    @php
        use App\Services\Catalog\ProductCodeScope;
        use App\Services\Storefront\StorefrontChoice;
        use Illuminate\Support\Arr;

        // What the wall is narrowed to. Each of it can be taken off by itself, and all of it goes along to the next page.
        $asked = array_filter(request()->only(['searchValue', 'brand_id', 'category_id', 'vendor_id', 'filter_sort_by', 'filter_product_types', 'product_status', 'filter_shop_ids', 'filter_brand_ids', 'filter_category_ids', 'filter_sub_category_ids', 'filter_sub_sub_category_ids']), static fn ($value) => !in_array($value, [null, '', []], true));
        $wall = static fn (array $filters): string => route('admin.products.product-gallery', $filters);
        $without = static fn (string ...$names): array => array_diff_key($asked, array_flip($names));
        $say = static fn (string $name, array $names): string => implode(' / ', array_map(static fn ($value) => $names[$value] ?? $value, Arr::wrap(request($name))));
        $applied = array_intersect_key(array_filter([
            'searchValue' => [translate('search'), requestString('searchValue')],
            'filter_sort_by' => request('filter_sort_by') === 'latest' ? null : [translate('Sorting'), $say('filter_sort_by', ['oldest' => translate('Show_Older_First'), 'best-selling' => translate('Top_Selling_Products'), 'most-favorite' => translate('Most_Popular_Products')])],
            'filter_product_types' => [translate('product_Type'), $say('filter_product_types', ['physical' => translate('Physical'), 'digital' => translate('Digital')])],
            'filter_shop_ids' => [translate('Store'), $say('filter_shop_ids', collect($productStores)->pluck('name', 'id')->all())],
            'filter_brand_ids' => [translate('Brand'), $say('filter_brand_ids', collect($productBrands)->pluck('default_name', 'id')->all())],
        ]), $asked);
        // The market a product is priced for, where markets are told apart at all.
        $codeScope = app(ProductCodeScope::class);
        $marketOf = static fn ($product): ?string => $codeScope->enabled() ? $codeScope->countryOfProduct(product: $product) : null;
        $openCategories = array_map('strval', Arr::wrap(request('filter_category_ids', [])));
    @endphp

    <x-k.area name="shelf" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Product_Gallery')" :subtitle="translate('you_can_use_any_product_information_to_create_a_new_product.')" />

        <nav class="k-wall__kinds" aria-label="{{ translate('Category') }}">
            <a class="k-quick" @if ($openCategories === []) aria-current="true" @endif href="{{ $wall($without('filter_category_ids', 'filter_sub_category_ids', 'filter_sub_sub_category_ids')) }}">{{ translate('All') }}</a>
            @foreach (collect($productCategories)->sortByDesc(static fn ($category) => count($category->childes))->take(9) as $category)
                <a class="k-quick" @if (in_array((string) $category['id'], $openCategories, true)) aria-current="true" @endif
                   href="{{ $wall(['filter_category_ids' => [$category['id']]] + $without('filter_category_ids', 'filter_sub_category_ids', 'filter_sub_sub_category_ids')) }}">{{ $category->default_name }}</a>
            @endforeach
        </nav>

        <x-k.data-view class="k-shelf-list k-wall" :title="translate('Products')" :count="number_format($products->total())"
                       searchName="searchValue" :searchValue="requestString('searchValue')" :searchPlaceholder="translate('search_by_product_name')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="filter" data-bs-toggle="offcanvas" data-bs-target="#offcanvasProductGalleryFilter">
                    {{ translate('Filter') }}
                    @if(!empty(request('filter_sort_by')) || !empty(request('filter_product_types')) || !empty(request('product_status')) || !empty(request('filter_shop_ids')) || !empty(request('filter_brand_ids')) || !empty(request('filter_category_ids')))
                        <span class="k-count k-num">{{ count($applied) + ($openCategories === [] ? 0 : 1) }}</span>
                    @endif
                </x-k.button>
            </x-slot:actions>

            @if ($applied)
                <x-slot:filters>
                    @foreach ($applied as $name => [$label, $chosen])
                        <x-k.chip :key="$label" :without="$wall($without($name))">{{ $chosen }}</x-k.chip>
                    @endforeach
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ $wall([]) }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            <div class="k-wall__pictures">
                @foreach ($products as $product)
                    <article class="k-hung product-gallery-item" id="product-gallery-item-{{ $product->id }}">
                        <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="400" height="400" loading="lazy">
                        <button type="button" class="k-hung__open" data-bs-toggle="offcanvas" data-bs-target="#offcanvasProductGalleryDetails{{ $product['id'] }}" aria-label="{{ translate('View_Details') }}: {{ $product->nameForItsReader() }}"></button>
                        <div class="k-hung__said">
                            <h3><bdi title="{{ $product->nameForItsReader() }}">{{ $product->nameForItsReader() }}</bdi>@if ($market = $marketOf($product))<span class="k-hung__land" title="{{ StorefrontChoice::nameOf(country: $market) }}"><x-k.flag :market="$market" size="18" /><span class="visually-hidden">{{ StorefrontChoice::nameOf(country: $market) }}</span></span>@endif</h3>
                            <p>
                                <span>{{ isset($product->category) ? $product->category->default_name : translate('category_not_available') }}</span>
                                @if (!empty($product['variation']) && count(json_decode($product['variation'])) > 0)
                                    <span>{{ translate('Variation') }}: <span class="k-num">{{ count(json_decode($product['variation'])) }}</span></span>
                                @endif
                                @if ($product->product_type !== 'physical')<span>{{ translate($product->product_type) }}</span>@endif
                            </p>
                        </div>
                        <a class="k-btn k-btn--sm k-hung__use" href="{{ route('admin.products.update', ['id' => $product['id'], 'product-gallery' => 1]) }}"><x-k.icon name="copy" :size="15" /> {{ translate('use_this_product_info') }}</a>
                    </article>
                @endforeach
            </div>

            @if (count($products) <= 0)
                <x-k.empty :scene="$asked ? 'search_none' : 'shelf'" :title="translate('no_product_found')" :text="$asked ? translate('no_product_matches_the_filters_you_applied') : null">
                    @if ($asked)
                        <x-slot:action><x-k.button variant="secondary" :href="$wall([])">{{ translate('clear_all') }}</x-k.button></x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($products->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $products->firstItem() }}–{{ $products->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ number_format($products->total()) }}</span></span>
                    <div>{{ $products->appends($asked)->links() }}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    @include('admin-views.product.partials.offcanvas._product-gallery-filter-offcanvas')

    @foreach ($products as $product)
        @include('admin-views.product.partials.offcanvas._product-gallery-details-offcanvas', ['product' => $product])
    @endforeach

    <span id="get-product-gallery-route" data-action="{{ route('admin.products.product-gallery') }}"
          data-brand-id="{{ requestString('brand_id') }}" data-category-id="{{ requestString('category_id') }}"
          data-vendor-id="{{ requestString('vendor_id') }}">
    </span>
@endsection
