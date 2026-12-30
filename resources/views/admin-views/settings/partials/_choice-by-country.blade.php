{{-- One answer for each country the shop sells in. Expects `key`, `field` and `current`. A country whose answer is fixed shows it and says why it cannot be changed here. --}}
@php
    use App\Services\Privacy\ConsentRules;
    use App\Services\Storefront\StorefrontChoice;

    $countries = ConsentRules::countries();
    $fixed = array_values(array_intersect($countries, $field['fixed_in'] ?? []));
@endphp
<div id="{{ $key }}" role="group" @if (count($countries) > 1) aria-labelledby="{{ $key }}_label" @else aria-label="{{ translate('before_measuring_advertising_and_marketing_messages') }}" @endif>
    <div class="k-rule__countries">
        @foreach ($countries as $country)
            @php($answer = $current[$country] ?? $field['options'][0])
            <div class="k-rule__country k-rule__country--choice">
                <label class="d-flex align-items-center gap-2" for="{{ $key }}_{{ $country }}"><x-k.flag :market="$country" /> {{ StorefrontChoice::nameOf(country: $country) }}</label>
                @if (in_array($country, $fixed, true))
                    <input type="hidden" name="{{ $key }}[{{ $country }}]" value="{{ $field['options'][0] }}">
                    <select class="form-control" id="{{ $key }}_{{ $country }}" disabled><option>{{ ConsentRules::inWords($field['options'][0]) }}</option></select>
                @else
                    <select class="form-control" id="{{ $key }}_{{ $country }}" name="{{ $key }}[{{ $country }}]">
                        @foreach ($field['options'] as $option)
                            <option value="{{ $option }}" @selected($answer === $option)>{{ ConsentRules::inWords($option) }}</option>
                        @endforeach
                    </select>
                @endif
            </div>
        @endforeach
    </div>
    @if ($fixed !== [])<p class="k-note">{{ translate('in_the_countries_of_the_european_union_the_european_economic_area_and_the_united_kingdom_a_visitor_is_always_asked_first_so_it_is_not_changed_here') }}</p>@endif
</div>
