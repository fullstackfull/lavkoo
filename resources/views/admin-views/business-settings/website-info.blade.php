@php
    use App\Enums\GlobalConstant;
    use App\Services\Address\AddressCountry;
    use App\Services\Storefront\HomeCountry;
    use App\Services\Storefront\StorefrontCurrency;
    use App\Services\Storefront\StorefrontResolver;

    $countryCode = getWebConfig(name: 'country_code');
    // A register of Saudi Arabia: a shop of another country is asked for its number only where one is written down.
    $isOnTheBusinessPlatform = HomeCountry::is('SA') || StorefrontResolver::fromConfig()->isEnabled() || filled(getWebConfig(name: 'company_platform_no'));
    $timeZone = getWebConfig(name: 'timezone');
    $commission = getWebConfig('sales_commission');
    $signOfTheShop = getCurrencySymbol(currencyCode: getCurrencyCode(type: 'default'));
@endphp
@extends('layouts.admin.app')

@section('title', translate('general_Settings'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')
        @include('admin-views.business-settings.partials._shop-door')

        <x-k.bench>
            <form id="web-config-form" action="{{ route('admin.business-settings.web-config.update') }}" method="POST" enctype="multipart/form-data" class="get-checked-required-field form-advance-inputs-validation form-advance-file-validation form-advance-validation non-ajax-form-validate k-pane k-sheet" novalidate>
                @csrf

                <x-k.part :title="translate('Basic_Information')" :lead="translate('here_you_setup_your_all_business_information') . '.'">
                    <x-k.line :label="translate('Company_Name')" for="company-name" required>
                        <input type="text" name="company_name" id="company-name" class="form-control" placeholder="{{ translate('type_your_company_name') }}" value="{{ $businessSetting['company_name'] }}" required="" data-required-msg="{{ translate('company_name_is_required') }}">
                    </x-k.line>
                    <x-k.line :label="translate('Email')" for="company-email" required>
                        <input type="email" name="company_email" id="company-email" class="form-control" dir="ltr" placeholder="{{ translate('Type_your_email') }}" value="{{ $businessSetting['company_email'] }}" required="" data-required-msg="{{ translate('company_email_is_required') }}">
                    </x-k.line>
                    <x-k.line :label="translate('Phone')" for="company-phone" required>
                        <input class="form-control" type="tel" name="company_phone" id="company-phone" dir="ltr" value="{{ $businessSetting['company_phone'] }}" placeholder="+{{ HomeCountry::diallingCode() . HomeCountry::numberLike() }}">
                    </x-k.line>
                    <x-k.line :label="translate('pagination')" for="pagination_limit" :hint="translate('this_number_indicates_how_much_data_will_be_shown_in_the_list_or_table')" required>
                        <input type="text" name="pagination_limit" class="form-control k-short" inputmode="numeric"
                               placeholder="{{ '25' }}" id="pagination_limit" data-required-msg="{{ translate('pagination_limit_field_is_required') }}"
                               value="{{ $businessSetting['pagination_limit'] }}" required step="1" min="1" oninput="this.value = this.value.replace(/[^0-9]/g, '')">
                    </x-k.line>
                </x-k.part>

                <x-k.part :title="translate('where_the_shop_is')">
                    <x-k.line :label="translate('Country')" for="country" required>
                        <select class="custom-select" id="country" name="country_code" data-placeholder="{{ translate('Select_from_dropdown') }}">
                            <option></option>
                            @foreach (AddressCountry::inTheLanguageOfThePage(countries: COUNTRIES) as $country)
                                <option value="{{ $country['code'] }}" {{ $countryCode ? ($countryCode == $country['code'] ? 'selected' : '') : '' }}>{{ $country['label'] }}</option>
                            @endforeach
                        </select>
                    </x-k.line>
                    <x-k.line :label="translate('Time_Zone')" for="timezone" required>
                        <select class="custom-select" name="timezone" id="timezone" data-placeholder="{{ translate('Select_from_dropdown') }}">
                            <option></option>
                            @if ($timeZone && !in_array($timeZone, array_column(GlobalConstant::TIMEZONE_ARRAY, 'value')))
                                <option value="{{ $timeZone }}" selected>{{ $timeZone }}</option>
                            @endif
                            @foreach (GlobalConstant::TIMEZONE_ARRAY as $timeZoneArray)
                                <option value="{{ $timeZoneArray['value'] }}" {{ $timeZone ? ($timeZone == $timeZoneArray['value'] ? 'selected' : '') : '' }}>{{ $timeZoneArray['name'] }}</option>
                            @endforeach
                        </select>
                    </x-k.line>
                    <x-k.line :label="translate('Address')" for="shop-address" :hint="translate('enter_your_business_address,_or_simply_tap_the_map_to_pinpoint_your_location._the_address_field_will_automatically_update.')" required>
                        <textarea class="form-control" name="shop_address" id="shop-address" rows="2" data-required-msg="{{ translate('shop_address_is_required') }}"
                                  placeholder="{{ translate('Ex : House#38, Road#04, Demo City') }}" required>{{ $businessSetting['shop_address'] }}</textarea>
                    </x-k.line>
                    {{-- The map opens in the country of the shop; the fields stay empty until somebody chooses a place on it. --}}
                    @php($middle = \App\Services\Storefront\WhereAMapOpens::at())
                    @php($place = \App\Services\Storefront\WhereAMapOpens::chosen($businessSetting['default_location']))
                    <div class="k-map {{ getWebConfig('map_api_status') == 1 ? '' : 'd-none' }}">
                        <input id="map-pac-input" class="form-control max-w-180 mt-1 position-absolute" title="{{ translate('search_your_location_here') }}" type="text" placeholder="{{ translate('search_here') }}" />
                        <div id="location-map-canvas"></div>
                        <div class="k-map__where" dir="ltr">
                            <span>{{ translate('latitude') }} <b id="get-default-latitude" data-latitude="{{ $middle['lat'] }}">{{ $place['lat'] ?? translate('not_set') }}</b></span>
                            <span>{{ translate('longitude') }} <b id="get-default-longitude" data-longitude="{{ $middle['lng'] }}">{{ $place['lng'] ?? translate('not_set') }}</b></span>
                            <input type="hidden" id="latitude" name="latitude" value="{{ $place['lat'] ?? '' }}">
                            <input type="hidden" id="longitude" name="longitude" value="{{ $place['lng'] ?? '' }}">
                        </div>
                    </div>
                </x-k.part>

                <x-k.part :title="translate('registration_numbers')" :lead="translate('each_number_stands_at_the_foot_of_the_site_once_it_is_filled_in')">
                    <div class="k-fields k-part__fields">
                        <x-k.field :label="translate('commercial_registration_number')" for="company-registration-no" name="company_registration_no">
                            <input type="text" class="form-control" id="company-registration-no" name="company_registration_no" maxlength="40" dir="ltr"
                                   value="{{ getWebConfig(name: 'company_registration_no') }}" placeholder="{{ translate('optional') }}">
                        </x-k.field>
                        <x-k.field :label="translate('vat_number')" for="company-vat-no" name="company_vat_no">
                            <input type="text" class="form-control" id="company-vat-no" name="company_vat_no" maxlength="40" dir="ltr"
                                   value="{{ getWebConfig(name: 'company_vat_no') }}" placeholder="{{ translate('optional') }}">
                        </x-k.field>
                        @if ($isOnTheBusinessPlatform)
                        <x-k.field :label="translate('business_platform_number')" for="company-platform-no" name="company_platform_no">
                            <input type="text" class="form-control" id="company-platform-no" name="company_platform_no" maxlength="40" dir="ltr"
                                   value="{{ getWebConfig(name: 'company_platform_no') }}" placeholder="{{ translate('optional') }}">
                        </x-k.field>
                        @endif
                    </div>
                </x-k.part>

                <x-k.part :title="translate('Currency_Setup')" :lead="translate('here_you_can_manage_currency_settings_to_match_with_your_business_criteria')">
                    <x-slot:beside>
                        <x-k.button :href="route('admin.system-setup.currency.view')" target="_blank" variant="secondary" size="sm" icon-end="arrow-out">{{ translate('all_currencies') }}</x-k.button>
                    </x-slot:beside>
                    @if(!$businessSetting['gateway_currency_support'])
                        <x-k.word tone="danger">
                            {{ translate('no_payment_gateway_that_is_switched_on_takes_the_currency') }}: {{ $systemCurrency->name }}.
                            {{ translate('switch_on_a_gateway_that_takes_it_so_that_digital_payment_works') }}.
                        </x-k.word>
                    @endif
                    <x-k.line :label="translate('currency')" for="currency-id" required>
                        <select name="currency_id" id="currency-id" class="custom-select" data-placeholder="{{ translate('Select_from_dropdown') }}">
                            <option></option>
                            @foreach ($CurrencyList as $item)
                                @php($sample = app(StorefrontCurrency::class)->sampleOf(currency: $item))
                                <option value="{{ $item->id }}" data-k-left="{{ $sample['left'] }}" data-k-right="{{ $sample['right'] }}" {{ $item->id == $businessSetting['system_default_currency'] ? 'selected' : '' }}>{{ $item->name }}</option>
                            @endforeach
                        </select>
                    </x-k.line>
                    <x-k.line :label="translate('Currency_Position')" kind="middle" required>
                        <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('Currency_Position') }}">
                            <label for="currency_position_left"><input class="visually-hidden" type="radio" name="currency_symbol_position" id="currency_position_left" value="left" {{ $businessSetting['currency_symbol_position'] == 'left' ? 'checked' : '' }}>({{ $signOfTheShop }}) {{ translate('left') }}</label>
                            <label for="currency_position_right"><input class="visually-hidden" type="radio" name="currency_symbol_position" id="currency_position_right" value="right" {{ $businessSetting['currency_symbol_position'] == 'right' ? 'checked' : '' }}>({{ $signOfTheShop }}) {{ translate('right') }}</label>
                        </div>
                    </x-k.line>
                    <x-k.line :label="translate('Digit_After_Decimal_Point')" for="decimal-point-settings" :hint="translate('decimals_are_those_of_each_currency_and_this_number_is_for_a_currency_without_its_own')" required>
                        <input type="number" value="{{ $businessSetting['decimal_point_settings'] }}" required data-required-msg="{{ translate('decimal_point_settings_is_required') }}"
                               name="decimal_point_settings" id="decimal-point-settings" class="form-control k-short" min="0" placeholder="{{ translate('ex: 2') }}">
                    </x-k.line>
                </x-k.part>

                <x-k.part :title="translate('Business_Model_Setup')" :lead="translate('here_you_can_setup_which_type_of_business_model_you_want_to_sell_your_products_you_can_choose_only_one_option_at_a_time.')">
                    <div class="k-choices" role="radiogroup" aria-label="{{ translate('Select_Business_Model') }}">
                        <div class="k-choice k-choice--pictured">
                            <x-k.scene name="door" :height="76" />
                            <input class="form-check-input" type="radio" name="business_mode" id="business-mode-single-vendor" value="single" {{ $businessSetting['business_mode'] == 'single' ? 'checked' : '' }}>
                            <label for="business-mode-single-vendor">{{ translate('Single_Vendor') }}</label>
                            <p>{{ translate('sell_products_exclusively_from_your_in-house_shops_only') }}<br><a href="{{ route('admin.business-settings.inhouse-shop') }}" target="_blank">{{ translate('In_house_Shop_Settings') }}</a></p>
                        </div>
                        <div class="k-choice k-choice--pictured">
                            <x-k.scene name="rings" :height="76" />
                            <input class="form-check-input" type="radio" value="multi" name="business_mode" id="business-mode-multi-vendor" {{ $businessSetting['business_mode'] == 'multi' ? 'checked' : '' }}>
                            <label for="business-mode-multi-vendor">{{ translate('Multi_Vendor') }}</label>
                            <p>{{ translate('alongside_your_store_multiple_vendor_can_register_and_open_their_store') }}<br><a href="{{ route('admin.business-settings.vendor-settings.index') }}" target="_blank">{{ translate('Vendor_Settings') }}</a></p>
                        </div>
                    </div>
                    <x-k.line :label="translate('default_commission')" for="sales-commission" class="business-mode-multi-vendor-commission {{ $businessSetting['business_mode'] == 'single' ? 'd-none' : '' }}" required>
                        <span class="k-unit k-short">
                            <input type="number" class="form-control" name="sales_commission" id="sales-commission" value="{{ $commission ?? 0 }}" min="0" max="100"
                                   placeholder="{{ translate('ex: 2') }}" required="" step="any" data-required-msg="{{ translate('sales_commission_is_required') }}">
                            <span class="k-unit__of" aria-hidden="true">%</span>
                        </span>
                    </x-k.line>
                </x-k.part>

                <x-k.part :title="translate('Payment_Options')" :lead="translate('enable_preferred_payment_methods_to_make_payments_from_customer_app_and_website')">
                    <div class="k-choices k-choices--many">
                        <div class="k-choice k-choice--pictured">
                            <x-k.scene name="parcel" :height="64" />
                            <input class="form-check-input" type="checkbox" name="cash_on_delivery" id="cash_on_delivery" value="1" {{ ($cashOnDelivery['status'] ?? 0) == 1 ? 'checked' : '' }}>
                            <label for="cash_on_delivery">{{ translate('cash_on_delivery') }}</label>
                            <p>{{ translate('enabling_cash_on_delivery') }} ({{ translate('cod') }}) {{ translate('will_make_it_available_as_a_payment_option_for_customers_during_the_checkout_process') }}</p>
                        </div>
                        <div class="k-choice k-choice--pictured">
                            <x-k.scene name="card" :height="64" />
                            <input class="form-check-input" type="checkbox" name="digital_payment" id="digital_payment" value="1" {{ ($digitalPayment['status'] ?? 0) ? 'checked' : '' }}>
                            <label for="digital_payment">{{ translate('digital_payment') }}</label>
                            <p>{{ translate('enabling_digital_payment_will_make_it_available_as_a_payment_option_for_customers_during_the_checkout_process') }}. <a href="{{ route('admin.third-party.payment-method.index') }}" target="_blank">{{ translate('Digital_payment_methods') }}</a></p>
                        </div>
                        <div class="k-choice k-choice--pictured">
                            <x-k.scene name="receipt" :height="64" />
                            <input class="form-check-input" type="checkbox" name="offline_payment" id="offline_payment" value="1" {{ ($offlinePayment['status'] ?? 0) == 1 ? 'checked' : '' }}>
                            <label for="offline_payment">{{ translate('offline_payment') }}</label>
                            <p>{{ translate('enabling_offline_payment_will_make_it_available_as_a_payment_option_for_customers_during_the_checkout_process') }}. <a href="{{ route('admin.third-party.offline-payment-method.index') }}" target="_blank">{{ translate('Offline_payment_methods') }}</a></p>
                        </div>
                    </div>
                </x-k.part>

                <x-k.part :title="translate('Copyright') . ' & ' . translate('Cookies_Text')" :lead="translate('add_the_necessary_texts_to_display_in_required_sections')">
                    <x-k.line :label="translate('Copyright_Text')" for="company_copyright_text" :hint="translate('Write_the_statement_to_inform_that_this_is_protected_by_copyright_law')" required>
                        <x-slot:ask><x-k.room most="100" /></x-slot:ask>
                        <textarea class="form-control" name="company_copyright_text" id="company_copyright_text" rows="2" placeholder="{{ translate('Type_about_the_description') }}" data-maxlength="100" required data-required-msg="{{ translate('company_copyright_text_is_required') }}">{{ $businessSetting['company_copyright_text'] }}</textarea>
                    </x-k.line>
                    <x-k.line :label="translate('Cookies_Text')" for="cookie-text" :hint="translate('setup_the_content_that_you_want_to_display_to_the_customer_as_cookies_text_in_the_customer_app_and_the_website')" required>
                        <x-slot:ask><x-k.room most="100" /></x-slot:ask>
                        <div class="k-with-switch">
                            <textarea class="form-control" name="cookie_text" id="cookie-text" rows="2" placeholder="{{ translate('type_about_the_description') }}" data-maxlength="100">{{ isset($cookieSetting) ? $cookieSetting['cookie_text'] : ''}}</textarea>
                            <label class="switcher" for="cookie-setting-status">
                                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="cookie_status" id="cookie-setting-status" aria-label="{{ translate('Cookies_Text') }}"
                                       {{ isset($cookieSetting) && $cookieSetting['status'] == 1 ? 'checked':'' }}
                                       data-modal-type="input-change"
                                       data-modal-form="#smtp-mail-config-form"
                                       data-on-title="{{ asked(translate('by_Turning_ON_Cookie_Settings')) }}"
                                       data-off-title="{{ asked(translate('by_Turning_OFF_Cookie_Settings')) }}"
                                       data-on-message="<p>{{ translate('if_you_disable_it_customers_cannot_see_Cookie_Settings_in_frontend')}}</p>"
                                       data-off-message="<p>{{ translate('if_you_enable_it_customers_will_see_Cookie_Settings_in_frontend')}}</p>">
                                <span class="switcher_control"></span>
                            </label>
                        </div>
                    </x-k.line>
                </x-k.part>

                <x-k.save>
                    <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary">{{ translate('save_information') }}</button>
                </x-k.save>
            </form>

            <x-slot:side>
                @include('admin-views.business-settings.partials._shopfront')
                <x-k.contents of="web-config-form" />
            </x-slot:side>
        </x-k.bench>

        @include("admin-views.business-settings.partials._maintenance-mode-modal")

    </div>

    @include("layouts.admin.partials.offcanvas._general-setup")
@endsection

@push('script')
    @if(getWebConfig('map_api_status') == 1)
        <script src="https://maps.googleapis.com/maps/api/js?key={{ getWebConfig('map_api_key') }}&callback=googleMapInitialize&loading=async&libraries=places&v=3.56"
            defer>
        </script>
    @endif
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/maintenance-mode-setting.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/business-general-setting.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/general-page.js') }}"></script>
@endpush
