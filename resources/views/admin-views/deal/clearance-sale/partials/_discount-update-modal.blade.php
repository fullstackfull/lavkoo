{{-- The discount of one piece. offers-and-deals.js fills the window from the row it was opened for. --}}
<x-k.dialog id="discount-update-modal" size="narrow" :title="translate('its_discount')">
    <form action="{{route('admin.deal.clearance-sale.update-discount')}}" method="post" class="discount-amount-update">
        @csrf
        <input type="hidden" name="product_id">
        <input type="hidden" name="id">
        <div class="modal-body">
            <div class="k-piece">
                <img src="{{ dynamicAsset(path: 'public/assets/back-end/img/160x160/img2.jpg') }}" alt="">
                <div>
                    <h4 class="product-name" dir="auto"></h4>
                    <strong class="k-num modal-product-price"></strong>
                    <small><span class="modal-product-physical">{{ translate('left_in_stock') }}: <span class="k-num modal-product-stock"></span> ·</span> <span class="modal-product-category"></span> <span class="modal-product-brand-container modal-product-physical">· <span class="modal-product-brand"></span></span></small>
                    <small><bdi class="modal-product-shop"></bdi></small>
                </div>
            </div>
            <div class="k-field">
                <label class="k-field__label" for="clearance_one_discount">{{ translate('Discount Amount') }} <span id="discount-symbol" dir="ltr">(%)</span></label>
                <div class="k-off-field">
                    <input type="text" inputmode="decimal" id="clearance_one_discount" name="discount_amount" class="form-control" dir="ltr" placeholder="{{ 'Ex : 10' }}">
                    <input type="hidden" id="dynamic-currency-symbol" value="{{ getCurrencySymbol(currencyCode: getCurrencyCode()) }}">
                    <select name="discount_type" id="discount_type" class="form-select" aria-label="{{ translate('Discount_Type') }}">
                        <option value="percentage">%</option>
                        <option value="flat">{{ getCurrencySymbol(currencyCode: getCurrencyCode()) }}</option>
                    </select>
                </div>
            </div>
        </div>
        <footer class="modal-footer">
            <button class="k-btn k-btn--ghost" data-bs-dismiss="modal" type="reset">{{ translate('Cancel') }}</button>
            <button class="k-btn k-btn--primary discount-amount-submit" type="button">{{ translate('Update') }}</button>
        </footer>
    </form>
</x-k.dialog>
