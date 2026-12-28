@extends('layouts.vendor.app')

@section('title', translate('restock_product_List'))

@section('content')
    @php
        use App\Services\Catalog\ProductShelf;

        $asked = array_filter(request()->only(['searchValue', 'restock_date', 'from', 'to', 'brand_id', 'category_id', 'sub_category_id', 'sort']), static fn ($value) => is_scalar($value) && (string) $value !== '');
        $list = static fn (array $filters): string => route('vendor.products.request-restock-list', $filters);
        $without = static fn (string ...$names): array => array_diff_key($asked, array_flip($names));
        $days = trim(requestString('from') . ' – ' . requestString('to'), ' –') ?: requestString('restock_date');
        $applied = array_filter([
            'searchValue' => [translate('search'), requestString('searchValue'), ['searchValue']],
            'days' => [translate('date'), $days, ['restock_date', 'from', 'to']],
            'brand_id' => [translate('Brand'), $brands->firstWhere('id', request('brand_id'))?->default_name, ['brand_id']],
            'category_id' => [translate('Category'), $categories->firstWhere('id', request('category_id'))?->default_name, ['category_id', 'sub_category_id']],
        ], static fn (array $filter): bool => (string) $filter[1] !== '');
        $mostFirst = requestString('sort') === 'waiting';
    @endphp

    <x-k.area name="shelf" script />
    <x-k.area name="shop-goods" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Request_Restock_List')" :subtitle="translate('fill_what_is_asked_for_and_those_who_wait_are_told')" />
        @include('vendor-views.product.partials._running-out', ['open' => 'people', 'askedAgain' => $totalRestockProducts])

        <x-k.data-view class="k-shelf-list" :title="translate('Products')" :count="number_format($restockProducts->total())"
                       searchName="searchValue" :searchValue="requestString('searchValue')" :searchPlaceholder="translate('search_by_Product_Name')">
            <x-slot:quick>
                <a class="k-quick" @if (!$mostFirst) aria-current="true" @endif href="{{ $list($without('sort')) }}">{{ translate('latest') }}</a>
                <a class="k-quick" @if ($mostFirst) aria-current="true" @endif href="{{ $list(['sort' => 'waiting'] + $asked) }}">{{ translate('most_people_waiting') }}</a>
            </x-slot:quick>
            <x-slot:actions>
                <a class="k-btn k-btn--secondary" aria-label="{{ translate('export') }}"
                   href="{{ route('vendor.products.restock-export', ['restock_date' => request('restock_date'), 'from' => request('from'), 'to' => request('to'), 'brand_id' => request('brand_id'), 'category_id' => request('category_id'), 'sub_category_id' => request('sub_category_id'), 'searchValue' => request('searchValue')]) }}">
                    <x-k.icon name="download" :size="15" /> {{ translate('export') }}
                </a>
                <x-k.button variant="secondary" icon="filter" data-toggle="offcanvas" data-target="#offcanvasRestockFilter">{{ translate('Filter') }}</x-k.button>
            </x-slot:actions>

            @if ($applied)
                <x-slot:filters>
                    @foreach ($applied as [$label, $chosen, $names])
                        <x-k.chip :key="$label" :without="$list($without(...$names))">{{ $chosen }}</x-k.chip>
                    @endforeach
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ $list([]) }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            {{-- A slip for each thing that was asked for, hung on the rail of the back room: the more people wait, the thicker the bundle. --}}
            <ul class="k-slips">
                @foreach ($restockProducts as $restockProduct)
                    @php
                        $wanted = $restockProduct->product;
                        $viewUrl = route('vendor.products.view', ['id' => $wanted['id'] ?? 0]);
                        $waiting = (int) ($restockProduct?->restock_product_customers_count ?? 0);
                        $kind = collect(json_decode($wanted['variation'] ?? '[]', true) ?: [])->firstWhere('type', $restockProduct['variant']);
                        $left = max(0, (int) ($kind['qty'] ?? $wanted['current_stock']));
                        [$stands, $filled] = ProductShelf::bottleOf(left: $left, limit: ProductShelf::limitOf(product: $wanted));
                    @endphp
                    <li class="k-slip" style="--k-many: {{ min(3, max(0, $waiting - 1)) }}">
                        <article>
                            <p class="k-slip__many"><span>{{ translate('people_who_wait') }}</span> <b class="k-num">{{ number_format($waiting) }}</b></p>
                            <a class="k-slip__what" href="{{ $viewUrl }}">
                                <img src="{{ getStorageImages(path: $wanted?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="72" height="86" loading="lazy">
                                <span><b dir="auto">{{ $wanted['name'] ?? '' }}</b>
                                    @if ($restockProduct['variant'])<span>{{ translate('kind') }}: <bdi>{{ $restockProduct['variant'] }}</bdi></span>@endif
                                    <span class="k-num">{{ productMoney(product: $wanted, amount: $wanted['unit_price'] ?? 0) }}</span></span>
                            </a>
                            <dl>
                                <div><dt>{{ translate('first_asked_for') }}</dt><dd>{{ dateForItsReaders(date: $restockProduct->created_at, format: 'd M Y') }}</dd></div>
                                <div><dt>{{ translate('last_asked_for') }}</dt><dd>{{ dateForItsReaders(date: $restockProduct->updated_at, format: 'd M Y, h:i A') }}</dd></div>
                            </dl>
                            <div class="k-slip__left is-{{ $stands }}">
                                <i data-k-bottle="drop" data-k-level="{{ $filled }}" data-k-state="{{ $stands }}" aria-hidden="true"></i>
                                <span>{{ translate('there_is_left') }}: <b class="k-num">{{ number_format($left) }}</b></span>
                                <button type="button" class="k-btn k-btn--primary k-btn--sm action-update-product-quantity" id="{{ $wanted['id'] }}"
                                        data-url="{{ route('vendor.products.get-variations', ['id' => $wanted['id'], 'restock_id' => $restockProduct->id]) }}"
                                        data-target="#update-stock">{{ translate('fill_it') }}</button>
                                <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" data-id="product-{{ $restockProduct->id }}"><x-k.icon name="trash" :size="16" /></button>
                            </div>
                        </article>
                        <form action="{{ route('vendor.products.restock-delete',[$restockProduct->id]) }}" method="post" id="product-{{ $restockProduct->id }}">
                            @csrf @method('delete')
                        </form>
                    </li>
                @endforeach
            </ul>

            @if (count($restockProducts) == 0)
                <x-k.empty :scene="$applied ? 'search_none' : 'bell'" :title="$applied ? translate('no_product_found') : translate('nobody_waits_for_a_product')" :text="$applied ? null : translate('when_customers_ask_for_a_sold_out_product_they_stand_here')">
                    @if ($applied)
                        <x-slot:action><x-k.button variant="secondary" :href="$list([])">{{ translate('clear_all') }}</x-k.button></x-slot:action>
                    @endif
                </x-k.empty>
            @endif

            @if ($restockProducts->total() > 0)
                <x-slot:pager>
                    <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $restockProducts->firstItem() }}–{{ $restockProducts->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ number_format($restockProducts->total()) }}</span></span>
                    <div>{!! $restockProducts->appends($asked)->links() !!}</div>
                </x-slot:pager>
            @endif
        </x-k.data-view>
    </div>

    <span id="message-select-word" data-text="{{ translate('select') }}"></span>
    @include('vendor-views.product.partials._counting-window', ['id' => 'update-stock'])
    @include('vendor-views.product.partials.offcanvas._restock-list-filter-offcanvas')
@endsection
