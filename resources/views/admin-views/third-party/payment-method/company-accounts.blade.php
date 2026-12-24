{{-- The gateway accounts of the companies (D2-08): the ones of the countries this employee holds, and a form to open one for a country they hold.

     A credential is only ever NAMED here, as saved or missing: the page is given no value of one, so an empty field is how a stored one is kept. The
     mode and the credentials are printed by fixed keys, because translate() writes a key it does not know into the language files. --}}
@extends('layouts.admin.app')

@section('title', translate('gateway_accounts_of_the_companies'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-4 pb-2">
            <h2 class="h1 mb-0 text-capitalize d-flex align-items-center gap-2">
                <img src="{{ dynamicAsset(path: 'public/assets/back-end/img/3rd-party.png') }}" alt="">
                {{ translate('gateway_accounts_of_the_companies') }}
            </h2>
        </div>

        @include('admin-views.third-party._third-party-payment-method-menu')

        @if ($whyThereAreNone !== null)
            <div class="alert alert-info fs-12" role="note">{{ $whyThereAreNone }}</div>
        @else
            <p class="fs-12">{{ translate('an_account_belongs_to_the_company_of_its_country_and_a_country_with_no_active_account_uses_the_platforms_own') }}</p>

            @if ($errors->any())
                <div class="alert alert-danger fs-12" role="alert">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            <div class="row g-3">
                @foreach ($accounts as $account)
                    <div class="col-xl-6">
                        <div class="card h-100">
                            <div class="card-body">
                                <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                                    <div>
                                        <h3 class="mb-1 text-capitalize">
                                            {{ $account['market'] }} - {{ str_replace('_', ' ', $account['gateway']) }}
                                            ({{ $account['environment'] === 'live' ? translate('live') : translate('test') }})
                                        </h3>
                                        <p class="fs-12 mb-0">{{ translate('company') }}: {{ $account['company'] ?? translate('not_registered') }}</p>
                                        @if ($account['webhook_url'] !== null)
                                            <p class="fs-12 mb-0 text-break">{{ translate('webhook') }}: {{ $account['webhook_url'] }}</p>
                                        @endif
                                    </div>
                                    <span class="badge {{ $account['active'] ? 'text-bg-success badge-success' : 'text-bg-danger badge-danger' }}">
                                        {{ $account['active'] ? translate('active') : translate('inactive') }}
                                    </span>
                                </div>
                                @if ($account['replaced'])
                                    <p class="fs-12">{{ translate('another_merchant_replaced_the_one_of_this_account_which_only_finishes_the_payments_it_took') }}</p>
                                @endif

                                <form action="{{ route('admin.third-party.payment-method.accounts.update', ['account' => $account['id']]) }}" method="post">
                                    @csrf
                                    @method('PUT')
                                    @php($held = [...$account['secrets_held'], ...($account['has_webhook_secret'] ? [\App\Services\Payments\GatewayAccountSecrets::WEBHOOK_SECRET] : [])])
                                    @include('admin-views.third-party.payment-method.partials._company-account-fields', [
                                        'formId' => 'gateway-account-' . $account['id'],
                                        'label' => $account['label'],
                                        'held' => $held,
                                        'credentials' => $account['pay_later'] === null
                                            ? $credentials
                                            : array_intersect_key($credentials, array_flip([...$account['pay_later']['credentials'], ...$held])),
                                    ])

                                    @if ($account['secrets_held'] !== [] || $account['has_webhook_secret'] || $account['replaced'])
                                        @include('admin-views.third-party.payment-method.partials._whose-credentials-these-are', [
                                            'formId' => 'gateway-account-' . $account['id'],
                                            'replaced' => $account['replaced'],
                                        ])
                                    @endif

                                    @if ($account['company_to_file_under'] !== null)
                                        <div class="alert alert-warning fs-12 mt-3 mb-0">
                                            <p class="mb-1">{{ translate('this_gateway_account_is_filed_under_the_company_of_another_country') }}</p>
                                            <div class="form-check">
                                                <input class="form-check-input" type="checkbox" name="company" required
                                                       value="{{ $account['company_to_file_under'] }}" id="gateway-account-{{ $account['id'] }}-company">
                                                <label class="form-check-label" for="gateway-account-{{ $account['id'] }}-company">
                                                    {{ translate('these_credentials_are_those_of_the_company_of_this_country_so_file_the_account_under_it') }}
                                                </label>
                                            </div>
                                        </div>
                                    @endif

                                    <div class="mt-3">
                                        <x-k.step-up :id="'gateway-account-' . $account['id']" action="credential_change" />
                                        <button type="submit" class="btn btn-primary">{{ translate('save') }}</button>
                                    </div>
                                </form>

                                @unless ($account['replaced'])
                                    <form action="{{ route('admin.third-party.payment-method.accounts.status', ['account' => $account['id']]) }}" method="post" class="mt-3">
                                        @csrf
                                        @method('PUT')
                                        <input type="hidden" name="status" value="{{ $account['active'] ? 0 : 1 }}">
                                        <x-k.step-up :id="'gateway-account-status-' . $account['id']" action="credential_change" />
                                        <button type="submit" class="btn {{ $account['active'] ? 'btn-outline-danger' : 'btn-outline-primary' }}">
                                            {{ $account['active'] ? translate('turn_off') : translate('turn_on') }}
                                        </button>
                                    </form>
                                @endunless

                                @includeWhen($account['currencies'] !== [], 'admin-views.third-party.payment-method.partials._what-the-provider-agreed-to')
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="card mt-3">
                <div class="card-body">
                    <h3 class="mb-1">{{ translate('Add_New') }}</h3>
                    <p class="fs-12">{{ translate('a_new_account_is_switched_off_until_somebody_turns_it_on') }}</p>

                    <form action="{{ route('admin.third-party.payment-method.accounts.store') }}" method="post">
                        @csrf
                        <div class="row g-3 mb-3">
                            <div class="col-sm-4">
                                <label class="form-label" for="new-gateway-account-country">{{ translate('country') }}</label>
                                <select class="form-control" id="new-gateway-account-country" name="country" required>
                                    @foreach ($countries as $country)
                                        <option value="{{ $country }}" @selected(old('country') === $country)>{{ $country }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label" for="new-gateway-account-gateway">{{ translate('gateway') }}</label>
                                <select class="form-control text-capitalize" id="new-gateway-account-gateway" name="gateway" required>
                                    @foreach ($gateways as $gateway)
                                        <option value="{{ $gateway }}" @selected(old('gateway') === $gateway)>{{ str_replace('_', ' ', $gateway) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label" for="new-gateway-account-environment">{{ translate('mode') }}</label>
                                <select class="form-control" id="new-gateway-account-environment" name="environment" required>
                                    <option value="test" @selected(old('environment') === 'test')>{{ translate('test') }}</option>
                                    <option value="live" @selected(old('environment') === 'live')>{{ translate('live') }}</option>
                                </select>
                            </div>
                        </div>
                        @include('admin-views.third-party.payment-method.partials._company-account-fields', [
                            'formId' => 'new-gateway-account',
                            'label' => old('label'),
                            'held' => [],
                        ])
                        <div class="mt-3">
                            <x-k.step-up id="new-gateway-account" action="credential_change" />
                            <button type="submit" class="btn btn-primary">{{ translate('add') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    </div>
@endsection
