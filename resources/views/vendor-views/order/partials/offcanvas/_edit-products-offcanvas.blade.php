{{-- The basket of the order, opened again. order-edit.js searches, counts and saves. --}}
<form class="update-order-product-form"
      action="{{ route('vendor.orders.edit-order-generate') }}"
      data-update="{{ route('vendor.orders.edit-order-product-list-update') }}"
      method="POST">
    @csrf
    <div class="offcanvas-sidebar k-sheet k-order__basket" id="offcanvasEditProducts" role="dialog" aria-modal="true" aria-labelledby="offcanvasEditProductsLabel">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content">
        <header class="offcanvas-header">
            <h2 id="offcanvasEditProductsLabel">{{ translate('Edit_Products') }} <small class="k-num">{{ $order['id'] }}</small></h2>
            @include('vendor-views.order.partials._state', ['status' => $order['order_status']])
            <button type="button" class="k-round k-round--small" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </header>
        <div class="offcanvas-body">
            <div class="dropdown select-order-edit-product-search k-order__look">
                <div class="search-form" id="customSearchToggle">
                    <x-k.icon name="search" :size="18" />
                    <input type="search" class="form-control search-product-for-order-edit" autocomplete="off"
                           placeholder="{{ translate('search_by_name_or_barcode_to_add') }}" aria-label="{{ translate('search_by_name_or_barcode_to_add') }}">
                </div>
                <div class="dropdown-menu">
                    <div class="search-result-box">
                        @include('vendor-views.order.partials._search-product', ['products' => $allProductsList, 'orderId' => $order['id'], 'order' => $order])
                    </div>
                </div>
            </div>
            <p class="k-order__aside"><x-k.icon name="bulb" :size="18" /> <span>{{ translate('the_products_take_the_price_of_today_so_cancel_to_keep_the_old_bill') }}</span></p>
            <div id="edit-order-products-list">
                @include("vendor-views.order.partials.offcanvas._edit-order-products-list", ['order' => $order])
            </div>
        </div>
        <footer class="offcanvas-footer k-order__ends">
            <p>{{ translate('total_amount') }} <b class="edit-order-total-amount k-num">{{ orderMoney(order: $order, amount: $editOrderSummary['order_amount']) }}</b> <small>{{ translate('with_tax_and_the_rest') }}</small></p>
            <button type="reset" class="k-btn k-btn--ghost" data-dismiss="offcanvas">{{ translate('Cancel') }}</button>
            <button type="submit" class="k-btn k-btn--primary update-cart-btn" data-loading-text="{{ translate('Processing') }}"><span>{{ translate('save_the_order') }}</span></button>
        </footer>
        </div>
    </div>
</form>
