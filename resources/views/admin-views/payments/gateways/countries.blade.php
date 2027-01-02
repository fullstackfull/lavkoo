{{-- The countries a provider is proved to serve: who says so, since which day, and what waits for a second person. --}}
@extends('layouts.admin.app')

@section('title', translate('countries_of_the_provider'))

@php
    use App\Enums\GlobalConstant;
    use App\Enums\Payments\PaymentChannel;
    use App\Services\Address\AddressCountry;
    use App\Services\Payments\NameOfAGateway;
    use App\Services\Payments\Panel\WordsOfPaying;

    $named = array_column(AddressCountry::inTheLanguageOfThePage(countries: GlobalConstant::COUNTRIES), 'label', 'code');
    $state = static fn ($one): array => match (true) {
        $one->isWithdrawn => ['neutral', 'this_country_is_closed'],
        !$one->isProved() => ['warning', 'announced_and_not_proved'],
        !$countries->isSpoken(ability: $one) => ['warning', 'the_connector_needs_an_update'],
        default => ['success', 'proved'],
    };
@endphp

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <header class="k-pay-head">
            <a class="k-round" href="{{ route('admin.payments.gateways.show', ['gateway' => $gateway->key]) }}" aria-label="{{ NameOfAGateway::shown(key: $gateway->key) }}"><x-k.icon name="chevron-start" :directional="true" /></a>
            @include('admin-views.payments.gateways._logo', ['gateway' => $gateway, 'name' => $gateway->key])
            <div><h1 class="k-page-head__title">{{ translate('countries_of_the_provider') }}</h1><p class="k-pay-quiet"><bdi>{{ NameOfAGateway::shown(key: $gateway->key) }}</bdi></p></div>
        </header>
        @include('admin-views.payments.gateways._head')
        <p class="k-pay-note"><x-k.icon name="info" :size="17" /><span>{{ translate('a_proved_country_opens_nothing_by_itself_a_contract_a_market_and_the_switches_still_have_to') }}</span></p>

        @foreach ($waiting as $proposal)
            @php($one = $proposal->toAbility())
            <article class="k-pane k-account k-proved">
                <header class="k-account__head">
                    <div><h2>{{ $named[$one->country] ?? $one->country }}</h2><p>{{ WordsOfPaying::region($one->region) }}</p></div>
                    <x-k.badge tone="warning">{{ translate('waits_for_another_person') }}</x-k.badge>
                </header>
                @include('admin-views.payments.gateways._country', ['ability' => $one])
                @if ($mayWrite)
                    <div class="k-account__do">
                        @if ($proposal->written_by === auth('admin')->id())<p class="k-pay-quiet">{{ translate('another_person_approves_what_you_wrote') }}</p>
                        @else
                            <form action="{{ route('admin.payments.gateways.countries.approve', ['proposal' => $proposal->id]) }}" method="post" autocomplete="off">@csrf<x-k.step-up :id="'country-' . $proposal->id" class="k-pay-sure" /><x-k.button type="submit" size="sm" variant="primary">{{ translate('i_read_the_source_and_agree') }}</x-k.button></form>
                        @endif
                        <form action="{{ route('admin.payments.gateways.countries.drop', ['proposal' => $proposal->id]) }}" method="post">@csrf<x-k.button type="submit" size="sm" variant="ghost">{{ translate('drop_it') }}</x-k.button></form>
                    </div>
                @endif
            </article>
        @endforeach

        @forelse ($known as $one)
            @php([$tone, $words] = $state($one))
            <article @class(['k-pane', 'k-account', 'k-proved', 'is-off' => $one->isWithdrawn])>
                <header class="k-account__head">
                    <div><h2>{{ $named[$one->country] ?? $one->country }}</h2><p>{{ WordsOfPaying::region($one->region) }}</p></div>
                    <x-k.badge :tone="$tone">{{ WordsOfPaying::named($words) }}</x-k.badge>
                </header>
                @include('admin-views.payments.gateways._country', ['ability' => $one])
                @if ($mayWrite && !$one->isWithdrawn)
                    <div class="k-account__do">
                        <form action="{{ route('admin.payments.gateways.countries.close', ['gateway' => $gateway->key]) }}" method="post">
                            @csrf<input type="hidden" name="country" value="{{ $one->country }}"><input type="hidden" name="region" value="{{ $one->region }}">
                            <x-k.button type="submit" size="sm" variant="danger">{{ translate('close_this_country_now') }}</x-k.button>
                        </form>
                    </div>
                @endif
            </article>
        @empty
            @if ($waiting === [])<x-k.empty scene="rings_apart" :title="translate('no_country_is_written_for_this_provider')" :text="translate('its_contracts_then_serve_the_country_they_were_signed_in')" />@endif
        @endforelse

        @if ($mayWrite)
            <details class="k-pane k-sheet k-account-new" @if ($errors->any() || old('source')) open @endif>
                <summary><x-k.icon name="plus" :size="17" />{{ translate('add_a_country_of_the_provider') }}</summary>
                <form action="{{ route('admin.payments.gateways.countries.propose', ['gateway' => $gateway->key]) }}" method="post">
                    @csrf
                    <div class="k-pay-fields">
                        <x-k.field :label="translate('country_the_merchant_works_in_at_the_provider')" for="country-code" required><select class="form-select" id="country-code" name="country" required><option value="">{{ translate('choose') }}</option>@foreach ($named as $code => $name)<option value="{{ $code }}" @selected(old('country') === $code)>{{ $name }}</option>@endforeach</select></x-k.field>
                        @if ($gateway->regions !== [])
                            <x-k.field :label="translate('region_at_the_provider')" for="country-region" required :hint="translate('the_address_behind_a_region_is_known_to_the_connector_and_is_never_typed')"><select class="form-select" id="country-region" name="region" required><option value="">{{ translate('choose') }}</option>@foreach (array_keys($gateway->regions) as $region)<option value="{{ $region }}" @selected(old('region') === $region)>{{ WordsOfPaying::region($region) }}</option>@endforeach</select></x-k.field>
                        @endif
                        <x-k.field :label="translate('countries_an_order_may_go_to')" for="country-to" required :hint="translate('two_letters_each_such_as_AE_SA')"><input class="form-control" id="country-to" name="order_countries" maxlength="1000" dir="ltr" required value="{{ old('order_countries') }}"></x-k.field>
                        <x-k.field :label="translate('currencies')" for="country-money" required :hint="translate('three_letters_each_such_as_AED_SAR')"><input class="form-control" id="country-money" name="currencies" maxlength="400" dir="ltr" required value="{{ old('currencies') }}"></x-k.field>
                        <x-k.field :label="translate('financing_products_in_the_contract')" for="country-products" :hint="translate('by_the_names_the_provider_gives_them')"><input class="form-control" id="country-products" name="products" maxlength="1000" dir="ltr" value="{{ old('products') }}"></x-k.field>
                        <x-k.field :label="translate('version_of_its_interface')" for="country-protocol" required>
                            @if ($gateway->protocols === [])<input class="form-control" id="country-protocol" name="protocol" maxlength="32" dir="ltr" required value="{{ old('protocol', $known[0]->protocol ?? '1') }}">
                            @else<select class="form-select" id="country-protocol" name="protocol" required>@foreach ($gateway->protocols as $protocol)<option @selected(old('protocol') === $protocol)>{{ $protocol }}</option>@endforeach</select>@endif
                        </x-k.field>
                        <x-k.field :label="translate('where_the_provider_says_so')" for="country-source" required :hint="translate('its_page_or_the_number_of_its_letter')"><input class="form-control" id="country-source" name="source" maxlength="500" required value="{{ old('source') }}"></x-k.field>
                        <x-k.field :label="translate('on_which_day_you_read_it')" for="country-day" required><input class="form-control" type="date" id="country-day" name="proved_on" required max="{{ now()->toDateString() }}" value="{{ old('proved_on', now()->toDateString()) }}"></x-k.field>
                    </div>
                    <div class="k-pay-chips" role="group" aria-label="{{ translate('channel') }}">
                        <span>{{ translate('channel') }}</span>
                        @foreach (PaymentChannel::cases() as $channel)<label class="k-chipchoice"><input class="visually-hidden" type="checkbox" name="channels[]" value="{{ $channel->value }}" @checked(in_array($channel->value, (array) old('channels', []), true))><span>{{ WordsOfPaying::channel($channel->value) }}</span></label>@endforeach
                    </div>
                    <div class="k-pay-keep"><p>{{ translate('it_counts_only_after_another_person_agreed') }}</p><x-k.button type="submit" variant="primary">{{ translate('write_it_down') }}</x-k.button></div>
                </form>
            </details>
        @endif
    </div>
@endsection
