@php
    use App\Services\Storefront\ProductCountry;
@endphp
{{-- Only the platform-wide account is told whose shop it is for: a country's own account is that country's. --}}
@if (ProductCountry::isTracked() && $config->country === '')
    <x-k.line :label="translate('storefront_country_of_this_connection')" for="provider-storefront-country">
        <select class="form-select" id="provider-storefront-country" name="storefront_country">
            <option value="">{{ translate('the_default_storefronts_country') }}</option>
            @foreach (ProductCountry::options() as $connectionCountry)
                <option value="{{ $connectionCountry }}" @selected($config->string('storefront_country') === $connectionCountry)>{{ ProductCountry::label(country: $connectionCountry) }}</option>
            @endforeach
        </select>
    </x-k.line>
@endif
