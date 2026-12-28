{{-- The one product of a deal of the day: an open list with its search; the touched one is the one that is sent. Pass $products and $chosen (its id, or null). --}}
<x-k.part :title="translate('which_product')" :lead="translate('touch_the_product_that_is_to_stand_in_the_niche')">
    <div class="k-part__fields" data-k-one-of>
        <input type="text" class="product_id" name="product_id" value="{{ $chosen }}" data-k-name="{{ translate('product') }}" data-required-msg="{{ translate('please_select_a_product') }}" required hidden>
        <div class="dropdown select-product-search">
            <label class="k-search">
                <x-k.icon name="search" :size="16" />
                <input type="search" autocomplete="off" class="k-input js-form-search search-bar-input search-all-type-product" placeholder="{{ translate('search_by_product_name') }}" aria-label="{{ translate('search_by_product_name') }}">
            </label>
            <div class="search-result-box k-offered" tabindex="0" role="group" aria-label="{{ translate('products') }}">
                @include('admin-views.partials._search-product',['products'=>$products])
            </div>
        </div>
    </div>
</x-k.part>
