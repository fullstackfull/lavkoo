@use('App\Services\Address\AddressSchema')
<form action="{{ route('vendor.customer.add') }}" method="post" id="product_form" class="pos-ajax-form-add-customer" novalidate>
    @csrf
    <div class="offcanvas-sidebar k-asks k-newcomer offcanvasAddNewCustomer" id="offcanvasAddNewCustomer">
        <div class="offcanvas-overlay" data-dismiss="offcanvas"></div>
        <div class="offcanvas-content" role="dialog" aria-modal="true" aria-labelledby="offcanvasAddNewCustomerLabel">
            <header class="offcanvas-header">
                <h2 id="offcanvasAddNewCustomerLabel">{{ translate('Add_new_Customer') }}</h2>
                <button type="button" class="k-round" data-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
            </header>
            <div class="offcanvas-body">
                @include('partials.till._newcomer', ['ui' => 'bs4'])
            </div>
            <footer class="offcanvas-footer k-asks__foot">
                <button type="reset" class="k-btn k-btn--secondary">{{ translate('Reset') }}</button>
                <button type="submit" class="k-btn k-btn--primary" id="submit_new_customer">{{ translate('save_the_customer') }}</button>
            </footer>
        </div>
    </div>
    @if (AddressSchema::enabled())
        @include('partials.address._unified-address-script')
    @endif
</form>
