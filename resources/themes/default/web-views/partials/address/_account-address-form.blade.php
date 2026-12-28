{{-- The one form of the address book, for a new address (`$address` null) and for one that is changed. `$phoneId` and `$idPrefix` are what the scripts of the page look for; the buttons stand where the form stands. --}}
@use('App\Services\Address\AddressCountry')
@php
    $zipFieldStatus = getWebConfig(name: 'zip_code_field_status') || $zip_restrict_status;
    // The structured Saudi address replaces the free-text city and the ZIP code for Saudi Arabia only; rows marked data-ua-other are the old ones, shown (and posted) for the other countries.
    $otherRow = $unified_address ? ' data-ua-other' : '';
    // An address saved with another spelling of the country (a code, an Arabic name) is still a Saudi address.
    $savedInSaudiArabia = $address && $unified_address && AddressCountry::isSaudi($address->country);
    $type = Str::lower(old('address_type', $address->address_type ?? 'home'));
    $billing = (int) old('is_billing', $address->is_billing ?? 0);
    $newOnesCountry = AddressCountry::ofANewAddress(isStructured: (bool) $unified_address);
    $isTheCountry = fn (array $country): bool => match (true) {
        old('country') !== null => $country['name'] === old('country'),
        $address !== null => $country['name'] == $address->country || ($savedInSaudiArabia && $country['code'] === 'SA'),
        default => $country['code'] === $newOnesCountry,
    };
@endphp
<fieldset class="lk-kinds">
    <legend>{{ translate('what_place_is_it') }}</legend>
    <div>
        <label><input type="radio" class="address_type" name="address_type" value="home" @checked($type === 'home')><span><x-lk.icon name="home" />{{ addressTypeName(type: 'home') }}</span></label>
        <label><input type="radio" class="address_type" name="address_type" value="office" @checked($type === 'office')><span><x-lk.icon name="building" />{{ addressTypeName(type: 'office') }}</span></label>
        <label><input type="radio" class="address_type" name="address_type" value="permanent" @checked($type === 'permanent')><span><x-lk.icon name="bookmark" />{{ addressTypeName(type: 'permanent') }}</span></label>
        <label><input type="radio" class="address_type" name="address_type" value="others" @checked(!in_array($type, ['home', 'office', 'permanent']))><span><x-lk.icon name="pin" />{{ addressTypeName(type: 'others') }}</span></label>
    </div>
</fieldset>
<div class="lk-address__fields">
    <x-lk.field :label="translate('who_receives_it')" for="address-name" needed><input class="form-control" type="text" id="address-name" name="name" value="{{ old('name', $address->contact_person_name ?? '') }}" autocomplete="name" required></x-lk.field>
    <x-lk.field :label="translate('phone')" :for="$phoneId" needed><input class="form-control" id="{{ $phoneId }}" type="tel" name="phone" value="{{ old('phone', $address->phone ?? '') }}" placeholder="{{ translate('enter_phone_number') }}" autocomplete="tel" required></x-lk.field>
    <x-lk.field :label="translate('country')" for="address-country" needed>
        <x-lk.select><select name="country" class="form-control" id="address-country" required>
            @foreach (AddressCountry::inTheLanguageOfThePage(countries: $offeredCountries) as $country)
                <option value="{{ $country['name'] }}"{{ $isTheCountry($country) ? ' selected' : '' }}>{{ $country['label'] }}</option>
            @endforeach
        </select></x-lk.select>
    </x-lk.field>
    <div class="lk-field"{{ $otherRow }}>
        <label class="lk-field__label" for="address-city">{{ translate('city') }}<span class="lk-field__need" aria-hidden="true">*</span></label>
        <div class="lk-field__box"><input class="form-control" type="text" id="address-city" name="city" value="{{ old('city', $address->city ?? '') }}" required></div>
    </div>
    <div class="lk-field lk-address__zip {{ $zipFieldStatus ? '' : 'd-none' }}"{{ $otherRow }}>
        <label class="lk-field__label" for="zip">{{ translate('zip_code') }}@if ($zip_restrict_status)<span class="lk-field__need" aria-hidden="true">*</span>@endif</label>
        <div class="lk-field__box">
            @if ($zip_restrict_status)
                <x-lk.select><select name="zip" id="zip" class="form-control" @required($address)>
                    @foreach ($offeredZipCodes as $code)
                        <option value="{{ $code->zipcode }}" @selected($code->zipcode == old('zip', $address->zip ?? null))>{{ $code->zipcode }}</option>
                    @endforeach
                </select></x-lk.select>
            @else
                <input class="form-control" type="text" id="zip" name="zip" value="{{ old('zip', $address->zip ?? '') }}" dir="ltr">
            @endif
        </div>
    </div>
    @if ($unified_address)
        <div class="lk-address__places">
            @if ($address && $needs_completion)
                <div data-ua-saudi hidden>
                    <x-lk.notice kind="warning">{{ translate('address_complete_required') }}@if (filled($address->city)) <br>{{ translate('address_previous_city') }}: {{ $address->city }}@endif</x-lk.notice>
                </div>
            @endif
            @include('partials.address._unified-address-fields', ['address' => $address, 'ui' => 'bs4', 'idPrefix' => $idPrefix, 'namePrefix' => '', 'countrySelector' => 'select[name=country]'])
        </div>
    @endif
    <div class="lk-field lk-address__street">
        <label class="lk-field__label" for="address">{{ $unified_address ? translate('address_street_details') : translate('address') }}<span class="lk-field__need" aria-hidden="true">*</span></label>
        <textarea class="form-control" id="address" name="address" rows="2" required>{{ old('address', $address->address ?? '') }}</textarea>
        <span class="lk-address__elsewhere opacity-0 map-address-alert">{{ translate('note') }}: {{ translate('you_need_to_select_address_from_your_selected_country') }}</span>
    </div>
    @if (getWebConfig('map_api_status') == 1)
        <div class="lk-address__map map-area-alert-border location-map-address-canvas-area">
            <input id="pac-input" class="controls rounded __inline-46 location-search-input-field" title="{{ translate('search_your_location_here') }}" type="text" placeholder="{{ translate('search_here') }}">
            <div id="location_map_canvas"></div>
        </div>
    @endif
</div>
<input type="hidden" id="latitude" name="latitude" value="{{ old('latitude', $latitude ?? 0) }}">
<input type="hidden" id="longitude" name="longitude" value="{{ old('longitude', $longitude ?? 0) }}">
<fieldset class="lk-address__for">
    <legend>{{ translate('what_is_it_for') }}</legend>
    <div class="lk-chips">
        <x-lk.chip><x-slot:input><input type="radio" class="bill_type" name="is_billing" value="0" @checked($billing !== 1)></x-slot:input>{{ translate('shipping_address') }}</x-lk.chip>
        <x-lk.chip><x-slot:input><input type="radio" class="bill_type" name="is_billing" value="1" @checked($billing === 1)></x-slot:input>{{ translate('Billing_address') }}</x-lk.chip>
    </div>
</fieldset>
