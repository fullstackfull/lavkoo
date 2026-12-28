@extends('layouts.admin.app')

@section('title', translate('stock_limit_products'))

@section('content')
    @php
        $type = request()->route('type');
        $asked = array_filter(['searchValue' => requestString('searchValue'), 'level' => $level, 'status' => $status, 'sortOrderQty' => request('sortOrderQty')], static fn ($value) => is_scalar($value) && (string) $value !== '');
        $list = static fn (array $filters): string => route('admin.products.stock-limit-list', ['type' => $type] + $filters);
        $sorting = array_diff_key($asked, ['sortOrderQty' => true]);
    @endphp

    <x-k.area name="shelf" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('limited_Stocked_Products_List')" :subtitle="translate('the_products_are_shown_in_this_list,_which_quantity_is_below') . ' ' . $stockLimit" />

        <nav class="k-drained" aria-label="{{ translate('where_the_stock_stands') }}">
            @foreach (['gone' => [translate('out_of_stock'), 0], 'low' => [translate('running_low'), .2]] as $state => [$name, $filled])
                <a class="is-{{ $state }}" @if ($level === $state) aria-current="true" @endif href="{{ $list($level === $state ? array_diff_key($asked, ['level' => true]) : ['level' => $state] + $asked) }}">
                    <span aria-hidden="true">@foreach (['drop', 'square', 'round'] as $place => $shape)<i data-k-bottle="{{ $shape }}" data-k-level="{{ $filled === 0 ? 0 : $filled + $place * .06 }}" data-k-state="{{ $state }}"></i>@endforeach</span>
                    <b class="k-num" data-k-count="{{ $counts[$state] }}">{{ number_format($counts[$state]) }}</b>
                    <em>{{ $name }}</em>
                </a>
            @endforeach
        </nav>

        <x-k.data-view class="k-shelf-list" :title="translate('Products')" :count="number_format($products->total())"
                       searchName="searchValue" :searchValue="$searchValue" :searchPlaceholder="translate('search_by_Product_Name')">
            <x-slot:actions>
                <select name="qty_order_sort" class="k-select action-select-onchange-get-view" aria-label="{{ translate('Sort_by') }}"
                        data-url-prefix="{{ route('admin.products.stock-limit-list', [$type]) }}?{{ $sorting ? http_build_query($sorting) . '&' : '' }}sortOrderQty=">
                    <option value="quantity_asc" {{ $sortOrderQty== "quantity_asc"?'selected':''}}>{{ translate('inventory_quantity(low_to_high)') }}</option>
                    <option value="quantity_desc" {{ $sortOrderQty== "quantity_desc"?'selected':''}}>{{ translate('inventory_quantity(high_to_low)') }}</option>
                    <option value="order_desc" {{ $sortOrderQty== "order_desc"?'selected':''}}>{{ translate('order_volume(high_to_low)') }}</option>
                    <option value="order_asc" {{ $sortOrderQty== "order_asc"?'selected':''}}>{{ translate('order_volume(low_to_high)') }}</option>
                    <option value="default" {{ $sortOrderQty== "default"?'selected':''}}>{{ translate('default') }}</option>
                </select>
            </x-slot:actions>

            {{-- In its own order the list begins with what is gone and is asked for most: those three stand in front, in the same words and with the same count to correct. --}}
            @php $hasFirsts = $sortOrderQty === 'quantity_asc' && !$searchValue && $products->currentPage() === 1 && $products->count() > 5; @endphp
            @if ($hasFirsts)<h2 class="k-title k-lows__first">{{ translate('to_be_filled_first') }}</h2>@endif
            <ul @class(['k-lows', 'has-firsts' => $hasFirsts])>
                @foreach($products as $product)
                    @php
                        $left = max(0, (int) $product['current_stock']);
                        $kinds = json_decode($product['variation'] ?? '[]', true) ?: [];
                        $viewUrl = route('admin.products.view', ['addedBy' => ($product['added_by'] == 'seller' ? 'vendor' : 'in-house'), 'id' => $product['id']]);
                    @endphp
                    <li @class(['k-low', 'is-gone' => $left === 0, 'is-first' => $hasFirsts && $loop->index < 3])>
                        <i class="k-low__bottle" data-k-bottle="{{ ['drop', 'square', 'round', 'pump'][$product['id'] % 4] }}" data-k-level="{{ round($left / max(1, (int) $stockLimit) * .5, 2) }}" data-k-state="{{ $left === 0 ? 'gone' : 'low' }}" aria-hidden="true"></i>

                        <span class="k-ware">
                            <img class="k-ware__niche" src="{{ getStorageImages(path: $product->thumbnail_full_url, type: 'backend-product') }}" alt="" width="46" height="56" loading="lazy">
                            <span class="k-ware__said">
                                <a class="k-table__key" href="{{ $viewUrl }}" dir="auto" title="{{ $product['name'] }}">{{ $product['name'] }}</a>
                                <span class="k-table__under"><span class="k-num">{{ productMoney(product: $product, amount: $product['unit_price']) }}</span> <span>{{ translate('orders') }}: <span class="k-num">{{ $product['order_details_count'] }}</span></span></span>
                            </span>
                        </span>

                        <div class="k-low__left">
                            @if ($kinds)
                                <b class="k-num">{{ $left }}</b>
                                <button class="k-btn k-btn--secondary k-btn--sm action-update-product-quantity" id="{{ $product['id'] }}" type="button"
                                        data-url="{{ route('admin.products.get-variations').'?id='.$product['id'] }}"
                                        data-bs-target="#update-quantity" data-bs-toggle="modal">{{ translate('update_quantity') }}</button>
                            @else
                                <form class="k-tally" action="{{ route('admin.products.update-quantity') }}" method="post" data-k-tally="{{ $left }}">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $product['id'] }}">
                                    <span class="k-tally__box">
                                        <button type="button" data-k-less aria-label="{{ translate('decrease') }}">−</button>
                                        <input class="k-num" type="number" name="current_stock" value="{{ $left }}" min="0" step="1" required inputmode="numeric" aria-label="{{ translate('quantity') }}: {{ $product['name'] }}">
                                        <button type="button" data-k-more aria-label="{{ translate('increase') }}">+</button>
                                    </span>
                                    <button type="submit" class="k-btn k-btn--primary k-btn--sm">{{ translate('save') }}</button>
                                </form>
                            @endif
                        </div>

                        <div class="k-low__do">
                            @if($product->request_status != 2 )
                                <form action="{{route('admin.products.status-update') }}" method="post" id="product-status{{ $product['id'] }}-form" class="no-reload-form">
                                    @csrf
                                    <input type="hidden" name="id" value="{{ $product['id'] }}">
                                    <label class="switcher" for="product-status{{ $product['id'] }}">
                                        <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status"
                                               id="product-status{{ $product['id'] }}" aria-label="{{ translate('status') }}: {{ $product['name'] }}"
                                               {{ $product['status'] == 1 ? 'checked' : '' }}
                                               data-modal-type="input-change-form"
                                               data-modal-form="#product-status{{ $product['id'] }}-form"
                                               data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-on.png') }}"
                                               data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-off.png') }}"
                                               data-on-title="{{ translate('Want_to_Turn_ON').' '.$product['name'] . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
                                               data-off-title="{{ translate('Want_to_Turn_OFF').' '.$product['name'] . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
                                               data-on-message="<p>{{ translate('if_enabled_this_product_will_be_available_on_the_website_and_customer_app') }}</p>"
                                               data-off-message="<p>{{ translate('if_disabled_this_product_will_be_hidden_from_the_website_and_customer_app') }}</p>"
                                               data-on-button-text="{{ translate('turn_on') }}"
                                               data-off-button-text="{{ translate('turn_off') }}">
                                        <span class="switcher_control"></span>
                                    </label>
                                </form>
                            @endif
                            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('barcode') }}" aria-label="{{ translate('barcode') }}" href="{{ route('admin.products.barcode', [$product['id']]) }}"><x-k.icon name="barcode" :size="16" /></a>
                            <a class="k-btn k-btn--ghost k-btn--sm k-btn--icon" title="{{ translate('edit') }}" aria-label="{{ translate('edit') }}" href="{{ route('admin.products.update', [$product['id']]) }}"><x-k.icon name="edit" :size="16" /></a>
                            <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon delete-data" title="{{ translate('delete') }}" aria-label="{{ translate('delete') }}" data-id="product-{{ $product['id'] }}"><x-k.icon name="trash" :size="16" /></button>
                            <form action="{{ route('admin.products.delete', [$product['id']]) }}" method="post" id="product-{{ $product['id'] }}">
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

    <x-k.dialog id="update-quantity" class="k-dialog--side update-stock-modal" :title="translate('update_quantity')">
        <form action="{{ route('admin.products.update-quantity') }}" method="post" class="k-counting">
            @csrf
            <div class="rest-part-content"></div>
            <footer>
                <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal">{{ translate('close') }}</button>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('update') }}</button>
            </footer>
        </form>
    </x-k.dialog>
@endsection
