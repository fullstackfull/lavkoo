{{--
    The place of an address, asked for as its country has it: a quick search, one box for each level of the country, what is written where no list is held, and the
    short national address where the country has one. It takes the parameters of _unified-address-fields, which includes it, and posts the same names.

    The country stands above it in the form. Nothing is loaded before a box is opened, and then a page at a time. The rows marked data-ua-other are the city and the
    postcode as they are written by hand: they show where the country needs them.
--}}
@use('App\Services\Address\AddressCatalog')
@use('App\Services\Address\AddressSnapshot')
@use('App\Services\Address\NationalAddress')
@use('App\Services\Geography\Address\PlaceOfAnAddress')
@use('App\Services\Localization\LanguageOfAFolder')
@php
    $address = $address ?? null;
    $idPrefix = $idPrefix ?? 'ua';
    $namePrefix = $namePrefix ?? '';
    $groupClass = ($ui ?? 'bs4') === 'bs5' ? 'mb-3' : 'form-group';
    $labelClass = ($ui ?? 'bs4') === 'bs5' ? 'form-label' : '';
    $saved = $address === null ? [] : [...AddressSnapshot::build($address), ...app(PlaceOfAnAddress::class)->ofASavedAddress($address)];
    if (($saved['region_id'] ?? null) === null && ($region = (int) data_get($address, 'region_id')) > 0) {
        $onlyItsRegion = app(AddressCatalog::class)->region($region, onlyActive: false);
        $saved = [...$saved, 'region_id' => $onlyItsRegion?->id, 'region_name_ar' => $onlyItsRegion?->name_ar, 'region_name_en' => $onlyItsRegion?->name_en];
    }
    $words = [
        'loading' => translate('address_loading'),
        'failed' => translate('address_places_could_not_be_asked_for'),
        'again' => translate('try_again'),
        'not_found' => translate('address_no_place_of_that_name'),
        'not_loaded' => translate('address_places_here_are_not_loaded'),
        'no_such_level' => translate('address_country_has_no_such_level'),
        'more' => translate('address_show_more_places'),
        'results' => translate('address_results_available'),
        'choose' => translate('address_choose_from_the_list'),
        'above_first' => translate('address_choose_the_level_above_first'),
        'put_away' => translate('address_place_is_not_offered_any_more'),
        'missing_choose' => translate('address_missing_place_choose_what_it_lies_in'),
        'missing_write' => translate('address_missing_place_write_its_name'),
        'national' => translate('address_national_address_format_hint'),
        'postal' => translate('address_postal_code_looks_different'),
    ];
@endphp
<div class="unified-address ua-levels" data-unified-address data-ua-levels
     data-locale="{{ LanguageOfAFolder::isArabic(app()->getLocale()) ? 'ar' : 'en' }}"
     @if ($placeOnly ?? false) data-ua-place-only @endif

     data-ua-country-selector="{{ $countrySelector ?? '' }}"
     data-form-url="{{ route('address.form') }}" data-places-url="{{ route('address.places') }}" data-missing-url="{{ route('address.missing-places') }}"
     data-token="{{ csrf_token() }}" data-draft="{{ $address === null ? 'address-draft:' . $idPrefix : '' }}"
     data-words="{{ json_encode($words, JSON_UNESCAPED_UNICODE) }}"
     data-place="{{ $saved['place_id'] ?? '' }}" data-region-ar="{{ $saved['region_name_ar'] ?? '' }}" data-region-en="{{ $saved['region_name_en'] ?? '' }}" data-city-ar="{{ $saved['city_name_ar'] ?? '' }}" data-city-en="{{ $saved['city_name_en'] ?? '' }}">
    @if (!empty($notice))
        <div class="alert alert-warning ua-notice py-2 px-3 fs-12" role="alert">{{ $notice }}</div>
    @endif
    <input type="hidden" name="{{ $namePrefix }}region_id" value="{{ $saved['region_id'] ?? '' }}" data-ua-region>
    <input type="hidden" name="{{ $namePrefix }}city_id" value="{{ $saved['city_id'] ?? '' }}" data-ua-city-id>
    <input type="hidden" name="{{ $namePrefix }}place_id" value="{{ $saved['place_id'] ?? '' }}" data-ua-place>
    <div class="ua-state" data-ua-state role="status" hidden></div>

    <div class="{{ $groupClass }} ua-wide" data-ua-quick-row hidden>
        <label class="{{ $labelClass }}" for="{{ $idPrefix }}-quick">{{ translate('address_quick_search') }}</label>
        <div data-ua-combobox><input type="text" class="form-control" id="{{ $idPrefix }}-quick" data-ua-quick placeholder="{{ translate('address_quick_search_example') }}" autocomplete="off"></div>
    </div>
    <template data-ua-level-row>
        <div class="{{ $groupClass }}" data-ua-level>
            <label class="{{ $labelClass }}"><span data-ua-level-name></span> <span class="text-danger" aria-hidden="true">*</span></label>
            <div data-ua-combobox><input type="text" class="form-control" autocomplete="off"></div>
        </div>
    </template>
    <div class="ua-wide ua-missing" data-ua-missing hidden>
        <button type="button" class="ua-link" data-ua-missing-open aria-expanded="false">{{ translate('address_my_area_is_not_in_the_list') }}</button>
        <div data-ua-missing-box hidden>
            <p data-ua-missing-words></p>
            <div class="ua-tell" data-ua-tell hidden>
                <input type="text" class="form-control" maxlength="60" data-ua-missing-name aria-label="{{ translate('address_name_of_the_missing_area') }}" placeholder="{{ translate('address_name_of_the_missing_area') }}">
                <button type="button" class="ua-link" data-ua-missing-send>{{ translate('address_tell_the_shop_it_is_missing') }}</button>
            </div>
            <p role="status" data-ua-missing-answer></p>
        </div>
    </div>
    <div class="{{ $groupClass }}" data-ua-district-row>
        <label class="{{ $labelClass }}" for="{{ $idPrefix }}-district"><span data-ua-district-name>{{ translate('address_district') }}</span></label>
        <input type="text" class="form-control" id="{{ $idPrefix }}-district" name="{{ $namePrefix }}district" data-ua-district maxlength="191" value="{{ data_get($address, 'district') }}">
    </div>
    <div class="{{ $groupClass }}" data-ua-national-row hidden>
        <label class="{{ $labelClass }}" for="{{ $idPrefix }}-national-address">{{ translate('address_national_address') }} <span class="text-danger" aria-hidden="true">*</span></label>
        <input type="text" class="form-control" id="{{ $idPrefix }}-national-address" name="{{ $namePrefix }}national_address" data-ua-national
               maxlength="14" dir="ltr" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="RAGI2929"
               pattern="{{ NationalAddress::inputPattern() }}" aria-describedby="{{ $idPrefix }}-national-address-help" value="{{ data_get($address, 'national_address') }}" disabled>
        <small class="form-text" id="{{ $idPrefix }}-national-address-help">{{ translate('address_national_address_help') }}</small>
    </div>
</div>
