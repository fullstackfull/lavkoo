@use('App\Services\Address\AddressCountry')
@use('App\Services\Address\AddressSchema')
@php
    $unifiedAddress = AddressSchema::enabled();
    $livesIn = AddressCountry::ofANewAddress(isStructured: $unifiedAddress) ?? getWebConfig(name: 'country_code');
@endphp
{{-- A customer who is not known yet: who it is comes first, where it lives can wait. What is mistaken is said under its own field. --}}
<form action="{{ route('admin.customer.add') }}" method="post" id="add-new-customer-form" class="pos-ajax-form-add-customer" novalidate>
    @csrf
    <div class="offcanvas offcanvas-end k-asks k-newcomer" tabindex="-1" id="offcanvasAddNewCustomer" aria-labelledby="offcanvasAddNewCustomerLabel">
        <div class="offcanvas-header">
            <h2 id="offcanvasAddNewCustomerLabel">{{ translate('Add_new_Customer') }}</h2>
            <button type="button" class="k-round" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"><x-k.icon name="close" :size="16" /></button>
        </div>
        <div class="offcanvas-body">
            <section class="k-newcomer__two">
                <x-k.field class="form-group" :label="translate('first_name')" for="pos-customer-first" required>
                    <input type="text" name="f_name" id="pos-customer-first" class="form-control" value="{{ old('f_name') }}" autocomplete="off">
                    <div class="invalid-feedback"></div>
                </x-k.field>
                <x-k.field class="form-group" :label="translate('last_name')" for="pos-customer-last" required>
                    <input type="text" name="l_name" id="pos-customer-last" class="form-control" value="{{ old('l_name') }}" autocomplete="off">
                    <div class="invalid-feedback"></div>
                </x-k.field>
                <x-k.field class="form-group" :label="translate('phone')" for="exampleInputPhone" required>
                    <input class="form-control" type="tel" id="exampleInputPhone" value="{{ old('phone') }}" name="phone" autocomplete="off">
                    <div class="invalid-feedback"></div>
                </x-k.field>
                <x-k.field class="form-group" :label="translate('email')" for="pos-customer-email" required>
                    <input type="text" inputmode="email" name="email" id="pos-customer-email" class="form-control" value="{{ old('email') }}" dir="ltr" autocomplete="off" placeholder="name@example.com">
                    <div class="invalid-feedback"></div>
                </x-k.field>
            </section>
            <section>
                <h3>{{ translate('address') }}</h3>
                <x-k.field class="form-group" :label="translate('country')" for="pos-customer-country">
                    <select name="country" id="pos-customer-country" class="custom-select" data-live-search="true">
                        @foreach (AddressCountry::inTheLanguageOfThePage(countries: $countries) as $country)
                            <option value="{{ $country['name'] }}" @selected($country['code'] === $livesIn)>{{ $country['label'] }}</option>
                        @endforeach
                    </select>
                    <div class="invalid-feedback"></div>
                </x-k.field>
                <div class="k-newcomer__two"@if ($unifiedAddress) data-ua-other @endif>
                    <x-k.field class="form-group" :label="translate('city')" for="pos-customer-city">
                        <input type="text" name="city" id="pos-customer-city" class="form-control" value="{{ old('city') }}">
                        <div class="invalid-feedback"></div>
                    </x-k.field>
                    <x-k.field class="form-group" :label="translate('zip_code')" for="pos-customer-zip">
                        @if ($zipCodes)
                            <select name="zip_code" id="pos-customer-zip" class="form-control js-select2-custom" data-live-search="true">
                                @foreach ($zipCodes as $code)
                                    <option value="{{ $code->zipcode }}">{{ $code->zipcode }}</option>
                                @endforeach
                            </select>
                        @else
                            <input type="text" name="zip_code" id="pos-customer-zip" class="form-control" value="{{ old('zip_code') }}" dir="ltr">
                        @endif
                        <div class="invalid-feedback"></div>
                    </x-k.field>
                </div>
                @if ($unifiedAddress)
                    <div class="form-group">
                        @include('partials.address._unified-address-fields', ['ui' => 'bs5', 'idPrefix' => 'pos-offcanvas', 'countrySelector' => 'select[name="country"]'])
                        <div class="invalid-feedback d-block"></div>
                    </div>
                @endif
                <x-k.field class="form-group" :label="translate($unifiedAddress ? 'address_street_details' : 'address')" for="pos-customer-address">
                    <textarea name="address" id="pos-customer-address" class="form-control" rows="2">{{ old('address') }}</textarea>
                    <div class="invalid-feedback"></div>
                </x-k.field>
            </section>
        </div>
        <div class="offcanvas-footer k-asks__foot">
            <button type="submit" class="k-btn k-btn--primary" id="submit_new_customer">{{ translate('save_the_customer') }}</button>
            <button type="reset" class="k-btn k-btn--secondary">{{ translate('Reset') }}</button>
        </div>
    </div>
    @if ($unifiedAddress)
        @include('partials.address._unified-address-script')
    @endif
</form>
