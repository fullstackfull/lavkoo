@extends('layouts.vendor.app')

@section('title', translate('Product_Gallery'))

@section('content')
    @php
        use Illuminate\Support\Arr;

        // What the wall is narrowed to. Each of it can be taken off by itself, and all of it goes along to the next page.
        $asked = array_filter(request()->only(['searchValue', 'filter_sort_by', 'filter_product_types', 'product_status', 'filter_shop_ids', 'filter_brand_ids', 'filter_category_ids', 'filter_sub_category_ids', 'filter_sub_sub_category_ids']), static fn ($value) => !in_array($value, [null, '', []], true));
        $wall = static fn (array $filters): string => route('vendor.products.product-gallery', $filters);
        $without = static fn (string ...$names): array => array_diff_key($asked, array_flip($names));
        $say = static fn (string $name, array $names): string => implode(' / ', array_map(static fn ($value) => $names[$value] ?? $value, Arr::wrap(request($name))));
        $applied = array_intersect_key(array_filter([
            'searchValue' => [translate('search'), requestString('searchValue'), ['searchValue']],
            'filter_sort_by' => request('filter_sort_by') === 'latest' ? null : [translate('Sorting'), $say('filter_sort_by', ['oldest' => translate('Show_Older_First'), 'best-selling' => translate('Top_Selling_Products'), 'most-favorite' => translate('Most_Popular_Products')]), ['filter_sort_by']],
            'filter_product_types' => [translate('product_Type'), $say('filter_product_types', ['physical' => translate('Physical'), 'digital' => translate('Digital')]), ['filter_product_types']],
            'filter_brand_ids' => [translate('Brand'), $say('filter_brand_ids', $brands->pluck('default_name', 'id')->all()), ['filter_brand_ids']],
            'filter_category_ids' => [translate('Category'), $say('filter_category_ids', $categories->pluck('default_name', 'id')->all()), ['filter_category_ids', 'filter_sub_category_ids', 'filter_sub_sub_category_ids']],
        ]), $asked);
    @endphp

    <x-k.area name="shelf" script />
    <x-k.area name="shop-goods" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('product_gallery')" :subtitle="translate('start_a_new_product_from_one_you_already_have')" />

        <x-k.data-view class="k-shelf-list" :title="translate('Products')" :count="number_format($products->total())"
                       searchName="searchValue" :searchValue="requestString('searchValue')" :searchPlaceholder="translate('search_by_product_name')">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="filter" data-toggle="offcanvas" data-target="#offcanvasProductGalleryFilter">
                    {{ translate('Filter') }}
                    @if ($chosen = array_diff_key($applied, ['searchValue' => true]))<span class="k-count k-num">{{ count($chosen) }}</span>@endif
                </x-k.button>
            </x-slot:actions>

            @if ($applied)
                <x-slot:filters>
                    @foreach ($applied as [$label, $chosen, $names])
                        <x-k.chip :key="$label" :without="$wall($without(...$names))">{{ $chosen }}</x-k.chip>
                    @endforeach
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ $wall([]) }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            {{-- One wall of niches, a product standing in each of them: the niche is opened to read it, and the one thing done with it is to make another like it. --}}
            @if (count($products) > 0)
                <div class="k-niches">
                    @foreach ($products as $product)
                        @php($kinds = json_decode($product['variation'] ?? '[]', true) ?: [])
                        <article class="k-niche" id="product-gallery-item-{{ $product->id }}">
                            <button type="button" class="k-niche__open" data-toggle="offcanvas" data-target="#offcanvasProductGalleryDetails{{$product->id}}" aria-label="{{ translate('View_Details') }}: {{ $product->nameForItsReader() }}">
                                <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="220" height="250" loading="lazy">
                            </button>
                            <h3 dir="auto" title="{{ $product->nameForItsReader() }}">{{ $product->nameForItsReader() }}</h3>
                            <p>
                                <span>{{ isset($product->category) ? $product->category->default_name : translate('category_not_found') }}</span>
                                @if ($kinds)<span>{{ translate('variations') }}: <span class="k-num">{{ count($kinds) }}</span></span>@endif
                                @if ($product->product_type !== 'physical')<span>{{ translate($product->product_type) }}</span>@endif
                            </p>
                            <a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('vendor.products.update', ['id' => $product['id'], 'product-gallery' => 1]) }}" aria-label="{{ translate('make_one_like_it') }}: {{ $product->nameForItsReader() }}"><x-k.icon name="copy" :size="15" /> {{ translate('make_one_like_it') }}</a>
                        </article>
                    @endforeach
                </div>
            @else
                <x-k.empty :scene="$asked ? 'search_none' : 'shelf'" :title="translate('no_product_found')" :text="$asked ? translate('no_product_matches_the_filters_you_applied') : null">
                    @if ($asked)
                        <x-slot:action><x-k.button variant="secondary" :href="$wall([])">{{ translate('clear_all') }}</x-k.button></x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($products->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $products->firstItem() }}–{{ $products->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ number_format($products->total()) }}</span></span>
                    <div>{!! $products->appends($asked)->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>
    <span id="get-product-gallery-route" data-action="{{ route('vendor.products.product-gallery') }}" data-brand-id="{{ requestString('brand_id') }}" data-category-id="{{ requestString('category_id') }}" data-vendor-id="{{ requestString('vendor_id') }}"></span>

    @include('vendor-views.product.partials.offcanvas._product-gallery-filter-offcanvas')
    @foreach ($products as $product)
        @include('vendor-views.product.partials.offcanvas._product-gallery-details-offcanvas', ['product' => $product])
    @endforeach
@endsection
