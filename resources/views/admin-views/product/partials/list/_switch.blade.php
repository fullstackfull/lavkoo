{{-- Kept as the project's confirm-modal switcher: turning a product off
     removes it from the storefront, so it keeps its confirmation step. --}}
<form action="{{ route('admin.products.status-update') }}" method="post"
      id="product-status{{ $product['id'] }}-form" class="admin-product-status-form">
    @csrf
    <input type="hidden" name="id" value="{{ $product['id'] }}">
    <label class="switcher" for="products-status-update-{{ $product['id'] }}">
        <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status"
               id="products-status-update-{{ $product['id'] }}" aria-label="{{ translate('status') }}: {{ $product['name'] }}"
               {{ $product['status'] == 1 ? 'checked' : '' }}
               data-modal-type="input-change-form"
               data-modal-form="#product-status{{ $product['id'] }}-form"
               data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-on.png') }}"
               data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/product-status-off.png') }}"
               data-on-title="{{ translate('Want_to_Turn_ON') . ' ' . str_replace("'", '`', $product['name']) . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
               data-off-title="{{ translate('Want_to_Turn_OFF') . ' ' . str_replace("'", '`', $product['name']) . (Session::get('direction') === 'rtl' ? '؟' : '?') }}"
               data-on-message="<p>{{ translate('if_enabled_this_product_will_be_available_on_the_website_and_customer_app') }}</p>"
               data-off-message="<p>{{ translate('if_disabled_this_product_will_be_hidden_from_the_website_and_customer_app') }}</p>">
        <span class="switcher_control"></span>
    </label>
</form>
