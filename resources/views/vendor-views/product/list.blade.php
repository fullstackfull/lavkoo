@extends('layouts.vendor.app')

@php
    $title = match ($type) {
        'new-request' => translate('new_product_request'),
        'approved' => translate('approved_product_list'),
        'denied' => translate('denied_product_request'),
        default => translate('product_list'),
    };
@endphp

@section('title', $title)

@section('content')
    @php
        use App\Services\Catalog\ShopWindow;
        use Illuminate\Support\Arr;

        $atWindow = ShopWindow::asked(state: request('stands'));

        // What the window, the export and the pages have to carry, so that each of them shows the rows this list is narrowed to.
        $asked = array_filter([
            'stands' => $atWindow,
            'searchValue' => requestString('searchValue'),
            'filter_sort_by' => $sorting->isAsked() ? null : request('filter_sort_by'),
            'filter_product_types' => request('filter_product_types'),
            'product_status' => request('product_status'),
            'filter_brand_ids' => request('filter_brand_ids'),
            'filter_category_ids' => request('filter_category_ids'),
            'filter_sub_category_ids' => request('filter_sub_category_ids'),
            'filter_sub_sub_category_ids' => request('filter_sub_sub_category_ids'),
        ], static fn ($value) => !in_array($value, [null, '', []], true));
        $list = static fn (array $filters): string => route('vendor.products.list', ['type' => isset($filters['stands']) ? 'all' : $type] + $filters + (isset($filters['filter_sort_by']) ? [] : $sorting->inTheAddress()));
        $without = static fn (string ...$names): array => array_diff_key($asked, array_flip($names));

        // What is asked for most stands open, one press each; the rest is behind the button.
        $quick = [
            [translate('best_selling'), ['filter_sort_by' => 'best-selling']],
            [translate('Most_Popular_Products'), ['filter_sort_by' => 'most-favorite']],
            [translate('Digital'), ['filter_product_types' => ['digital']]],
        ];
        $isAsked = static fn (array $wanted): bool => array_intersect_key($asked, $wanted) == $wanted;
        $openlyAsked = array_merge(...array_column(array_filter($quick, static fn (array $one): bool => $isAsked($one[1])), 1));

        $say = static fn (string $name, array $names): string => implode(' / ', array_map(static fn ($value) => $names[$value] ?? $value, Arr::wrap(request($name))));
        $applied = array_diff_key(array_intersect_key(array_filter([
            'searchValue' => [translate('search'), requestString('searchValue')],
            'filter_sort_by' => request('filter_sort_by') === 'latest' ? null : [translate('Sorting'), $say('filter_sort_by', ['oldest' => translate('Show_Older_First')])],
            'filter_product_types' => [translate('product_Type'), $say('filter_product_types', ['physical' => translate('Physical'), 'digital' => translate('Digital')])],
            'product_status' => [translate('Status'), $say('product_status', ['1' => translate('Active'), '0' => translate('Inactive')])],
            'filter_brand_ids' => [translate('Brand'), $say('filter_brand_ids', collect($brands)->pluck('defaultname', 'id')->all())],
            'filter_category_ids' => [translate('Category'), $say('filter_category_ids', collect($categories)->pluck('defaultname', 'id')->all())],
        ]), $asked), $openlyAsked);
    @endphp

    <x-k.area name="shelf" />
    <x-k.area name="shop-goods" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$title">
            <x-slot:actions>
                @if($type != 'new-request' )
                    <x-k.button variant="primary" icon="plus" :href="route('vendor.products.add')">{{ translate('add_new_product') }}</x-k.button>
                @endif
                <x-k.button variant="secondary" icon="download" :href="route('vendor.products.export-excel', ['type' => $type] + $asked + $sorting->inTheAddress())">{{ translate('export') }}</x-k.button>
            </x-slot:actions>
        </x-k.page-header>

        @include('vendor-views.product.partials.list._window')

        <x-k.data-view class="k-shelf-list" :title="translate('products')" :count="number_format($products->total())" :order="$sorting" :names="['stock' => translate('stock')]"
                       searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_Product_Name')">
            <x-slot:quick>
                @foreach ($quick as [$label, $wanted])
                    <a class="k-quick" @if ($isAsked($wanted)) aria-current="true" @endif href="{{ $list($without(...array_keys($wanted)) + ($isAsked($wanted) ? [] : $wanted)) }}">{{ $label }}</a>
                @endforeach
            </x-slot:quick>

            <x-slot:actions>
                <x-k.button variant="secondary" icon="filter" data-toggle="offcanvas" data-target="#offcanvasProductFilter">
                    {{ translate('Filter') }}
                    @if ($applied)<span class="k-count k-num">{{ count($applied) }}</span>@endif
                </x-k.button>
            </x-slot:actions>

            @if ($applied)
                <x-slot:filters>
                    @foreach ($applied as $name => [$label, $says])
                        <x-k.chip :key="$label" :without="$list($without($name, ...($name === 'filter_category_ids' ? ['filter_sub_category_ids', 'filter_sub_sub_category_ids'] : [])))">{{ $says }}</x-k.chip>
                    @endforeach
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ $list([]) }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            <table class="k-table k-table--folds k-wares k-mine">
                <thead>
                <tr>
                    <th class="k-cell--grows">{{ translate('product_name') }}</th>
                    <th class="k-table__num">{{ translate('unit_price') }}</th>
                    <x-k.sort :order="$sorting" by="stock" class="k-cell--stock">{{ translate('stock') }}</x-k.sort>
                    @if ($productWiseTax)
                        <th class="k-cell--tax">{{ translate('Vat/Tax') }}</th>
                    @endif
                    @if($type != 'new-request' )
                        <th class="k-cell--switch">{{ translate('on_sale_in_your_shop') }}</th>
                    @endif
                    <th class="k-cell--do"><span class="visually-hidden">{{ translate('action') }}</span></th>
                </tr>
                </thead>
                <tbody data-k-rows>
                @foreach($products as $product)
                    @include('vendor-views.product.partials.list._row')
                @endforeach
                </tbody>
            </table>

            @if(count($products)==0)
                @php
                    $isSearched = $asked !== [];
                    [$scene, $said, $text] = match (true) {
                        $isSearched => ['search_none', translate('no_product_found'), translate('no_product_matches_the_filters_you_applied')],
                        $type === 'new-request' => ['parcel', translate('nothing_waits_for_the_platform'), translate('a_new_product_stands_here_until_the_platform_has_looked_at_it')],
                        $type === 'denied' => ['rings_link', translate('nothing_was_sent_back_to_you'), translate('what_the_platform_does_not_let_through_comes_here_with_its_reason')],
                        default => ['shelf', translate('the_window_of_your_shop_is_empty'), translate('add_your_first_product_to_see_it_here')],
                    };
                @endphp
                <x-k.empty :scene="$scene" :title="$said" :text="$text">
                    <x-slot:action>
                        @if ($isSearched)
                            <x-k.button variant="secondary" :href="$list([])">{{ translate('clear_all') }}</x-k.button>
                        @elseif($type != 'new-request')
                            <x-k.button variant="primary" icon="plus" :href="route('vendor.products.add')">{{ translate('add_new_product') }}</x-k.button>
                        @endif
                    </x-slot:action>
                </x-k.empty>
            @endif

            @if ($products->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">
                        {{ translate('showing') }}
                        <span class="k-num">{{ $products->firstItem() }}–{{ $products->lastItem() }}</span>
                        {{ translate('of') }} <span class="k-num">{{ number_format($products->total()) }}</span>
                    </span>
                    <div>{!! $products->appends($asked + $sorting->inTheAddress())->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    @include('vendor-views.product.partials.offcanvas._filter-offcanvas')
    <span id="message-select-word" data-text="{{ translate('select') }}"></span>
@endsection
