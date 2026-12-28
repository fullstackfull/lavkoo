<form action="{{ route('admin.vat-tax.update') }}" method="post" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate" data-k-bench>
    @csrf
    <div class="offcanvas offcanvas-end k-taxing" tabindex="-1" id="editVatTaxOffcanvas-{{ $vatTax->id }}"
         aria-labelledby="editVatTaxOffcanvas-{{ $vatTax->id }}-name">
        <div class="offcanvas-header">
            <h3 id="editVatTaxOffcanvas-{{ $vatTax->id }}-name">{{ translate('Edit_Vat/Tax') }}</h3>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </div>
        <div class="offcanvas-body">
            @include('taxmodule::6valley.tax.partials._slip', ['rate' => $vatTax->tax_rate, 'says' => $vatTax->name, 'follows' => true])

            <input type="hidden" name="id" value="{{ $vatTax->id }}">
            <x-k.field :label="translate('VAT/TAX_Name')" for="tax-name-{{ $vatTax->id }}" :hint="translate('the_name_stays_as_receipts_already_carry_it')">
                <input type="text" id="tax-name-{{ $vatTax->id }}" name="name" class="form-control" dir="auto" data-required-msg="{{ translate('vat/tax_name_is_required') }}" required readonly
                       placeholder="{{ translate('Type_tax_name')}}" value="{{ $vatTax->name }}"
                       maxlength="50">
            </x-k.field>
            <x-k.field :label="translate('VAT/TAX_Rate')" for="tax-rate-{{ $vatTax->id }}" required :hint="translate('every_order_from_now_on_is_counted_with_the_new_rate')">
                <div class="k-unit">
                    <input type="number" id="tax-rate-{{ $vatTax->id }}" value="{{ $vatTax->tax_rate }}" data-required-msg="{{ translate('tax_rate_is_required') }}" required name="tax_rate"
                           min="0" step="0.001" class="form-control">
                    <span class="k-unit__of">%</span>
                </div>
            </x-k.field>
            <x-k.line :label="translate('Status')" for="update-vat-tax-{{ $vatTax->id }}" kind="switch" :hint="translate('a_tax_that_is_off_stands_on_no_receipt')">
                <label class="switcher" for="update-vat-tax-{{ $vatTax->id }}">
                    <input
                        class="switcher_input"
                        type="checkbox" name="status" value="1"
                        {{ $vatTax->is_active == 1 ? 'checked' : '' }}
                        id="update-vat-tax-{{ $vatTax->id }}"
                    >
                    <span class="switcher_control"></span>
                </label>
            </x-k.line>
        </div>
        <div class="offcanvas-footer k-taxing__foot">
            <x-k.button type="reset">{{ translate('Reset') }}</x-k.button>
            <x-k.button type="submit" variant="primary">{{ translate('Save') }}</x-k.button>
        </div>
    </div>
</form>
