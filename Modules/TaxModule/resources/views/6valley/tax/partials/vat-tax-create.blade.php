<form action="{{ route('admin.vat-tax.store') }}" method="post" class="form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate" data-k-bench>
    @csrf
    <div class="offcanvas offcanvas-end k-taxing" tabindex="-1" id="createVatTaxOffcanvas"
         aria-labelledby="createVatTaxOffcanvas-name">
        <div class="offcanvas-header">
            <h3 id="createVatTaxOffcanvas-name">{{ translate('Create_Vat/Tax') }}</h3>
            <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
        </div>
        <div class="offcanvas-body">
            @include('taxmodule::6valley.tax.partials._slip', ['rate' => old('tax_rate') ?? 0, 'says' => old('name'), 'follows' => true])

            <x-k.field :label="translate('VAT/TAX_Name')" for="tax-name" required :hint="translate('customers_read_it_on_the_receipt_and_the_invoice_and_it_cannot_be_changed_later')">
                <input type="text" id="tax-name" name="name" class="form-control" dir="auto" data-required-msg="{{ translate('name_field_is_required') }}" required
                       placeholder="{{ translate('Type_tax_name')}}" value="{{ old('name') }}"
                       maxlength="50">
            </x-k.field>
            <x-k.field :label="translate('VAT/TAX_Rate')" for="tax_rate" required>
                <div class="k-unit">
                    <input type="number" value="{{ old('tax_rate') }}" data-required-msg="{{ translate('tax_rate_is_required') }}" required name="tax_rate"
                           min="0" step="0.001" id="tax_rate" class="form-control">
                    <span class="k-unit__of">%</span>
                </div>
            </x-k.field>
            <x-k.line :label="translate('Status')" for="create-vat-tax" kind="switch" :hint="translate('a_tax_that_is_off_stands_on_no_receipt')">
                <label class="switcher" for="create-vat-tax">
                    <input
                        class="switcher_input"
                        type="checkbox" name="status" value="1"
                        checked
                        id="create-vat-tax"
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
