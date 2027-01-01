{{-- A new contract with a gateway: whose it is, its keys and what it allows. It opens switched off and serves no market. --}}
@extends('layouts.admin.app')

@section('title', translate('add_a_contract'))

@section('content')
    <x-k.area name="payments" script />
    <div class="content container-fluid">
        <header class="k-pay-head">
            <a class="k-round" href="{{ route('admin.payments.gateways.show', ['gateway' => $gateway->key, 'section' => 'accounts']) }}" aria-label="{{ translate('gateway_section_accounts') }}"><x-k.icon name="chevron-start" :directional="true" /></a>
            @include('admin-views.payments.gateways._logo', ['gateway' => $gateway, 'name' => $gateway->key])
            <div><h1 class="k-page-head__title">{{ translate('add_a_contract') }}</h1><p class="k-pay-quiet"><bdi>{{ \App\Services\Payments\NameOfAGateway::shown(key: $gateway->key) }}</bdi></p></div>
        </header>
        @include('admin-views.payments.gateways._head')
        @include('admin-views.payments.gateways._contract-steps', ['at' => 0])

        @if (!$isOneMarket)
            <nav class="k-contract__shops" aria-label="{{ translate('market') }}">
                @foreach ($markets as $one)
                    <a href="{{ route('admin.payments.gateways.contract.new', ['gateway' => $gateway->key, 'market' => $one->key]) }}" @if ($one->key === $market->key) aria-current="true" @endif><x-k.flag :market="$one->key" :size="24" /><span>{{ $one->name }}</span><small>{{ $one->companyName ?? translate('no_company') }}</small></a>
                @endforeach
            </nav>
        @endif
        @if ($market->companyId === null)
            <x-k.empty scene="rings_apart" :title="translate('no_company_sells_in_this_market_yet')" :text="translate('register_the_company_first_and_come_back')" />
        @else
            @if ($standingAlready !== [])
                <div class="k-pay-note"><x-k.icon name="info" :size="17" /><div>
                    <b>{{ translate('contracts_of_this_gateway_that_stand_already') }}</b>
                    <ul class="k-contract__already">
                        @foreach ($standingAlready as $card)
                            <li><a href="{{ route('admin.payments.gateways.accounts.contract', ['account' => $card->id]) }}"><bdi>{{ $card->label }}</bdi></a> <small>{{ sideBySide([$card->companyName, translate($card->isTest() ? 'test' : 'live'), $card->externalMerchant]) }}</small></li>
                        @endforeach
                    </ul>
                    <span>{{ translate('one_contract_that_covers_several_shops_is_tied_to_them_and_its_keys_are_not_written_twice') }}</span>
                </div></div>
            @endif
            <form action="{{ route('admin.payments.gateways.accounts.store') }}" method="post" autocomplete="off" class="k-pane k-sheet k-contract">
                @csrf
                <input type="hidden" name="gateway" value="{{ $gateway->key }}">
                <input type="hidden" name="market" value="{{ $market->key }}">
                <x-k.part :title="'1. ' . translate('who_and_where')" :lead="translate('these_are_suggested_by_the_shop_look_at_them_before_you_save')">
                    <x-k.facts :items="[[translate('company_it_belongs_to'), $market->companyName], [translate('market'), $market->name]]" />
                    <div class="k-pay-fields">
                        <x-k.field :label="translate('name_of_the_account')" for="new-label" required><input class="form-control" id="new-label" name="label" maxlength="120" required value="{{ old('label') }}"></x-k.field>
                        <x-k.field :label="translate('mode')" for="new-environment" required>
                            <select class="form-select" id="new-environment" name="environment" required>
                                <option value="test">{{ translate('test') }}</option>
                                <option value="live" @selected(old('environment') === 'live')>{{ translate('live') }}</option>
                            </select>
                        </x-k.field>
                        @if ($gateway->regions !== [])
                            <x-k.field :label="translate('region_at_the_provider')" for="new-region" required :hint="translate('the_address_behind_a_region_is_known_to_the_connector_and_is_never_typed')">
                                <select class="form-select" id="new-region" name="region" required data-k-region>
                                    <option value="">{{ translate('choose') }}</option>
                                    @foreach ($gateway->regions as $region => $host)<option value="{{ $region }}" @selected(old('region') === $region)>{{ sideBySide([\App\Services\Payments\Panel\WordsOfPaying::region($region), parse_url($host, PHP_URL_HOST) ?: $host]) }}</option>@endforeach
                                </select>
                            </x-k.field>
                        @endif
                        @include('admin-views.payments.gateways._contract-who')
                    </div>
                </x-k.part>
                <x-k.part :title="'2. ' . translate('number_and_keys')" :lead="translate('a_key_is_written_once_and_never_shown_again')">
                    <div class="k-pay-fields">
                        @include('admin-views.payments.gateways._contract-number')
                        <x-k.field :label="translate('number_of_the_merchant_at_the_provider')" for="new-merchant" :hint="translate('leave_it_empty_where_the_provider_tells_it_by_itself')"><input class="form-control" id="new-merchant" name="external_merchant" maxlength="120" dir="ltr" value="{{ old('external_merchant') }}"></x-k.field>
                        @include('admin-views.payments.gateways.sections._keys', ['formId' => 'new', 'held' => [], 'region' => null])
                        <label class="k-pay-tick"><input class="form-check-input" type="checkbox" name="is_shared_outside" value="1" @checked(old('is_shared_outside'))><span>{{ translate('this_account_also_takes_payments_for_another_shop_or_program') }}</span></label>
                    </div>
                </x-k.part>
                <x-k.part :title="'3. ' . translate('what_it_allows')" :lead="translate('as_it_stands_in_the_contract_and_not_as_you_wish_it')">
                    @include('admin-views.payments.gateways._contract-fields')
                </x-k.part>
                <x-k.step-up id="new-account" action="credential_change" class="k-pay-sure" />
                <div class="k-pay-keep"><p>{{ translate('a_new_account_is_off_and_serves_no_market') }}</p><x-k.button type="submit" variant="primary">{{ translate('save_and_go_on_to_the_test') }}</x-k.button></div>
            </form>
        @endif
    </div>
@endsection
