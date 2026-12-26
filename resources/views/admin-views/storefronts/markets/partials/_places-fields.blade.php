{{--
    The language, the clock, the telephone and the addresses of a market. The telephone and the addresses are the country's: a second shop reads the ones of the
    country it stands in, and a market of the configuration keeps its dialling code.
--}}
@use('App\Services\Markets\MarketRules')
@use('App\Services\Markets\NumberRules')
@php
    $isOfTheCountry ??= true;
    $isShipped ??= false;
    $phone = $market['phone'] ?? null;
    $beginnings = NumberRules::beginningsIn($phone['pattern'] ?? null);
    $hasAPhonePatternOfItsOwn = ($phone['pattern'] ?? null) !== null && $beginnings === null;
    $postalDigits = NumberRules::digitsIn($market['postal_code_pattern'] ?? null);
    $hasAPostalPatternOfItsOwn = ($market['postal_code_pattern'] ?? null) !== null && $postalDigits === null;
    $chosenLanguages = (array) old('languages', $market['languages'] ?? []);
    $beginningsAsTyped = old('mobile_beginnings', $beginnings ?? []);
    $zones = collect($timezones)->groupBy(static fn (string $zone): string => strstr($zone, '/', true));
@endphp
<div class="row g-3">
    <div class="col-md-6">
        <x-k.field :label="translate('time_zone')" name="timezone" required :hint="translate('summer_time_follows_the_zone_by_itself')">
            <select class="form-select" id="timezone" name="timezone" required dir="ltr">
                <option value=""></option>
                @foreach ($zones as $region => $places)
                    <optgroup label="{{ $region }}">
                        @foreach ($places as $zone)
                            <option value="{{ $zone }}" @selected(old('timezone', $market['timezone'] ?? '') === $zone)>{{ $zone }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </x-k.field>
    </div>
    <div class="col-md-6">
        <x-k.field :label="translate('language_it_writes_in_first')" name="default_language">
            <select class="form-select" id="default_language" name="default_language">
                <option value="">{{ translate('the_language_of_the_platform') }}</option>
                @foreach ($languages as $locale => $language)
                    <option value="{{ $locale }}" @selected(old('default_language', $market['default_language'] ?? '') === $locale)>{{ $language }}</option>
                @endforeach
            </select>
        </x-k.field>
    </div>
    <div class="col-12">
        <x-k.field :label="translate('languages_it_presents')" :hint="translate('none_chosen_means_every_language_of_the_platform')">
            <div class="d-flex flex-wrap gap-3">
                @foreach ($languages as $locale => $language)
                    <label class="d-inline-flex align-items-center gap-2" for="languages-{{ $locale }}">
                        <input class="form-check-input m-0" type="checkbox" id="languages-{{ $locale }}" name="languages[]" value="{{ $locale }}" @checked(in_array($locale, $chosenLanguages, true))>
                        {{ $language }}
                    </label>
                @endforeach
            </div>
        </x-k.field>
    </div>
    @if ($isOfTheCountry)
        <div class="col-md-4">
            <x-k.field :label="translate('dialling_code')" name="dialling_code" :hint="translate('without_the_plus')">
                <input class="form-control" id="dialling_code" name="dialling_code" maxlength="4" inputmode="numeric" dir="ltr" placeholder="20" @readonly($isShipped) value="{{ old('dialling_code', $phone['country_code'] ?? '') }}">
            </x-k.field>
        </div>
        <div class="col-md-4">
            <x-k.field :label="translate('digits_of_a_mobile_number')" name="national_length" :hint="translate('counted_without_the_first_zero')">
                <input class="form-control" id="national_length" name="national_length" type="number" min="5" max="12" dir="ltr" @readonly($isShipped) value="{{ old('national_length', $phone['national_length'] ?? '') }}">
            </x-k.field>
        </div>
        <div class="col-md-4">
            <x-k.field :label="translate('a_mobile_number_begins_with')" name="mobile_beginnings"
                       :hint="$hasAPhonePatternOfItsOwn ? translate('this_market_has_a_rule_written_by_hand_which_stays_while_this_is_empty') : translate('several_with_a_space_between_them_or_empty_to_take_any')">
                <input class="form-control" id="mobile_beginnings" name="mobile_beginnings" maxlength="80" dir="ltr" placeholder="10 11 12 15" value="{{ is_array($beginningsAsTyped) ? implode(' ', $beginningsAsTyped) : $beginningsAsTyped }}">
            </x-k.field>
        </div>
        <div class="col-12">
            @if ($isShipped)
                <input type="hidden" name="trunk_zero" value="{{ ($phone['trunk_zero'] ?? false) ? 1 : 0 }}">
            @else
                <input type="hidden" name="trunk_zero" value="0">
                <label class="d-inline-flex align-items-center gap-2" for="trunk_zero">
                    <input class="form-check-input m-0" type="checkbox" id="trunk_zero" name="trunk_zero" value="1" @checked((bool) old('trunk_zero', $phone['trunk_zero'] ?? false))>
                    {{ translate('people_write_a_zero_before_the_number_inside_the_country') }}
                </label>
            @endif
        </div>
        <div class="col-md-6">
            <x-k.field :label="translate('digits_of_a_postal_code')" name="postal_digits"
                       :hint="$hasAPostalPatternOfItsOwn ? translate('this_market_has_a_rule_written_by_hand_which_stays_while_this_is_empty') : translate('empty_where_the_country_has_no_postal_code')">
                <input class="form-control" id="postal_digits" name="postal_digits" type="number" min="3" max="10" dir="ltr" value="{{ old('postal_digits', $postalDigits) }}">
            </x-k.field>
        </div>
        <div class="col-md-6">
            <x-k.field :label="translate('regions_and_cities_of_an_address')" name="address_places">
                <select class="form-select" id="address_places" name="address_places">
                    <option value="">{{ $isShipped ? translate('as_the_configuration_says') : translate('as_the_platform_decides') }}</option>
                    @foreach ([MarketRules::PLACES_AS_FREE_TEXT => translate('the_customer_writes_them'), MarketRules::PLACES_FROM_THE_LIST => translate('the_customer_picks_them_from_the_list')] as $places => $label)
                        <option value="{{ $places }}" @selected(old('address_places', $market['address_places'] ?? '') === $places)>{{ $label }}</option>
                    @endforeach
                </select>
            </x-k.field>
        </div>
    @endif
</div>
