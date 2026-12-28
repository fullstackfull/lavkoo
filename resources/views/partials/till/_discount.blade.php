@php($givenAs = ($currentCustomerSessionInfo['ext_discount_type'] ?? '') === 'percent' ? 'percent' : 'amount')
<x-k.dialog id="add-discount" :title="translate('extra_Discount')" :lead="translate('what_the_shop_lets_go_of_this_bill')" scene="gift" size="narrow">
    <div class="modal-body">
        <x-k.field :label="translate('type')" for="type_ext_dis">
            <select name="type" id="type_ext_dis" class="form-control">
                <option value="amount" @selected($givenAs === 'amount')>{{ translate('amount') }}</option>
                <option value="percent" @selected($givenAs === 'percent')>{{ translate('percent') }} (%)</option>
            </select>
            <x-k.choose for="type_ext_dis" look="words" :label="translate('type')">
                <x-k.choice value="amount">{{ translate('amount') }}</x-k.choice>
                <x-k.choice value="percent">{{ translate('percent') }} (%)</x-k.choice>
            </x-k.choose>
        </x-k.field>
        <x-k.field :label="translate('discount')" for="dis_amount">
            <input type="text" inputmode="decimal" value="{{ $currentCustomerSessionInfo['ext_discount'] ?? 0 }}" id="dis_amount" class="form-control no-negative-input only-number-input-with-decimal-point" name="discount" dir="ltr" data-k-sends=".action-extra-discount">
        </x-k.field>
    </div>
    <div class="modal-footer">
        <button type="button" class="k-btn k-btn--secondary" data-bs-dismiss="modal" data-dismiss="modal">{{ translate('cancel') }}</button>
        <button type="button" class="k-btn k-btn--primary action-extra-discount" data-error-message="{{ translate('please_enter_discount_amount') }}">{{ translate('take_it_off_the_bill') }}</button>
    </div>
</x-k.dialog>
