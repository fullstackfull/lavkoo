{{-- The crate of the last pieces: what each costs instead of what it cost, and how many are left of it, drawn one by one when they are few. --}}
@php
    use App\Services\Catalogue\ProductMoneyUnit;
    use App\Services\Deals\TheLastPieces;

    $unit = app(ProductMoneyUnit::class);
    $isSearched = request()->has('searchValue') && requestString('searchValue') !== '';
@endphp
<x-k.data-view class="k-crate" :title="translate('the_last_pieces')" :count="$stockClearanceProduct->total()"
               searchName="searchValue" :searchValue="requestString('searchValue')" :searchPlaceholder="translate('search_by_product_name')"
               :searchable="$isSearched || $stockClearanceProduct->total() > 0">
    <x-slot:actions>
        @if(count($stockClearanceProduct) > 0)
            <button type="button" class="k-btn k-btn--ghost stock-clearance-delete-all-products" data-id="clearance-product">{{ translate('empty_the_crate') }}</button>
            <form action="{{ route('admin.deal.clearance-sale.clearance-delete-all-product') }}"
                  method="post" id="clearance-product" hidden>
                @csrf @method('delete')
            </form>
        @endif
        <x-k.button variant="primary" icon="plus" data-bs-toggle="modal" data-bs-target="#product-add-modal">{{ translate('put_products_in') }}</x-k.button>
    </x-slot:actions>

    @if(count($stockClearanceProduct) > 0)
        <table class="k-table k-table--folds k-pieces">
            <thead>
            <tr>
                <th>{{ translate('product') }}</th>
                <th>{{ translate('what_is_left') }}</th>
                <th>{{ translate('price') }}</th>
                <th>{{ translate('Discount') }}</th>
                <th>{{ translate('status') }}</th>
                <th><span class="visually-hidden">{{ translate('action') }}</span></th>
            </tr>
            </thead>
            <tbody>
            @foreach($stockClearanceProduct as $clearanceProduct)
                @php
                    $product = $clearanceProduct->product;
                    $costs = TheLastPieces::priceOf(piece: $clearanceProduct, sale: $clearanceConfig);
                    $left = max(0, (int) $product?->current_stock);
                @endphp
                <tr @class(['is-resting' => $clearanceProduct->is_active != 1])>
                    <td class="k-cell--grows">
                        <a class="k-pieces__what" href="{{ route('admin.products.view', ['addedBy' => $product?->added_by == 'seller' ? 'vendor' : 'in-house', 'id' => $clearanceProduct->product_id]) }}">
                            <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                            <span>
                                <strong class="k-table__key" dir="auto">{{ $product?->name ?? translate('not_found') }}</strong>
                                <span class="k-table__under" dir="auto">{{ $product?->category?->name ?? translate('not_found') }}@if ($product?->brand?->name) · {{ $product->brand->name }}@endif</span>
                            </span>
                        </a>
                    </td>
                    <td class="k-pieces__left">
                        @if($clearanceProduct?->product->product_type == 'physical')
                            @if ($left === 0)
                                <span class="k-left is-out">{{ translate('nothing_is_left') }}</span>
                            @else
                                @if ($left <= 12)<i class="k-counted" aria-hidden="true" style="--k-many:{{ $left }}"></i>@endif
                                <span>{{ translate('left_in_stock') }}: <b class="k-num">{{ $left }}</b></span>
                            @endif
                        @else
                            <span class="k-left is-digital">{{ translate('digital') }}</span>
                        @endif
                    </td>
                    <td class="k-pieces__price">
                        @if ($costs < 0)
                            <b class="k-num">{{ productMoney(product: $product, amount: $product?->unit_price) }}</b>
                            <small class="is-wrong"><x-k.icon name="alert" :size="14" />{{ translate('the_discount_is_more_than_the_price') }}</small>
                        @else
                            <b class="k-num">{{ productMoney(product: $product, amount: $costs) }}</b>
                            <del class="k-num">{{ productMoney(product: $product, amount: $product?->unit_price) }}</del>
                        @endif
                    </td>
                    <td class="k-pieces__off">
                        <span>
                            @if($clearanceConfig?->discount_type == 'flat')
                                <b class="k-num" dir="ltr">{{ $clearanceProduct->discount_amount }}%</b>
                            @else
                                <b class="k-num" dir="ltr">{{ $clearanceProduct->discount_type === 'flat' ? productMoney(product: $product, amount: $clearanceProduct->discount_amount) : $clearanceProduct->discount_amount . '%' }}</b>
                            @endif
                            @if(isset($clearanceConfig->discount_type) && $clearanceConfig->discount_type == 'product_wise')
                                <a href="#discount-update-modal" data-bs-toggle="modal"
                                   class="k-round k-round--small discount-edit-btn" data-k-tip="{{ translate('change_its_discount') }}" aria-label="{{ translate('change_its_discount') }}: {{ $product?->name }}"
                                   data-product-id="{{ $clearanceProduct->product_id }}"
                                   data-discount-amount="{{ $clearanceProduct->discount_type == 'flat' ? $unit->amountInABox(product: $product, stored: $clearanceProduct->discount_amount) : $clearanceProduct->discount_amount }}"
                                   data-discount-type="{{ $clearanceProduct->discount_type }}"
                                   data-currency-symbol="{{ $unit->symbolOf(product: $product) }}"
                                   data-image="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-basic') }}"
                                   data-product-name="{{ $product?->name }}"
                                   data-product-brand="{{ $product?->brand?->name ?? "" }}"
                                   data-product-category="{{ $product?->category?->name ?? "" }}"
                                   data-product-stock="{{ $product?->current_stock }}"
                                   data-product-type="{{ $product?->product_type }}"
                                   data-unit-price="{{ productMoney(product: $product, amount: $product?->unit_price) }}"
                                   data-shop-name="{{ $product?->added_by == 'seller' ? $product?->seller?->shop?->name : getInHouseShopConfig(key: 'name') }}"
                                   data-id="{{ $clearanceProduct->id }}"><x-k.icon name="edit" :size="14" /></a>
                            @endif
                        </span>
                    </td>
                    <td class="k-cell--switch">
                        <form action="{{ route('admin.deal.clearance-sale.product-status-update') }}"
                              method="post" id="clearance-sale-product-status{{ $clearanceProduct['id']}}-form" class="no-reload-form">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $clearanceProduct['product_id'] }}">
                            <label class="switcher" for="clearance-sale-product-status{{ $clearanceProduct['id']}}">
                                <input
                                    class="switcher_input custom-modal-plugin"
                                    type="checkbox" value="1" name="status"
                                    id="clearance-sale-product-status{{ $clearanceProduct['id']}}"
                                    {{  $clearanceProduct?->is_active == 1 ? 'checked':'' }}
                                    aria-label="{{ translate('status') }}: {{ $product?->name }}"
                                    data-modal-type="input-change-form"
                                    data-modal-form="#clearance-sale-product-status{{ $clearanceProduct['id']}}-form"
                                    data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/clearance-sale-on.png') }}"
                                    data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/clearance-sale-off.png') }}"
                                    data-on-title="{{translate('Want_to_Turn_ON_Active_Clearance_Sale_product').'?'}}"
                                    data-off-title="{{translate('Want_to_Turn_OFF_Active_Clearance_Sale_product').'?'}}"
                                    data-on-message="<p>{{translate('if_enabled_this_clearance_sale_product_will_be_available_to_users_on_the_website_and_app')}}</p>"
                                    data-off-message="<p>{{translate('if_disabled_this_clearance_sale_product_will_be_hidden_to_users_on_the_website_and_app')}}</p>"
                                    data-on-button-text="{{ translate('turn_on') }}"
                                    data-off-button-text="{{ translate('turn_off') }}">
                                <span class="switcher_control"></span>
                            </label>
                        </form>
                    </td>
                    <td class="k-cell--do">
                        <button type="button" class="k-btn k-btn--ghost k-btn--sm k-btn--icon stock-clearance-delete-data" data-id="clearance-product-{{ $clearanceProduct->id }}" data-k-tip="{{ translate('take_it_out') }}" aria-label="{{ translate('take_it_out') }}: {{ $product?->name }}"><x-k.icon name="trash" :size="15" /></button>
                        <form action="{{ route('admin.deal.clearance-sale.clearance-delete',[$clearanceProduct->product_id]) }}"
                              method="post" id="clearance-product-{{ $clearanceProduct->id}}" hidden>
                            @csrf @method('delete')
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @elseif ($isSearched)
        <x-k.empty scene="search_none" :title="translate('no_product_found')" :text="translate('no_piece_in_the_crate_has_that_name')" />
    @else
        <x-k.empty scene="parcel_open" :title="translate('the_crate_is_empty')" :text="translate('put_in_what_is_nearly_gone_and_customers_find_it_at_its_last_price')" />
    @endif

    @if ($stockClearanceProduct->total() > 0)
        <x-slot:pager>
            <span class="k-pager__info">
                {{ translate('showing') }}
                <span class="k-num">{{ $stockClearanceProduct->firstItem() }}–{{ $stockClearanceProduct->lastItem() }}</span>
                {{ translate('of') }} <span class="k-num">{{ $stockClearanceProduct->total() }}</span>
            </span>
            <div>{!! $stockClearanceProduct->appends(request()->except('page'))->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
