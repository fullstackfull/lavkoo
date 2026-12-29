{{--
    How many days a record of each country is kept. Expects `key`, `field` and `current`. A shop of one country is asked for its own number; the countries it could
    sell in later keep theirs, because a record of any of them is thrown away by its number, so they stand folded below.
--}}
@php
    use App\Services\Storefront\StorefrontChoice;
    use App\Services\Storefront\StorefrontCountry;
    use App\Services\Storefront\StorefrontResolver;

    $home = StorefrontResolver::fromConfig()->defaultCountry();
    $asked = StorefrontResolver::fromConfig()->isEnabled()
        ? ['' => StorefrontCountry::served()]
        : array_filter(['number_of_days' => [$home], 'the_other_countries' => array_diff(StorefrontCountry::served(), [$home])]);
@endphp
<div id="{{ $key }}" role="group" aria-labelledby="{{ $key }}_label">
    @foreach ($asked as $said => $countries)
        @if ($said === 'the_other_countries')<details class="k-engines__more"><summary>{{ translate('the_other_countries') }} <x-k.icon name="chevron-down" :size="14" /></summary>@endif
        <div class="k-rule__countries">
            @foreach ($countries as $country)
                <div class="k-rule__country">
                    <label for="{{ $key }}_{{ $country }}">@if ($said === 'number_of_days'){{ translate('number_of_days') }}@else<x-k.flag :market="$country" /> {{ StorefrontChoice::nameOf(country: $country) }}@endif</label>
                    <input type="number" class="form-control" id="{{ $key }}_{{ $country }}" name="{{ $key }}[{{ $country }}]" value="{{ $current[$country] ?? '' }}"
                           placeholder="{{ translate('without_end') }}" step="1" min="{{ $field['min'] }}" max="{{ $field['max'] }}">
                </div>
            @endforeach
        </div>
        @if ($said === 'the_other_countries')</details>@endif
    @endforeach
</div>
