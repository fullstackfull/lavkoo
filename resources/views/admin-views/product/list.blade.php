@extends('layouts.admin.app')

@section('title', translate('product_List'))

@section('content')
    @php
        use App\Services\Catalog\ProductsAsked;
        use App\Services\Catalog\ProductShelf;
        use App\Services\Fulfillment\ProductSource;
        use App\Services\Storefront\ProductCountry;
        use Illuminate\Support\Arr;

        $isInHouse = $type == 'in_house';
        $tracksCountry = ProductCountry::isTracked();
        $tracksSource = ProductSource::isTracked();
        $title = $isInHouse ? translate('in_House_Product_List') : translate('vendor_Product_List');
        $atShelf = ProductShelf::asked(state: request('shelf'));

        // Everything the shelf, the export and the pages have to carry, so that each of them shows the rows this list is narrowed to.
        $currentFilters = array_filter([
            'request_status'       => request('request_status'),
            'searchValue'          => requestString('searchValue'),
            'seller_id'            => request('seller_id'),
            'shelf'                => $atShelf,
            'filter_sort_by'       => $sorting->isAsked() ? null : request('filter_sort_by'),
            'filter_product_types' => request('filter_product_types'),
            'product_status'       => request('product_status'),
            'filter_shop_ids'      => request('filter_shop_ids'),
            'filter_brand_ids'     => request('filter_brand_ids'),
            'filter_category_ids'  => request('filter_category_ids'),
            'filter_sub_category_ids'     => request('filter_sub_category_ids'),
            'filter_sub_sub_category_ids' => request('filter_sub_sub_category_ids'),
        ] + ($tracksCountry ? ['filter_storefront_countries' => request('filter_storefront_countries')] : [])
          + ($tracksSource ? ['filter_fulfillment_sources' => request('filter_fulfillment_sources')] : []), static fn ($value) => !in_array($value, [null, '', []], true));

        // The list itself, before anything was asked of it: whose goods, and for the goods of the shops which of the three piles.
        $ofThisList = ['type' => request('type')] + array_intersect_key($currentFilters, array_flip(['request_status', 'seller_id']));
        $list = static fn (array $filters): string => route('admin.products.list', $ofThisList + $filters + (isset($filters['filter_sort_by']) ? [] : $sorting->inTheAddress()));
        $without = static fn (string ...$names): array => array_diff_key($currentFilters, array_flip($names));

        // What is asked for most stands open, one press each; the rest is behind the button.
        $quick = [
            [translate('best_selling'), ['filter_sort_by' => 'best-selling']],
            [translate('Most_Popular_Products'), ['filter_sort_by' => 'most-favorite']],
            [translate('Digital'), ['filter_product_types' => ['digital']]],
        ];
        $isAsked = static fn (array $wanted): bool => array_intersect_key($currentFilters, $wanted) == $wanted;
        $openlyAsked = array_merge(...array_column(array_filter($quick, static fn (array $one): bool => $isAsked($one[1])), 1));

        $say = static fn (string $asked, array $names): string => implode(' / ', array_map(static fn ($value) => $names[$value] ?? $value, Arr::wrap(request($asked))));
        $applied = array_filter([
            'searchValue' => [translate('search'), requestString('searchValue')],
            'filter_sort_by' => request('filter_sort_by') === 'latest' ? null : [translate('Sorting'), $say('filter_sort_by', ['oldest' => translate('Show_Older_First')])],
            'filter_product_types' => [translate('product_Type'), $say('filter_product_types', ['physical' => translate('Physical'), 'digital' => translate('Digital')])],
            'product_status' => [translate('Status'), $say('product_status', ['1' => translate('Active'), '0' => translate('Inactive')])],
            'filter_brand_ids' => [translate('Brand'), $say('filter_brand_ids', collect($brands)->pluck('defaultname', 'id')->all())],
            'filter_category_ids' => [translate('Category'), $say('filter_category_ids', collect($categories)->pluck('defaultname', 'id')->all())],
            'filter_storefront_countries' => $tracksCountry ? [translate('product_country'), implode(' / ', array_map(static fn ($country) => ProductCountry::label(country: (string) $country), Arr::wrap(request('filter_storefront_countries'))))] : null,
            'filter_fulfillment_sources' => $tracksSource ? [translate('fulfillment_source'), implode(' / ', array_map(static fn ($source) => ProductSource::label(source: (string) $source), Arr::wrap(request('filter_fulfillment_sources'))))] : null,
        ]);
        $applied = array_diff_key(array_intersect_key($applied, $currentFilters), $openlyAsked);
        $changeable = Arr::only($currentFilters, ProductsAsked::NAMES);
        $hasFilters = array_diff_key($currentFilters, $ofThisList) !== [];

        // A vendor product awaiting approval, or denied, cannot be published or
        // featured — the same rule the endpoints enforce.
        $awaitingApproval = request()->has('request_status') && (request('request_status') === '0' || request('request_status') === '2');
        $title = $isInHouse || !$awaitingApproval ? $title : (request('request_status') === '0' ? translate('new_Products_Requests') : translate('denied_Products'));
    @endphp

    <x-k.area name="shelf" />
    <div class="content container-fluid">
        <x-k.page-header :title="$title">
            <x-slot:actions>
                <x-k.button variant="secondary" icon="download"
                            :href="route('admin.products.export-excel', ['type' => request('type')] + $currentFilters + $sorting->inTheAddress())">
                    {{ translate('export') }}
                </x-k.button>
                <x-k.button variant="ghost" icon="trash" :href="route('admin.products.archive.index')">{{ translate('deleted_products') }}</x-k.button>
                @if ($isInHouse)
                    <x-k.button variant="secondary" icon="tag" :href="route('admin.products.in-bulk.create', $changeable)">{{ translate('change_many_at_once') }}</x-k.button>
                    <x-k.button variant="primary" icon="plus" :href="route('admin.products.add')">
                        {{ translate('Add_New_Product') }}
                    </x-k.button>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @if (!$isInHouse)
            <x-k.way :label="$title">
                @foreach ([1 => translate('approved_Products'), 0 => translate('new_Products_Requests'), 2 => translate('denied_Products')] as $answer => $name)
                    <x-k.way-to :href="route('admin.products.list', ['type' => request('type'), 'request_status' => $answer] + array_intersect_key($currentFilters, ['seller_id' => 1]))" :open="request('request_status') === (string) $answer">{{ $name }} <span class="k-num">{{ number_format($requests[$answer] ?? 0) }}</span></x-k.way-to>
                @endforeach
            </x-k.way>
        @endif

        @if (!$awaitingApproval)
            @include('admin-views.product.partials.list._shelf')
        @endif

        <x-k.data-view class="k-shelf-list" :title="translate('product_List')" :count="number_format($products->total())" :selectable="!$awaitingApproval" :order="$sorting" :names="['stock' => translate('stock')]"
                       searchName="searchValue" :searchValue="requestString('searchValue')"
                       :searchPlaceholder="translate('search_by_Product_Name')">

            <x-slot:quick>
                @foreach ($quick as [$label, $wanted])
                    @php $isOn = $isAsked($wanted); @endphp
                    <a class="k-quick" @if ($isOn) aria-current="true" @endif href="{{ $list($without(...array_keys($wanted)) + ($isOn ? [] : $wanted)) }}">{{ $label }}</a>
                @endforeach
            </x-slot:quick>

            <x-slot:actions>
                <x-k.button variant="secondary" icon="filter" data-bs-toggle="offcanvas" data-bs-target="#offcanvasProductFilter">
                    {{ translate('Filter') }}
                    @if ($applied)<span class="k-count k-num">{{ count($applied) }}</span>@endif
                </x-k.button>
            </x-slot:actions>

            @if ($applied)
                <x-slot:filters>
                    @foreach ($applied as $name => [$label, $asked])
                        <x-k.chip :key="$label" :without="$list($without($name, ...($name === 'filter_category_ids' ? ['filter_sub_category_ids', 'filter_sub_sub_category_ids'] : [])))">{{ $asked }}</x-k.chip>
                    @endforeach
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ $list([]) }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            @unless ($awaitingApproval)
                <x-slot:bulk>
                    <x-k.button variant="secondary" size="sm" icon="check" data-k-bulk-action="publish" data-k-sure="{{ translate('press_again_to_confirm') }}"><span>{{ translate('publish') }}</span></x-k.button>
                    <x-k.button variant="secondary" size="sm" icon="eye-off" data-k-bulk-action="unpublish" data-k-sure="{{ translate('press_again_to_confirm') }}"><span>{{ translate('unpublish') }}</span></x-k.button>
                    <x-k.button variant="secondary" size="sm" icon="star" data-k-bulk-action="feature" data-k-sure="{{ translate('press_again_to_confirm') }}"><span>{{ translate('toggle_featured') }}</span></x-k.button>
                    @if ($isInHouse)
                        <x-k.button variant="secondary" size="sm" icon="tag" data-k-chosen-go="{{ route('admin.products.in-bulk.create') }}"><span>{{ translate('prices_and_stock') }}</span></x-k.button>
                    @endif
                </x-slot:bulk>
            @endunless

            @if ($awaitingApproval)
                <ul class="k-askeds">
                    @foreach ($products as $product)
                        @include('admin-views.product.partials.list._paper')
                    @endforeach
                </ul>
            @else
                <table class="k-table k-table--folds k-wares" id="datatable">
                    <thead>
                    <tr>
                        <th class="k-cell--pick"><input type="checkbox" data-k-select-all aria-label="{{ translate('select_all') }}"></th>
                        <th class="k-cell--grows">{{ translate('product') }}</th>
                        <th class="k-cell--kind">{{ translate('product_Type') }}</th>
                        @if ($tracksCountry)
                            <th class="k-cell--land">{{ translate('product_country') }}</th>
                        @endif
                        <th class="k-table__num">{{ translate('unit_price') }}</th>
                        <x-k.sort :order="$sorting" by="stock" class="k-cell--stock">{{ translate('stock') }}</x-k.sort>
                        @if ($productWiseTax)
                            <th class="k-cell--tax">{{ translate('Vat/Tax') }}</th>
                        @endif
                        <th class="k-cell--star" title="{{ translate('Highlight_this_product_on_the_homepage_by_marking_it_as_featured') }}">{{ translate('featured') }}</th>
                        <th class="k-cell--switch">{{ translate('status') }}</th>
                        <th class="k-cell--do"><span class="visually-hidden">{{ translate('action') }}</span></th>
                    </tr>
                    </thead>
                    <tbody data-k-rows>
                    @foreach ($products as $product)
                        @include('admin-views.product.partials.list._row')
                    @endforeach
                    </tbody>
                </table>
            @endif

            @if (count($products) == 0)
                <x-k.empty :scene="$hasFilters ? 'search_none' : ($awaitingApproval ? 'door' : 'shelf')" :title="$awaitingApproval && !$hasFilters ? translate('nothing_waits_here') : translate('no_product_found')"
                           :text="$hasFilters ? translate('no_product_matches_the_filters_you_applied') : ($isInHouse ? translate('add_your_first_product_to_see_it_here') : null)">
                    <x-slot:action>
                        @if ($hasFilters)
                            <x-k.button variant="secondary" :href="$list([])">{{ translate('clear_all') }}</x-k.button>
                        @elseif ($isInHouse)
                            <x-k.button variant="primary" icon="plus" :href="route('admin.products.add')">{{ translate('Add_New_Product') }}</x-k.button>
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
                    <div>{!! $products->appends($currentFilters + $sorting->inTheAddress())->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    <span id="message-select-word" data-text="{{ translate('select') }}"></span>

    @include('admin-views.product.partials.offcanvas._filter-offcanvas')
@endsection

@push('script')
    <script>
        "use strict";
        (function () {
            var view = document.querySelector('[data-k-selectable]');
            if (!view) return;

            var endpoint = @json(route('admin.products.bulk-product-status'));
            var csrf = document.querySelector('meta[name="csrf-token"]');
            var labels = {
                working: @json(translate('updating_products')),
                failed: @json(translate('could_not_update_the_products')),
                skipped: @json(translate('skipped')),
            };

            view.addEventListener('click', function (event) {
                var way = event.target.closest('[data-k-chosen-go]');
                if (way && Kohl.selectedIds(view).length) location.href = way.getAttribute('data-k-chosen-go') + '?chosen=' + Kohl.selectedIds(view).join(',');
            });

            view.addEventListener('click', function (event) {
                var trigger = event.target.closest('[data-k-bulk-action]');
                if (!trigger) return;

                var ids = Kohl.selectedIds(view);
                if (!ids.length) return;

                trigger.disabled = true;
                Kohl.toast({title: labels.working, duration: 2000});

                fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf ? csrf.getAttribute('content') : ''
                    },
                    body: JSON.stringify({ids: ids, action: trigger.getAttribute('data-k-bulk-action')})
                })
                    .then(function (response) { return response.json(); })
                    .then(function (body) {
                        var skipped = body.skipped || [];
                        Kohl.toast({
                            title: body.message || labels.failed,
                            text: skipped.length
                                ? labels.skipped + ': #' + skipped.map(function (s) { return s.id; }).join(', #')
                                : null,
                            tone: body.status === 1 ? (skipped.length ? 'warning' : 'success') : 'danger',
                        });
                        if (body.updated) setTimeout(function () { location.reload(); }, 1200);
                        else trigger.disabled = false;
                    })
                    .catch(function () {
                        Kohl.toast({title: labels.failed, tone: 'danger'});
                        trigger.disabled = false;
                    });
            });
        })();
    </script>
@endpush
