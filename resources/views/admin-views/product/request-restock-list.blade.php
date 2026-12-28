@extends('layouts.admin.app')

@section('title', translate('restock_product_List'))

@section('content')
    @php
        $asked = array_filter(request()->only(['searchValue', 'restock_date', 'from', 'to', 'brand_id', 'category_id', 'sub_category_id', 'sort']), static fn ($value) => is_scalar($value) && (string) $value !== '');
        $list = static fn (array $filters): string => route('admin.products.request-restock-list', $filters);
        $without = static fn (string ...$names): array => array_diff_key($asked, array_flip($names));
        $days = trim(requestString('from') . ' – ' . requestString('to'), ' –') ?: requestString('restock_date');
        $applied = array_filter([
            'searchValue' => [translate('search'), requestString('searchValue'), ['searchValue']],
            'days' => [translate('date'), $days, ['restock_date', 'from', 'to']],
            'brand_id' => [translate('Brand'), $brands->firstWhere('id', request('brand_id'))?->default_name, ['brand_id']],
            'category_id' => [translate('Category'), $categories->firstWhere('id', request('category_id'))?->default_name, ['category_id', 'sub_category_id']],
        ], static fn (array $filter): bool => (string) $filter[1] !== '');
        $mostFirst = requestString('sort') === 'waiting';
        $people = 7;
    @endphp

    <x-k.area name="shelf" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('Request_Restock_List')" />

        <x-k.data-view class="k-shelf-list" :title="translate('Products')" :count="number_format($totalRestockProducts)"
                       searchName="searchValue" :searchValue="requestString('searchValue')" :searchPlaceholder="translate('search_by_Product_Name')">
            <x-slot:quick>
                <a class="k-quick" @if (!$mostFirst) aria-current="true" @endif href="{{ $list($without('sort')) }}">{{ translate('latest') }}</a>
                <a class="k-quick" @if ($mostFirst) aria-current="true" @endif href="{{ $list(['sort' => 'waiting'] + $asked) }}">{{ translate('most_people_waiting') }}</a>
            </x-slot:quick>

            <x-slot:actions>
                <a class="k-btn k-btn--secondary" aria-label="{{ translate('export') }}"
                   href="{{ route('admin.products.restock-export', ['restock_date' => request('restock_date'), 'from' => request('from'), 'to' => request('to'), 'brand_id' => request('brand_id'), 'category_id' => request('category_id'), 'sub_category_id' => request('sub_category_id'), 'searchValue' => request('searchValue')]) }}">
                    <x-k.icon name="download" :size="15" /> {{ translate('export') }}
                </a>
                <x-k.button variant="secondary" icon="filter" data-bs-toggle="offcanvas" data-bs-target="#offcanvasRestockFilter">{{ translate('Filter') }}</x-k.button>
            </x-slot:actions>

            @if ($applied)
                <x-slot:filters>
                    @foreach ($applied as [$label, $chosen, $names])
                        <x-k.chip :key="$label" :without="$list($without(...$names))">{{ $chosen }}</x-k.chip>
                    @endforeach
                    <a class="k-btn k-btn--ghost k-btn--sm" href="{{ $list([]) }}">{{ translate('clear_all') }}</a>
                </x-slot:filters>
            @endif

            <div class="k-queues">
                @foreach ($restockProducts as $restockProduct)
                    @php
                        $wanted = $restockProduct->product;
                        $viewUrl = route('admin.products.view', ['addedBy' => $wanted['added_by'] == 'seller' ? 'vendor' : 'in-house', 'id' => $wanted['id'] ?? 0]);
                        $waiting = $restockProduct?->restock_product_customers_count ?? 0;
                    @endphp
                    <article class="k-queue">
                        <a class="k-queue__scene" href="{{ $viewUrl }}" tabindex="-1" aria-hidden="true">
                            <img src="{{ getStorageImages(path: $wanted?->thumbnail_full_url, type: 'backend-product') }}" alt="" width="150" height="180" loading="lazy">
                            <span class="k-queue__people">@for ($person = 0; $person < min($waiting, $people); $person++)<i></i>@endfor @if ($waiting > $people)<b class="k-num">+{{ $waiting - $people }}</b>@endif</span>
                        </a>
                        <div class="k-queue__said">
                            <p class="k-queue__many"><b class="k-num" data-k-count="{{ $waiting }}">{{ number_format($waiting) }}</b> {{ translate('people_who_wait') }}</p>
                            <h3 dir="auto"><a href="{{ $viewUrl }}">{{ $wanted['name'] ?? '' }}</a></h3>
                            <p>@if ($restockProduct['variant'])<bdi>{{ $restockProduct['variant'] }}</bdi>@endif <span class="k-num">{{ productMoney(product: $wanted, amount: $wanted['unit_price'] ?? 0) }}</span></p>
                            <dl>
                                <div><dt>{{ translate('first_asked_for') }}</dt><dd class="k-num">{{ $restockProduct->created_at?->format('d M Y') }}</dd></div>
                                <div><dt>{{ translate('last_asked_for') }}</dt><dd class="k-num" title="{{ $restockProduct->updated_at->format('d F Y, h:i A') }}">{{ $restockProduct->updated_at->format('d M Y, h:i A') }}</dd></div>
                            </dl>
                            <div class="k-queue__do">
                                <button type="button" class="k-btn k-btn--primary k-btn--sm action-update-product-quantity" id="{{ $wanted['id'] }}"
                                        data-url="{{ route('admin.products.get-variations', ['id' => $wanted['id'], 'restock_id' => $restockProduct->id]) }}"
                                        data-bs-target="#update-stock">{{ translate('update_quantity') }}</button>
                                <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('view') }}" aria-label="{{ translate('view') }}" href="{{ $viewUrl }}"><x-k.icon name="eye" :size="16" /></a>
                                <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" data-id="product-{{ $restockProduct->id }}"><x-k.icon name="trash" :size="16" /></button>
                            </div>
                        </div>
                        <form action="{{ route('admin.products.restock-delete', [$restockProduct->id]) }}" method="post" id="product-{{ $restockProduct->id }}">
                            @csrf @method('delete')
                        </form>
                    </article>
                @endforeach
            </div>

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
    <x-k.dialog id="update-stock" class="k-dialog--side update-stock-modal restock-stock-update" :title="translate('update_quantity')">
        <form action="{{ route('admin.products.update-quantity') }}" method="post" class="k-counting">
            @csrf
            <div class="rest-part-content"></div>
            <footer>
                <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('close') }}</button>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('update') }}</button>
            </footer>
        </form>
    </x-k.dialog>
    @include('admin-views.product.partials.offcanvas._restock-list-filter-offcanvas')
@endsection

@push('script')
    <script>
        $(document).ready(function () {

            function toggleCustomDate(wrapper) {
                let selectValue = wrapper.find('.date-type-select').val();

                if (selectValue === 'custom') {
                    wrapper.find('.custom-date-div').slideDown(200);
                } else {
                    wrapper.find('.custom-date-div').slideUp(200);
                    wrapper.find('.custom-date-div input').val('');
                }
            }

            $(document).on('change', '.date-type-select', function () {
                let wrapper = $(this).closest('.date-filter-wrapper');
                toggleCustomDate(wrapper);
            });

            $('.date-filter-wrapper').each(function () {
                toggleCustomDate($(this));
            });

        });
    </script>
@endpush
