{{-- What is touched on the one side waits on the other, where each gets its discount when the window asks for one per product. --}}
<x-k.dialog id="product-add-modal" size="wide" class="k-fetch" :title="translate('which_goods_go_into_the_window')" :lead="translate('touch_a_product_and_it_waits_beside_until_you_put_them_all_in')">
    <form action="{{route('vendor.clearance-sale.add-product')}}" method="post" class="clearance-add-product" data-k-counter>
        @csrf
        <div class="modal-body k-fetch__sides">
            <div class="select-clearance-product-search">
                <label class="k-search">
                    <x-k.icon name="search" :size="16" />
                    <input type="search" id="searchInput" autocomplete="off" class="k-input search-product-for-clearance-sale"
                           placeholder="{{ translate('Search_Product') }}" aria-label="{{ translate('Search_Product') }}">
                </label>
                <div class="search-result-box k-offered" tabindex="0" role="group" aria-label="{{ translate('Search_Products') }}">
                    @include('vendor-views.promotion.clearance-sale.partials._search-product', ['products' => $products])
                </div>
            </div>
            <div class="k-tray" data-k-tray>
                <p class="k-tray__none search-and-add-product">{{ translate('touch_a_product_and_it_waits_here') }}</p>
                <div class="selected-products clearance-selected-products" id="selected-products">
                    @include('vendor-views.promotion.clearance-sale.partials._select-product')
                </div>
            </div>
        </div>
        <footer class="modal-footer">
            <button class="k-btn k-btn--ghost" type="reset" data-dismiss="modal">{{ translate('Cancel') }}</button>
            <button class="k-btn k-btn--primary clearance-product-add-submit" id="add-products-btn" type="button">{{ translate('put_them_in_the_window') }}<span class="k-num" data-k-chosen></span></button>
        </footer>
    </form>
</x-k.dialog>
