<x-k.dialog id="add-coupon-discount" :title="translate('coupon_discount')" :lead="translate('type_the_code_the_customer_shows_you')" scene="ticket" size="narrow">
    <div class="modal-body">
        <x-k.field :label="translate('coupon_code')" for="coupon_code">
            <input type="text" id="coupon_code" class="form-control k-code-field" name="coupon_code" autocomplete="off" autocapitalize="characters" dir="ltr" data-k-sends=".action-coupon-discount">
        </x-k.field>
    </div>
    <div class="modal-footer">
        <button type="button" class="k-btn k-btn--secondary" id="coupon_close" data-bs-dismiss="modal" data-dismiss="modal">{{ translate('cancel') }}</button>
        <button type="button" class="k-btn k-btn--primary action-coupon-discount" data-error-message="{{ translate('please_enter_coupon_code') }}">{{ translate('take_it_off_the_bill') }}</button>
    </div>
</x-k.dialog>
