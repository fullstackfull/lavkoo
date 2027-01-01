{{-- The gateway accounts of the companies (D2-08): the ones of the countries this employee holds, and a form to open one for a country they hold. They hang in a
     cabinet of keys, a hook for each country, and the file of an account opens where its tag is pressed.

     A credential is only ever NAMED here, as saved or missing: the page is given no value of one, so an empty field is how a stored one is kept. The
     mode and the credentials are printed by fixed keys, because translate() writes a key it does not know into the language files. --}}
@extends('layouts.admin.app')

@section('title', translate('gateway_accounts_of_the_companies'))

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('gateway_accounts_of_the_companies')">
            @if ($whyThereAreNone === null)
                <x-slot:actions>
                    <x-k.button variant="primary" icon="plus" data-k-make>{{ translate('open_a_company_account') }}</x-k.button>
                </x-slot:actions>
            @endif
        </x-k.page-header>
        @include('admin-views.third-party._third-party-payment-method-menu')

        @if ($errors->any())
            <div class="k-warn" role="alert">
                <x-k.icon name="alert" :size="20" />
                <div>
                    @foreach ($errors->all() as $error)
                        <p>{{ $error }}</p>
                    @endforeach
                </div>
            </div>
        @endif

        @if ($whyThereAreNone === null)
            <x-k.maker :open="$errors->any() && old('country') !== null">
                <form action="{{ route('admin.third-party.payment-method.accounts.store') }}" method="post" class="k-pane k-sheet k-new-account">
                    @csrf
                    <x-k.part :title="translate('where_does_it_belong')" :lead="translate('a_new_account_is_switched_off_until_somebody_turns_it_on')">
                        <div class="k-new-account__where">
                            <x-k.field :label="translate('country')" for="new-gateway-account-country" required>
                                <select class="form-select" id="new-gateway-account-country" name="country" required>
                                    @foreach ($countries as $country)
                                        <option value="{{ $country }}" @selected(old('country') === $country)>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $country) }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                            <x-k.field :label="translate('gateway')" for="new-gateway-account-gateway" required>
                                <select class="form-select" id="new-gateway-account-gateway" name="gateway" data-k-asks-for-keys required>
                                    @foreach ($gateways as $gateway)
                                        <option value="{{ $gateway }}" @selected(old('gateway') === $gateway)>{{ \App\Services\Payments\NameOfAGateway::shown(key: $gateway) }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                            <x-k.field :label="translate('mode')" for="new-gateway-account-environment" required>
                                <select class="form-select" id="new-gateway-account-environment" name="environment" required>
                                    <option value="test" @selected(old('environment') === 'test')>{{ translate('test') }}</option>
                                    <option value="live" @selected(old('environment') === 'live')>{{ translate('live') }}</option>
                                </select>
                            </x-k.field>
                        </div>
                    </x-k.part>
                    <x-k.part :title="translate('keys_of_the_account')" :lead="translate('fill_in_only_what_the_provider_gave_you')">
                        @include('admin-views.third-party.payment-method.partials._company-account-fields', [
                            'formId' => 'new-gateway-account',
                            'label' => old('label'),
                            'held' => [],
                            'ofGateway' => old('gateway', $gateways[0] ?? ''),
                        ])
                    </x-k.part>
                    <x-k.step-up id="new-gateway-account" action="credential_change" class="k-account-bench__sure" />
                    <div class="k-new-account__do">
                        <button type="button" class="k-btn k-btn--ghost" data-k-make>{{ translate('cancel') }}</button>
                        <button type="submit" class="k-btn k-btn--primary">{{ translate('add') }}</button>
                    </div>
                </form>
            </x-k.maker>
        @endif

        @if (\App\Services\Storefront\StorefrontResolver::fromConfig()->isEnabled())
            @include('admin-views.third-party.payment-method.partials._cabinet-of-accounts')
        @else
            <x-k.empty scene="rings_apart" :title="translate('the_shop_sells_in_one_country')" :text="translate('its_payments_go_through_the_platforms_own_gateway_settings')" />
        @endif

        @foreach ($accounts as $account)
            @include('admin-views.third-party.payment-method.partials._company-account-file')
        @endforeach
    </div>
@endsection
