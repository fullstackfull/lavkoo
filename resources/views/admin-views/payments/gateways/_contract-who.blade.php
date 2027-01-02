{{-- Where the contract was signed, where the merchant works at the provider, and for how long. The suggestions are the country of the shop; a person confirms them by saving. --}}
@foreach (['contract_country' => ['country_of_the_contract', $contract->contractCountry], 'merchant_country' => ['country_the_merchant_works_in_at_the_provider', $contract->merchantCountry]] as $field => [$words, $said])
    <x-k.field :label="\App\Services\Payments\Panel\WordsOfPaying::named($words)" :for="'contract-' . $field">
        <select class="form-select" id="contract-{{ $field }}" name="contract[{{ $field }}]">
            <option value="">{{ translate('not_said') }}</option>
            @foreach (\App\Services\Address\AddressCountry::inTheLanguageOfThePage(countries: \App\Enums\GlobalConstant::COUNTRIES) as $country)<option value="{{ $country['code'] }}" @selected(old("contract.$field", $said) === $country['code'])>{{ $country['label'] }}</option>@endforeach
        </select>
    </x-k.field>
@endforeach
<x-k.field :label="translate('contract_begins_on')" for="contract-from"><input class="form-control" type="date" id="contract-from" name="contract[starts_on]" value="{{ old('contract.starts_on', $contract->startsOn) }}"></x-k.field>
<x-k.field :label="translate('contract_ends_on')" for="contract-until" :hint="translate('leave_it_empty_where_it_has_no_end')"><input class="form-control" type="date" id="contract-until" name="contract[ends_on]" value="{{ old('contract.ends_on', $contract->endsOn) }}"></x-k.field>
