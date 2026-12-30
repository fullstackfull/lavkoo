@extends('layouts.front-end.app')

@section('title',translate('shipping_Address'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/css/bootstrap-select.min.css') }}">
    <link rel="stylesheet" href="{{ theme_asset(path: 'public/assets/front-end/plugin/intl-tel-input/css/intlTelInput.css') }}">
@endpush

@section('content')
    <x-lk.area name="buying" />
    @php($billingInputByCustomer=getWebConfig(name: 'billing_input_by_customer'))
{{-- Whether customers are asked for a postcode at all (Delivery restriction settings). When the
     zip allow-list restriction is on the field is always shown — deliveries depend on it. --}}
@php($zipFieldStatus = getWebConfig(name: 'zip_code_field_status') || $zip_restrict_status)
{{-- The structured Saudi address replaces the free-text city and the ZIP code for Saudi Arabia only; rows marked data-ua-other
     are the old ones, shown (and posted) for the other countries. --}}
@php($otherRow = $unified_address ? ' data-ua-other' : '')
@php($countryOfTheShop = \App\Services\Address\AddressCountry::ofANewAddress(isStructured: (bool) $unified_address))
@php($defaultLocation = \App\Services\Storefront\WhereAMapOpens::chosen(getWebConfig(name: 'default_location')))
    <div class="container lk-buys">
        <x-lk.page-head :title="$physical_product_view ? translate('where_shall_your_order_go') : translate('billing_address')">
            @include('web-views.partials._checkout-steps', ['step' => 2])
        </x-lk.page-head>
        <div class="lk-buying">
            <div class="lk-addressed checkout_details">
                @guest('customer')
                    <p class="lk-addressed__door"><x-lk.icon name="user" size="18" />{{ translate('do_you_have_an_account') }} <a class="lk-btn is-text" href="{{ route('customer.auth.login') }}">{{ translate('sign_in') }}</a></p>
                @endguest
                @if ($physical_product_view)
                    @php($shippingAddresses = $shipping_addresses)
                    <input type="hidden" id="physical_product" name="physical_product" value="{{ $physical_product_view ? 'yes':'no' }}">
                    <form method="post" class="lk-address add-another-address" id="address-form" aria-label="{{ translate('shipping_address') }}">
                        @if ($shippingAddresses->count() > 0)
                            @include('web-views.partials._parcel-labels', ['addresses' => $shippingAddresses, 'prefill' => $saved_address_prefill, 'incomplete' => $incomplete_address_ids, 'isBilling' => false])
                        @endif
                        <details class="lk-fold {{ $shippingAddresses->count() == 0 ? 'is-new' : '' }}" @if ($shippingAddresses->count() == 0 || in_array($shippingAddresses->first()?->id, $incomplete_address_ids)) open @endif>
                            <summary><x-lk.icon name="edit" size="18" />{{ translate('change_this_address') }}</summary>
                            <h3>{{ translate('who_receives_it') }}</h3>
                            <div class="lk-pairs">
                            <x-lk.field :label="translate('name_of_who_receives_it')" for="name" :needed="true">
                                <input type="text" name="contact_person_name" id="name" autocomplete="name" aria-required="true" {{ $shippingAddresses->count()==0 ? 'required' : '' }}>
                            </x-lk.field>
                            <x-lk.field :label="translate('phone')" for="phone" :needed="true">
                                <input type="tel" name="phone" id="phone" autocomplete="tel" aria-required="true" {{ $shippingAddresses->count()==0 ? 'required' : '' }}>
                            </x-lk.field>
                            @if (!auth('customer')->check())
                                <x-lk.field class="is-wide" :label="translate('email')" for="email" :needed="true">
                                    <input type="email" name="email" id="email" inputmode="email" autocomplete="email" aria-required="true" {{ $shippingAddresses->count()==0 ? 'required' : '' }}>
                                </x-lk.field>
                            @endif
                            </div>
                            <h3>{{ translate('where_exactly') }}</h3>
                            <div class="lk-pairs">
                            <x-lk.field :label="translate('country')" for="country" :needed="true">
                                <select name="country" id="country" class="form-control selectpicker" data-live-search="true" required>
                                        <option value="" readonly>{{ translate('Select Your Country') }}</option>
                                        @forelse (\App\Services\Address\AddressCountry::inTheLanguageOfThePage(countries: $countries) as $country)
                                            <option value="{{ $country['name'] }}"{{ $country['code'] === $countryOfTheShop ? ' selected' : '' }}>{{ $country['label'] }}</option>
                                        @empty
                                            <option value="">{{ translate('no_country_to_deliver') }}</option>
                                        @endforelse
                                </select>
                            </x-lk.field>
                            <div{{ $otherRow }}>
                                <x-lk.field :label="translate('city')" for="city" :needed="true">
                                    <input type="text" name="city" id="city" autocomplete="address-level2" aria-required="true" {{ $shippingAddresses->count()==0 ? 'required' : '' }}>
                                </x-lk.field>
                            </div>
                            @if ($unified_address)
                                <div class="is-wide">
                                    <div data-ua-saudi hidden>
                                        <x-lk.notice kind="warning" class="ua-notice" role="alert" data-ua-complete-notice data-previous-city-label="{{ translate('address_previous_city') }}" hidden>{{ translate('address_complete_required') }}<div data-ua-previous-city></div></x-lk.notice>
                                    </div>
                                    @include('partials.address._unified-address-fields', ['address' => null, 'ui' => 'bs4', 'idPrefix' => 'ship', 'namePrefix' => '', 'countrySelector' => '#country'])
                                </div>
                            @endif
                            <x-lk.field class="is-wide" :label="$unified_address ? translate('address_street_details') : translate('address')" for="address" :needed="true">
                                <textarea rows="2" id="address" name="address" autocomplete="street-address" aria-required="true" {{ $shippingAddresses->count()==0 ? 'required' : '' }}></textarea>
                                <span class="lk-field__wrong map-address-alert opacity-0">{{ translate('you_need_to_select_address_from_your_selected_country') }}</span>
                            </x-lk.field>
                            <div class="{{ $zipFieldStatus ? '' : 'd-none' }}"{{ $otherRow }}>
                                <x-lk.field :label="translate('zip_code')" :for="$zip_restrict_status == 1 ? 'select2-zip-container' : 'zip'" :needed="(bool) $zip_restrict_status">
                                    @if ($zip_restrict_status == 1)
                                        <select name="zip" id="select2-zip-container" class="form-control selectpicker" data-live-search="true" required>
                                        @forelse ($zip_codes as $code)
                                            <option value="{{ $code->zipcode }}">{{ $code->zipcode }}</option>
                                        @empty
                                            <option value="">{{ translate('no_zip_to_deliver') }}</option>
                                        @endforelse
                                        </select>
                                    @else
                                        <input type="text" name="zip" id="zip" inputmode="numeric" autocomplete="postal-code">
                                    @endif
                                </x-lk.field>
                            </div>
                            <x-lk.field :label="translate('address_type')" for="address_type">
                                <x-lk.select><select name="address_type" id="address_type">
                                    <option value="permanent">{{ translate('permanent') }}</option>
                                    <option value="home">{{ addressTypeName(type: 'home') }}</option>
                                    <option value="office">{{ translate('office') }}</option>
                                    <option value="others">{{ addressTypeName(type: 'others') }}</option>
                                </select></x-lk.select>
                            </x-lk.field>
                            </div>
                            @if (getWebConfig('map_api_status') ==1 )
                                <div class="lk-map location-map-canvas-area map-area-alert-border">
                                    <input id="pac-input" class="controls location-search-input-field" title="{{ translate('search_your_location_here') }}" type="text" placeholder="{{ translate('search_here') }}">
                                    <div class="lk-map__ground" id="location_map_canvas"></div>
                                </div>
                            @endif
                            <label class="lk-choice is-many is-plain" id="save_address_label">
                                <input type="hidden" name="shipping_method_id" id="shipping_method_id" value="0">
                                @if (auth('customer')->check())
                                    <input type="checkbox" name="save_address" id="save_address"><span class="lk-choice__mark" aria-hidden="true"></span><span class="lk-choice__said">{{ translate('save_this_Address') }}</span>
                                @endif
                            </label>
                            <input type="hidden" id="latitude" name="latitude" value="{{ $defaultLocation?$defaultLocation['lat']:0 }}" required readonly>
                            <input type="hidden" id="longitude" name="longitude" value="{{ $defaultLocation?$defaultLocation['lng']:0 }}" required readonly>
                        </details>
                    </form>

                    @if (!Auth::guard('customer')->check() && $web_config['guest_checkout_status'])
                        @include('web-views.partials._account-from-the-order')
                    @endif
                @endif

                @if ($billingInputByCustomer)
                    @php($billingAddresses = $billing_addresses)
                    <section class="lk-bill-to" aria-label="{{ translate('billing_address') }}">
                        @if ($physical_product_view)
                            <h2>{{ translate('billing_address') }}</h2>
                            {{-- Ticked from the start: nearly every bill goes where the parcel goes. Without the tick its own form unfolds. --}}
                            <label class="lk-choice is-many">
                                <input type="checkbox" id="same_as_shipping_address" name="same_as_shipping_address" class="action-hide-billing-address" checked><span class="lk-choice__mark" aria-hidden="true"></span>
                                <span class="lk-choice__said"><span class="lk-choice__title">{{ translate('same_as_shipping_address') }}</span></span>
                            </label>
                        @endif

                        @if (!$physical_product_view)
                            <x-lk.notice>{{ translate('When you input all the required information and save or update it, this billing address will be stored for future purchases.') }}</x-lk.notice>
                        @endif

                        <form method="post" class="lk-address" id="billing-address-form">
                            <div id="hide_billing_address">
                        @if ($billingAddresses->count() > 0)
                            @include('web-views.partials._parcel-labels', ['addresses' => $billingAddresses, 'prefill' => $saved_address_prefill, 'incomplete' => $incomplete_address_ids, 'isBilling' => true])
                        @endif
                        <details class="lk-fold {{ $billingAddresses->count() == 0 ? 'is-new' : '' }}" @if ($billingAddresses->count() == 0 || in_array($billingAddresses->first()?->id, $incomplete_address_ids)) open @endif>
                            <summary><x-lk.icon name="edit" size="18" />{{ translate('change_this_address') }}</summary>
                            <h3>{{ translate('who_the_bill_is_for') }}</h3>
                            <div class="lk-pairs">
                            <x-lk.field :label="translate('full_name')" for="billing_contact_person_name" :needed="true">
                                <input type="text" name="billing_contact_person_name" id="billing_contact_person_name" autocomplete="name" aria-required="true" {{ $billingAddresses->count()==0 ? 'required' : '' }}>
                            </x-lk.field>
                            <x-lk.field :label="translate('phone')" for="billing_phone" :needed="true">
                                <input type="tel" class="phone-input-with-country-picker-2" name="billing_phone" id="billing_phone" autocomplete="tel" aria-required="true" {{ $billingAddresses->count()==0 ? 'required' : '' }}>
                            </x-lk.field>
                            @if (!auth('customer')->check())
                                <x-lk.field class="is-wide" :label="translate('email')" for="billing_contact_email" :needed="true">
                                    <input type="email" name="billing_contact_email" id="billing_contact_email" inputmode="email" autocomplete="email" aria-required="true" {{ $billingAddresses->count()==0 ? 'required' : '' }}>
                                </x-lk.field>
                            @endif
                            </div>
                            <h3>{{ translate('where_exactly') }}</h3>
                            <div class="lk-pairs">
                            <x-lk.field :label="translate('country')" for="billing_country" :needed="true">
                                <select name="billing_country" id="billing_country" class="form-control selectpicker" data-live-search="true">
                                        <option value="" readonly>{{ translate('Select Your Country') }}</option>
                                        @foreach (\App\Services\Address\AddressCountry::inTheLanguageOfThePage(countries: $countries) as $country)
                                            <option value="{{ $country['name'] }}"{{ $country['code'] === $countryOfTheShop ? ' selected' : '' }}>{{ $country['label'] }}</option>
                                        @endforeach
                                </select>
                            </x-lk.field>
                            <div{{ $otherRow }}>
                                <x-lk.field :label="translate('city')" for="billing_city" :needed="true">
                                    <input type="text" name="billing_city" id="billing_city" autocomplete="address-level2" aria-required="true" {{ $billingAddresses->count()==0 ? 'required' : '' }}>
                                </x-lk.field>
                            </div>
                            @if ($unified_address)
                                <div class="is-wide">
                                    <div data-ua-saudi hidden>
                                        <x-lk.notice kind="warning" class="ua-notice" role="alert" data-ua-complete-notice data-previous-city-label="{{ translate('address_previous_city') }}" hidden>{{ translate('address_complete_required') }}<div data-ua-previous-city></div></x-lk.notice>
                                    </div>
                                    @include('partials.address._unified-address-fields', ['address' => null, 'ui' => 'bs4', 'idPrefix' => 'billing', 'namePrefix' => 'billing_', 'countrySelector' => '#billing_country'])
                                </div>
                            @endif
                            <x-lk.field class="is-wide" :label="$unified_address ? translate('address_street_details') : translate('address')" for="billing_address" :needed="true">
                                <textarea rows="2" id="billing_address" name="billing_address" autocomplete="street-address" aria-required="true" {{ $billingAddresses->count()==0 ? 'required' : '' }}></textarea>
                                <span class="lk-field__wrong map-address-alert opacity-0">{{ translate('you_need_to_select_address_from_your_selected_country') }}</span>
                            </x-lk.field>
                            <div class="{{ $zipFieldStatus ? '' : 'd-none' }}"{{ $otherRow }}>
                                <x-lk.field :label="translate('zip_code')" :for="$zip_restrict_status ? 'billing_zip' : 'billing_zip'" :needed="(bool) $zip_restrict_status">
                                    @if ($zip_restrict_status)
                                        <select name="billing_zip" id="billing_zip" class="form-control selectpicker" data-live-search="true">
                                        @foreach ($zip_codes as $code)
                                            <option value="{{ $code->zipcode }}">{{ $code->zipcode }}</option>
                                        @endforeach
                                        </select>
                                    @else
                                        <input type="text" name="billing_zip" id="billing_zip" inputmode="numeric" autocomplete="postal-code">
                                    @endif
                                </x-lk.field>
                            </div>
                            <x-lk.field :label="translate('address_type')" for="billing_address_type">
                                <x-lk.select><select name="billing_address_type" id="billing_address_type">
                                    <option value="permanent">{{ translate('permanent') }}</option>
                                    <option value="home">{{ addressTypeName(type: 'home') }}</option>
                                    <option value="office">{{ translate('office') }}</option>
                                    <option value="others">{{ addressTypeName(type: 'others') }}</option>
                                </select></x-lk.select>
                            </x-lk.field>
                            </div>
                            @if (getWebConfig('map_api_status') ==1 )
                                <div class="lk-map map-area-alert-border location-map-billing-canvas-area">
                                    <input id="pac-input-billing" class="controls location-search-input-field" title="{{ translate('search_your_location_here') }}" type="text" placeholder="{{ translate('search_here') }}">
                                    <div class="lk-map__ground" id="location_map_canvas_billing"></div>
                                </div>
                            @endif
                            <input type="hidden" name="billing_method_id" id="billing_method_id" value="0">
                            @if (auth('customer')->check())
                                <label class="lk-choice is-many is-plain" id="save-billing-address-label">
                                    <input type="checkbox" name="save_address_billing" id="save_address_billing"><span class="lk-choice__mark" aria-hidden="true"></span><span class="lk-choice__said">{{ translate('save_this_Address') }}</span>
                                </label>
                            @endif
                            <input type="hidden" id="billing_latitude" name="billing_latitude" value="{{ $defaultLocation?$defaultLocation['lat']:0 }}" required readonly>
                            <input type="hidden" id="billing_longitude" name="billing_longitude" value="{{ $defaultLocation?$defaultLocation['lng']:0 }}" required readonly>
                        </details>
                            </div>
                        </form>
                    </section>

                    @if (!Auth::guard('customer')->check() && $web_config['guest_checkout_status'] && !$physical_product_view)
                        @include('web-views.partials._account-from-the-order')
                    @endif
                @endif
                @include('web-views.partials._chosen-so-far', ['withAddress' => false])
            </div>
            @include('web-views.partials._order-summary')
        </div>
    </div>

    <span id="message-save-this-address" data-text="{{ auth('customer')->check() ? translate('save_this_Address') : '' }}"></span>
    <span id="message-update-this-address" data-text="{{ translate('Update_this_Address') }}"></span>
    <span id="route-customer-choose-shipping-address-other" data-url="{{ route('customer.choose-shipping-address-other') }}" data-missing="{{ translate('complete_the_marked_fields') }}"></span>
    <span id="default-latitude-address" data-value="{{ \App\Services\Storefront\WhereAMapOpens::at()['lat'] }}"></span>
    <span id="default-longitude-address" data-value="{{ \App\Services\Storefront\WhereAMapOpens::at()['lng'] }}"></span>
    <span id="route-action-checkout-function" data-route="checkout-details"></span>
    <span id="system-country-restrict-status" data-value="{{ $country_restrict_status }}"></span>
    @if($unified_address)
        @include('partials.address._unified-address-script')
    @endif
@endsection

@push('script')
    <script>
        "use strict";
        const deliveryRestrictedCountries = @json($countriesName);
        function deliveryRestrictedCountriesCheck(countryOrCode, elementSelector, inputElement) {
            const foundIndex = deliveryRestrictedCountries.findIndex(country => country.toLowerCase() === countryOrCode.toLowerCase());
            if (foundIndex !== -1) {
                $(elementSelector).removeClass('map-area-alert-danger');
                $(inputElement).parent().find('.map-address-alert').removeClass('opacity-100').addClass('opacity-0')
            } else {
                $(elementSelector).addClass('map-area-alert-danger');
                $(inputElement).val('')
                $(inputElement).parent().find('.map-address-alert').removeClass('opacity-0').addClass('opacity-100')
            }
        }
    </script>

    <script src="{{ theme_asset(path: 'public/assets/front-end/js/bootstrap-select.min.js') }}"></script>
    <script src="{{ theme_asset(path: 'public/assets/front-end/js/shipping.js') }}"></script>
    @if($unified_address)
        @include('web-views.partials.address._storefront-address-guard', ['forms' => [
            ['form' => '#address-form', 'country' => '#country', 'street' => '#address', 'phone' => '#phone'],
            ['form' => '#billing-address-form', 'country' => '#billing_country', 'street' => '#billing_address', 'phone' => '#billing_phone'],
        ]])
        @include('web-views.partials.address._checkout-address-prefill', ['forms' => [
            ['form' => '#address-form', 'country' => '#country', 'select' => 'shipping_method_select', 'updateBox' => '#update_address'],
            ['form' => '#billing-address-form', 'country' => '#billing_country', 'select' => 'billing_method_select', 'updateBox' => '#update_billing_address'],
        ]])
    @endif

    @if(getWebConfig('map_api_status') ==1 )
        <script
            src="https://maps.googleapis.com/maps/api/js?key={{getWebConfig('map_api_key')}}&callback=mapsShopping&loading=async&libraries=places&v=3.56"
            defer>
        </script>
    @endif
@endpush

@push('phone_input_assets')
    @include('layouts.front-end.partials._phone-input-assets')
@endpush
