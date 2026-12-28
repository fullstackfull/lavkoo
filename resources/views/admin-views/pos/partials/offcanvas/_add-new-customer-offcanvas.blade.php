@use('App\Services\Address\AddressSchema')
<form action="{{ route('admin.customer.add') }}" method="post" id="add-new-customer-form" class="pos-ajax-form-add-customer" novalidate>
    @csrf
    <div class="offcanvas offcanvas-end k-asks k-newcomer" tabindex="-1" id="offcanvasAddNewCustomer" aria-labelledby="offcanvasAddNewCustomerLabel">
        <div class="offcanvas-header">
            <h2 id="offcanvasAddNewCustomerLabel">{{ translate('Add_new_Customer') }}</h2>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
        <div class="offcanvas-body">
            @include('partials.till._newcomer', ['ui' => 'bs5'])
        </div>
        <div class="offcanvas-footer k-asks__foot">
            <button type="submit" class="k-btn k-btn--primary" id="submit_new_customer">{{ translate('save_the_customer') }}</button>
            <button type="reset" class="k-btn k-btn--secondary">{{ translate('Reset') }}</button>
        </div>
    </div>
    @if (AddressSchema::enabled())
        @include('partials.address._unified-address-script')
    @endif
</form>
