{{-- The goods on the shelves of the window. Each stands on the board, and the ticket on the edge of the board says what it costs instead of what it cost. --}}
@php
    use App\Services\Catalogue\ProductMoneyUnit;
    use App\Services\Deals\TheLastPieces;

    $unit = app(ProductMoneyUnit::class);
    $isSearched = requestString('searchValue') !== '';
@endphp
<x-k.data-view class="k-front__glass" :title="translate('what_stands_in_the_window')" :count="$isSearched || $stockClearanceProduct->total() > 0 ? $stockClearanceProduct->total() : null"
               searchName="searchValue" :searchValue="requestString('searchValue')" :searchPlaceholder="translate('search_by_product_name')"
               :searchable="$isSearched || $stockClearanceProduct->total() > 0">
    <x-slot:actions>
        @if(count($stockClearanceProduct) > 0)
            <button type="button" class="k-btn k-btn--ghost stock-clearance-delete-all-products" data-id="clearance-product">{{ translate('empty_the_window') }}</button>
            <form action="{{ route('vendor.clearance-sale.clearance-delete-all-product') }}"
                  method="post" id="clearance-product" hidden>
                @csrf @method('delete')
            </form>
        @endif
        @if ($clearanceConfig)
            <a href="#product-add-modal" data-toggle="modal" class="k-btn k-btn--primary"><x-k.icon name="plus" :size="16" />{{ translate('put_products_in') }}</a>
        @endif
    </x-slot:actions>

    @if(count($stockClearanceProduct) > 0)
        <ul class="k-wares">
            @foreach($stockClearanceProduct as $clearanceProduct)
                @php
                    $product = $clearanceProduct->product;
                    $costs = TheLastPieces::priceOf(piece: $clearanceProduct, sale: $clearanceConfig);
                    $left = max(0, (int) $product?->current_stock);
                @endphp
                <li @class(['k-ware', 'is-resting' => $clearanceProduct->is_active != 1])>
                    <a class="k-ware__stand" @if (app(\App\Services\Marketplace\OpenDoors::class)->may('products.view')) href="{{ route('vendor.products.view', [$clearanceProduct->product_id]) }}" @endif tabindex="-1" aria-hidden="true">
                        <img src="{{ getStorageImages(path: $product?->thumbnail_full_url, type: 'backend-product') }}" alt="" loading="lazy">
                    </a>
                    <div class="k-ware__ticket">
                        <b class="k-ware__off k-num" dir="ltr">@if($clearanceConfig?->discount_type == 'flat')
                                {{ percentInFigures(figure: $clearanceProduct->discount_amount) }}
                            @else
                                {{ $clearanceProduct->discount_type === 'flat' ? productMoney(product: $product, amount: $clearanceProduct->discount_amount) : percentInFigures(figure: $clearanceProduct->discount_amount) }}
                            @endif</b>
                        @if ($costs < 0)
                            <strong class="k-num">{{ productMoney(product: $product, amount: $product?->unit_price) }}</strong>
                            <small class="is-wrong"><x-k.icon name="alert" :size="14" />{{ translate('the_discount_is_more_than_the_price') }}</small>
                        @else
                            <strong class="k-num">{{ productMoney(product: $product, amount: $costs) }}</strong>
                            <del class="k-num">{{ productMoney(product: $product, amount: $product?->unit_price) }}</del>
                        @endif
                    </div>
                    <h4 class="k-ware__name"><a @if (app(\App\Services\Marketplace\OpenDoors::class)->may('products.view')) href="{{ route('vendor.products.view', [$clearanceProduct->product_id]) }}" @endif dir="auto">{{ $product?->nameForItsReader() ?? translate('not_found') }}</a></h4>
                    <p class="k-ware__left">
                        @if ($product?->product_type === 'digital')
                            {{ translate('digital') }}
                        @elseif ($left === 0)
                            <b class="is-out">{{ translate('nothing_is_left') }}</b>
                        @else
                            {{ translate('left_in_stock') }}: <b class="k-num">{{ $left }}</b>
                        @endif
                    </p>
                    <div class="k-ware__do">
                        <form action="{{ route('vendor.clearance-sale.product-status-update') }}" data-from="clearance-sale"
                              method="post" id="clearance-sale-product-status{{ $clearanceProduct['id'] }}-form" data-id="clearance-sale-product-status-form">
                            @csrf
                            <input type="hidden" name="product_id" value="{{ $clearanceProduct?->product_id }}">
                            <label class="switcher" for="clearance-sale-product-status{{ $clearanceProduct['id'] }}">
                                <input type="checkbox" class="switcher_input toggle-switch-message" value="1"
                                       {{  $clearanceProduct?->is_active == 1 ? 'checked':'' }}
                                       id="clearance-sale-product-status{{ $clearanceProduct['id'] }}" name="status"
                                       aria-label="{{ translate('status') }}: {{ $product?->nameForItsReader() }}"
                                       data-modal-id="toggle-status-modal"
                                       data-toggle-id="clearance-sale-product-status{{ $clearanceProduct['id'] }}"
                                       data-on-title="{{ asked(translate('show_this_product_in_the_window')) }}"
                                       data-off-title="{{ asked(translate('hide_this_product_from_the_window')) }}"
                                       data-on-message="<p><b dir='auto'>{{ e($product?->nameForItsReader()) }}</b></p><p>{{ translate('customers_buy_it_at_its_last_price') }}</p>"
                                       data-off-message="<p><b dir='auto'>{{ e($product?->nameForItsReader()) }}</b></p><p>{{ translate('it_goes_back_to_its_usual_price_and_keeps_its_place_here') }}</p>">
                                <span class="switcher_control"></span>
                            </label>
                        </form>
                        @if(isset($clearanceConfig->discount_type) && $clearanceConfig->discount_type == 'product_wise')
                            <a href="#discount-update-modal" data-toggle="modal"
                               class="k-round k-round--small discount-edit-btn" data-k-tip="{{ translate('change_its_discount') }}" aria-label="{{ translate('change_its_discount') }}: {{ $product?->nameForItsReader() }}"
                               data-product-id="{{ $clearanceProduct->product_id }}"
                               data-discount-amount="{{ $clearanceProduct?->discount_type == 'flat' ? $unit->amountInABox(product: $clearanceProduct?->product, stored: $clearanceProduct->discount_amount) : $clearanceProduct->discount_amount }}"
                               data-image="{{ getStorageImages(path: $clearanceProduct?->product?->thumbnail_full_url, type: 'backend-product') }}"
                               data-product-name="{{ $clearanceProduct?->product?->nameForItsReader() }}"
                               data-product-brand="{{ $clearanceProduct?->product?->brand?->default_name ?? "" }}"
                               data-product-category="{{ $clearanceProduct?->product?->category?->default_name ?? "" }}"
                               data-product-stock="{{ $clearanceProduct?->product?->current_stock }}"
                               data-product-type="{{ $clearanceProduct?->product?->product_type }}"
                               data-unit-price="{{ productMoney(product: $clearanceProduct?->product, amount: $clearanceProduct?->product?->unit_price) }}"
                               data-id="{{ $clearanceProduct->id }}"
                               data-discount-type="{{ $clearanceProduct->discount_type }}"
                               data-currency-symbol="{{ $unit->symbolOf(product: $clearanceProduct?->product) }}"><x-k.icon name="edit" :size="15" /></a>
                        @endif
                        <button type="button" class="k-round k-round--small stock-clearance-delete-data" data-id="clearance-product-{{ $clearanceProduct->id }}" data-sure="{{ translate('do_you_take_it_out_of_the_window') }}" data-text="{{ translate('it_goes_back_to_its_usual_price_and_can_be_put_in_again') }}" data-confirm="{{ translate('take_it_out_of_the_window') }}" data-k-tip="{{ translate('take_it_out_of_the_window') }}" aria-label="{{ translate('take_it_out_of_the_window') }}: {{ $product?->nameForItsReader() }}"><x-k.icon name="trash" :size="15" /></button>
                        <form action="{{ route('vendor.clearance-sale.clearance-delete',[$clearanceProduct->product_id]) }}"
                              method="post" id="clearance-product-{{ $clearanceProduct->id}}" hidden>
                            @csrf @method('delete')
                        </form>
                    </div>
                </li>
            @endforeach
        </ul>
    @elseif ($isSearched)
        <x-k.empty scene="search_none" :title="translate('no_product_found')" :text="translate('nothing_in_the_window_has_that_name')" />
    @else
        <div class="k-front__bare">
            <span aria-hidden="true"><i></i><i></i><i></i><i></i></span>
            <h4>{{ translate('the_window_is_empty') }}</h4>
            <p>{{ translate($clearanceConfig ? 'put_in_what_you_want_to_sell_off_and_customers_find_it_at_its_lowered_price' : 'say_its_days_and_its_discount_first_then_put_the_goods_in') }}</p>
        </div>
    @endif

    @if ($stockClearanceProduct->hasPages())
        <x-slot:pager>
            <span class="k-pager__info">{{ translate('showing') }} <span class="k-num">{{ $stockClearanceProduct->firstItem() }}–{{ $stockClearanceProduct->lastItem() }}</span> {{ translate('of') }} <span class="k-num">{{ $stockClearanceProduct->total() }}</span></span>
            <div>{!! $stockClearanceProduct->appends(request()->except('page'))->links() !!}</div>
        </x-slot:pager>
    @endif
</x-k.data-view>
