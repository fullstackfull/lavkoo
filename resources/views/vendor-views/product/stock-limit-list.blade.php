@extends('layouts.vendor.app')

@section('title', translate('limited_Stocked_Products_List'))

@section('content')
    @php
        use App\Services\Catalog\ProductShelf;

        $asked = array_filter(['searchValue' => requestString('searchValue'), 'level' => $level, 'sortOrderQty' => requestString('sortOrderQty')], static fn ($value) => (string) $value !== '');
        $list = static fn (array $filters): string => route('vendor.products.stock-limit-list', $filters);
        $sorting = array_diff_key($asked, ['sortOrderQty' => true]);
        $shapes = ['drop', 'square', 'round', 'pump'];
    @endphp

    <x-k.area name="shelf" script />
    <x-k.area name="shop-goods" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('limited_Stocked_Products_List')" :subtitle="translate('the_products_are_shown_in_this_list,_which_quantity_is_below') . ' ' . $stockLimit" />
        @include('vendor-views.product.partials._running-out', ['open' => 'bottles', 'nearlyEmpty' => array_sum($counts)])

        <x-k.data-view class="k-shelf-list" :title="translate('Products')" :count="number_format($products->total())"
                       searchName="searchValue" :searchValue="$searchValue" :searchPlaceholder="translate('search_by_Product_Name')">
            <x-slot:quick>
                @foreach (['gone' => translate('out_of_stock'), 'low' => translate('running_low')] as $state => $name)
                    <a class="k-quick" @if ($level === $state) aria-current="true" @endif href="{{ $list($level === $state ? array_diff_key($asked, ['level' => true]) : ['level' => $state] + $asked) }}"><span>{{ $name }}: <span class="k-num">{{ number_format($counts[$state]) }}</span></span></a>
                @endforeach
            </x-slot:quick>
            <x-slot:actions>
                <label class="k-sort-by"><x-k.icon name="sort" :size="16" />
                <select name="qty_order_sort" class="action-select-onchange-get-view" aria-label="{{ translate('Sort_by') }}"
                        data-url-prefix="{{ route('vendor.products.stock-limit-list') }}?{{ $sorting ? http_build_query($sorting) . '&' : '' }}sortOrderQty=">
                    <option value="quantity_asc" {{ $sortOrderQty== "quantity_asc"?'selected':''}}>{{ translate('inventory_quantity(low_to_high)') }}</option>
                    <option value="quantity_desc" {{ $sortOrderQty== "quantity_desc"?'selected':''}}>{{ translate('inventory_quantity(high_to_low)') }}</option>
                    <option value="order_desc" {{ $sortOrderQty== "order_desc"?'selected':''}}>{{ translate('order_volume(high_to_low)') }}</option>
                    <option value="order_asc" {{ $sortOrderQty== "order_asc"?'selected':''}}>{{ translate('order_volume(low_to_high)') }}</option>
                    <option value="default" {{ $sortOrderQty== "default"?'selected':''}}>{{ translate('default') }}</option>
                </select></label>
            </x-slot:actions>

            {{-- The rack in the back room: every product at its last level on a board, and on the edge of the board the label where it is counted. --}}
            <ul class="k-rack">
                @foreach($products as $product)
                    @php
                        $left = max(0, (int) $product['current_stock']);
                        [$stands, $filled] = ProductShelf::bottleOf(left: $left, limit: max(1, ProductShelf::limitOf(product: $product)));
                        $kinds = json_decode($product['variation'] ?? '[]', true) ?: [];
                        $viewUrl = route('vendor.products.view', [$product['id']]);
                        $productName = str_replace("'", '`', $product->nameForItsReader());
                    @endphp
                    <li class="k-rack__place is-{{ $stands }}">
                        <a class="k-rack__thing" href="{{ $viewUrl }}" tabindex="-1" aria-hidden="true">
                            <img src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="96" height="116" loading="lazy">
                            <i data-k-bottle="{{ $shapes[$product['id'] % 4] }}" data-k-level="{{ $filled }}" data-k-state="{{ $stands }}"></i>
                        </a>
                        <div class="k-rack__label">
                            <a class="k-rack__name" href="{{ $viewUrl }}" dir="auto" title="{{ $product->nameForItsReader() }}">{{ $product->nameForItsReader() }}</a>
                            <p><span class="k-num">{{ productMoney(product: $product, amount: $product['unit_price']) }}</span> <span>{{ translate('orders') }}: <span class="k-num">{{ $product['order_details_count'] }}</span></span></p>
                            @if ($kinds)
                                <div class="k-rack__kinds">
                                    <b class="k-num">{{ $left }}</b>
                                    <button class="k-btn k-btn--secondary k-btn--sm action-update-product-quantity" id="{{ $product['id'] }}" type="button"
                                            data-url="{{ route('vendor.products.get-variations') . '?id=' . $product['id'] }}"
                                            data-target="#update-quantity">{{ translate('update_quantity') }}</button>
                                </div>
                            @else
                                <form class="k-tally" action="{{ route('vendor.products.update-quantity') }}" method="post" data-k-tally="{{ $left }}">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $product['id'] }}">
                                    <input type="hidden" name="opened_shelf" value="{{ \App\Services\Marketplace\ShelfAsTheFormOpened::of(product: $product) }}">
                                    <span class="k-tally__box">
                                        <button type="button" data-k-less aria-label="{{ translate('decrease') }}">−</button>
                                        <input class="k-num" type="number" name="current_stock" value="{{ $left }}" min="0" step="1" required inputmode="numeric" aria-label="{{ translate('quantity') }}: {{ $product->nameForItsReader() }}">
                                        <button type="button" data-k-more aria-label="{{ translate('increase') }}">+</button>
                                    </span>
                                    <button type="submit" class="k-btn k-btn--primary k-btn--sm">{{ translate('save') }}</button>
                                </form>
                            @endif
                            @if($product->request_status == 0)
                                <x-k.badge tone="warning">{{ translate('new_Request') }}</x-k.badge>
                            @elseif($product->request_status == 2)
                                <x-k.badge tone="danger">{{ translate('denied') }}</x-k.badge>
                            @endif
                            @isset ($waiting[$product['id']])
                                <a class="k-rack__wait" href="{{ route('vendor.products.request-restock-list', ['searchValue' => $product['name']]) }}"><x-k.icon name="users" :size="15" /> {{ translate('people_who_wait') }}: <b class="k-num">{{ number_format($waiting[$product['id']]) }}</b></a>
                            @endisset
                        </div>
                        <div class="k-rack__do">
                            <form action="{{route('vendor.products.status-update') }}" method="post"
                                  id="product-status{{ $product['id']}}-form" class="admin-product-status-form">
                                @csrf
                                <input type="hidden" name="id" value="{{ $product['id']}}">
                                <label class="switcher" title="{{ $product->request_status == 1 ? translate('on_sale_in_your_shop') : translate('it_goes_on_sale_after_the_platform_approves_it') }}">
                                    <input type="checkbox" class="switcher_input toggle-switch-message"
                                           name="status" aria-label="{{ translate('on_sale_in_your_shop') }}: {{ $product->nameForItsReader() }}"
                                           id="product-status{{ $product['id'] }}" value="1"
                                           {{ $product['status'] == 1 ? 'checked' : '' }}
                                           {{ $product->request_status != 1 && $product['status'] != 1 ? 'disabled' : '' }}
                                           data-modal-id="toggle-status-modal"
                                           data-toggle-id="product-status{{ $product['id'] }}"
                                           data-on-title="{{ asked(translate('Want_to_Turn_ON') . ' ' . $productName) }}"
                                           data-off-title="{{ asked(translate('Want_to_Turn_OFF') . ' ' . $productName) }}"
                                           data-on-message="<p>{{ translate('if_enabled_this_product_will_be_available_on_the_website_and_customer_app') }}</p>"
                                           data-off-message="<p>{{ translate('if_disabled_this_product_will_be_hidden_from_the_website_and_customer_app') }}</p>">
                                    <span class="switcher_control"></span>
                                </label>
                            </form>
                            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('barcode') }}" aria-label="{{ translate('barcode') }}" href="{{ route('vendor.products.barcode', [$product['id']]) }}"><x-k.icon name="barcode" :size="16" /></a>
                            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}" href="{{ route('vendor.products.update', [$product['id']]) }}"><x-k.icon name="edit" :size="16" /></a>
                            <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" data-id="product-{{ $product['id'] }}"><x-k.icon name="trash" :size="16" /></button>
                            <form action="{{ route('vendor.products.delete', [$product['id']]) }}" method="post" id="product-{{ $product['id'] }}">
                                @csrf @method('delete')
                            </form>
                        </div>
                    </li>
                @endforeach
            </ul>

            @if(count($products)==0)
                <x-k.empty :scene="$searchValue || $level ? 'search_none' : 'bottle_full'" :title="$searchValue || $level ? translate('no_product_found') : translate('every_bottle_is_full_enough')" :text="$searchValue ? translate('no_product_matches_your_search') : null">
                    @if ($searchValue || $level)
                        <x-slot:action><x-k.button variant="secondary" :href="$list([])">{{ translate('clear_all') }}</x-k.button></x-slot:action>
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

    @include('vendor-views.product.partials._counting-window', ['id' => 'update-quantity'])
@endsection
