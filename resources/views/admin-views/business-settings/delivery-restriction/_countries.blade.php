{{-- The countries the shop delivers to, as stamps on a sheet. While the switch is off every country is served and the stamps wait. --}}
@php
    $isOnlyTo = isset($countryRestrictionStatus?->value) && $countryRestrictionStatus?->value == 1;
    $nameOfTheCountry = array_column($countries, 'label', 'code');
@endphp
<section @class(['k-where', 'is-open' => !$isOnlyTo]) aria-labelledby="where-to-countries">
    <header class="k-where__head">
        <h2 id="where-to-countries">{{ $isOnlyTo ? translate('we_deliver_only_to_these_countries') : translate('we_deliver_to_every_country') }}</h2>
        <form action="{{ route('admin.business-settings.delivery-zone.country-restriction-status-change') }}" method="post" id="delivery-available-country-status-form">
            @csrf
            <label class="k-where__switch" for="delivery-available-country-status">
                <span>{{ translate('only_to_chosen_countries') }}</span>
                <span class="switcher">
                    <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="delivery-available-country-status" {{ isset($countryRestrictionStatus?->value) && $countryRestrictionStatus?->value == 1 ? 'checked' : '' }}
                           data-modal-type="input-change-form"
                           data-modal-form="#delivery-available-country-status-form"
                           data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/delivery-available-country-on.png') }}"
                           data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/delivery-available-country-off.png') }}"
                           data-on-title="{{ translate('want_to_Turn_ON_Delivery_Available_Country') . '?' }}"
                           data-off-title="{{ translate('want_to_Turn_OFF_Delivery_Available_Country') . '?' }}"
                           data-on-message="<p>{{ translate('if_enabled_the_admin_or_vendor_can_deliver_orders_to_the_selected_countries') }}</p>"
                           data-off-message="<p>{{ translate('if_disabled_there_will_be_no_delivery_restrictions_for_admin_or_vendors') }}</p>"
                           data-on-button-text="{{ translate('turn_on') }}"
                           data-off-button-text="{{ translate('turn_off') }}">
                    <span class="switcher_control"></span>
                </span>
            </label>
        </form>
        <p>{{ $isOnlyTo ? translate('if_a_country_name_is_not_entered,_it_will_not_appear_as_an_option_for_shipping_in_that_country.') : translate('the_countries_below_wait_until_you_switch_this_on') }}</p>
    </header>

    <div class="k-where__sheet">
        <div class="k-where__bar">
            <h3>{{ translate('Country_List') }}: <span class="k-num">{{ $storedCountries->total() }}</span></h3>
            <form action="{{ route('admin.business-settings.delivery-zone.index') }}" method="get" class="k-where__seek" role="search">
                <input type="search" class="form-control" placeholder="{{ translate('Search_Country') }}" aria-label="{{ translate('Search_Country') }}" name="search_country" value="{{ requestString('search_country') }}">
                <button type="submit" class="k-round k-round--small" aria-label="{{ translate('search') }}"><x-k.icon name="search" :size="17" /></button>
            </form>
        </div>
        @if (count($storedCountries) == 0)
            <x-k.empty scene="pin" :title="translate('no_country_found')" />
        @else
            <ul class="k-stamps">
                @foreach ($storedCountries as $storedCountry)
                    <li class="k-stamp">
                        <span class="k-stamp__paper">
                            <x-k.flag :market="$storedCountry->country_code" :size="52" />
                            <b>{{ $nameOfTheCountry[$storedCountry->country_code] ?? $storedCountry->country_code }}</b>
                            @include('admin-views.partials._market-mark-of-a-settings-row', ['row' => $storedCountry])
                        </span>
                        <button type="button" class="k-round k-round--small delete-data" data-id="country-{{ $storedCountry->id }}" aria-label="{{ translate('delete') }}: {{ $nameOfTheCountry[$storedCountry->country_code] ?? $storedCountry->country_code }}"><x-k.icon name="trash" :size="16" /></button>
                        <form action="{{ route('admin.business-settings.delivery-zone.delivery-country-delete', ['id' => $storedCountry->id]) }}" method="post" id="country-{{ $storedCountry->id }}">
                            @csrf @method('delete')
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        {{ $storedCountries->links() }}
        <form class="k-where__add" action="{{ route('admin.business-settings.delivery-zone.add-delivery-country') }}" method="post">
            @csrf
            @include('admin-views.partials._market-of-a-settings-row', ['table' => 'delivery_country_codes'])
            <div class="form-group">
                <label class="form-label" for="choice_attributes">{{ translate('Country') }}</label>
                <select {{ isset($countryRestrictionStatus?->value) && $countryRestrictionStatus?->value != 1 ? 'disabled' : '' }} class="custom-select multiple-select2" name="country_code[]" id="choice_attributes" multiple="multiple" data-placeholder="{{ translate('Select_Country') }}">
                    <option></option>
                    @foreach ($countries as $country)
                        @if (!in_array($country['code'], $storedCountryCode))
                            <option value="{{ $country['code'] }}">{{ $country['label'] }}</option>
                        @endif
                    @endforeach
                </select>
            </div>
            <button type="submit" class="k-btn k-btn--primary" {{ isset($countryRestrictionStatus?->value) && $countryRestrictionStatus?->value != 1 ? 'disabled' : '' }}>{{ translate('add') }}</button>
        </form>
    </div>
</section>
