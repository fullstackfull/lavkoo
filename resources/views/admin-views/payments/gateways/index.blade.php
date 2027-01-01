{{-- Every gateway of the shop: whose accounts it has, where it serves and in which place there, and what was last heard of it. No secret is on this page. --}}
@extends('layouts.admin.app')

@section('title', translate('payment_gateways'))

@php
    use App\Services\Payments\Panel\Data\GatewayRow;
    use App\Services\Payments\Panel\PaymentPanelPermissionService;

    $tones = [GatewayRow::RUNNING => 'success', GatewayRow::STOPPED => 'danger', GatewayRow::OLD_SETTINGS => 'warning', GatewayRow::BY_HAND => 'info', GatewayRow::NOT_CONNECTED => 'neutral'];
    $seesAccounts = PaymentPanelPermissionService::seesAccounts();
    $when = static fn (?\DateTimeInterface $moment): string => $moment === null ? translate('not_known') : dateForItsReaders($moment, 'j M, H:i');
@endphp

@section('content')
    <x-k.area name="payments" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('payment_gateways')" :subtitle="translate('whose_account_takes_the_money_in_which_market_and_in_which_order')" />
        @include('admin-views.payments.gateways._head', ['current' => 'index'])

        <form action="{{ route('admin.payments.gateways.index') }}" method="get" class="k-pay-ask">
            <x-k.field :label="translate('search')" for="gateways-search" class="k-pay-ask__search">
                <input type="search" class="form-control" id="gateways-search" name="search" value="{{ $asked['search'] ?? '' }}" placeholder="{{ translate('a_gateway_or_an_account') }}">
            </x-k.field>
            @unless ($isOneMarket)
                <x-k.field :label="translate('market')" for="gateways-market">
                    <select class="form-select" id="gateways-market" name="market">
                        <option value="">{{ translate('all') }}</option>
                        @foreach ($markets as $market)<option value="{{ $market->key }}" @selected(($asked['market'] ?? null) === $market->key)>{{ $market->name }}</option>@endforeach
                    </select>
                </x-k.field>
                <x-k.field :label="translate('currency')" for="gateways-currency">
                    <select class="form-select" id="gateways-currency" name="currency">
                        <option value="">{{ translate('all') }}</option>
                        @foreach ($currencies as $currency)<option value="{{ $currency }}" @selected(($asked['currency'] ?? null) === $currency)>{{ $currency }}</option>@endforeach
                    </select>
                </x-k.field>
            @endunless
            <x-k.field :label="translate('state')" for="gateways-state">
                <select class="form-select" id="gateways-state" name="state">
                    <option value="">{{ translate('all') }}</option>
                    @foreach (GatewayRow::STATES as $state)<option value="{{ $state }}" @selected(($asked['state'] ?? null) === $state)>{{ \App\Services\Payments\Panel\WordsOfPaying::state($state) }}</option>@endforeach
                </select>
            </x-k.field>
            <x-k.button type="submit" icon="search">{{ translate('show') }}</x-k.button>
        </form>

        @if ($rows === [])
            <x-k.empty scene="search_none" :title="translate('no_gateway_fits_this')" :text="translate('take_one_of_the_questions_away')">
                <x-slot:action><x-k.button :href="route('admin.payments.gateways.index')">{{ translate('show_all') }}</x-k.button></x-slot:action>
            </x-k.empty>
        @endif

        <ul class="k-tills">
            @foreach ($rows as $row)
                <li @class(['k-paygate', 'is-' . str_replace('_', '-', $row->state)])>
                    @include('admin-views.payments.gateways._logo', ['gateway' => $row->gateway, 'name' => $row->name])
                    <div class="k-till__who">
                        <h2><a href="{{ route('admin.payments.gateways.show', ['gateway' => $row->gateway->key]) }}"><bdi>{{ $row->name }}</bdi></a></h2>
                        <x-k.badge :tone="$tones[$row->state]">{{ \App\Services\Payments\Panel\WordsOfPaying::state($row->state) }}</x-k.badge>
                    </div>
                    <div class="k-till__accounts">
                        @if ($seesAccounts && $row->accounts !== [])
                            <ul>
                                @foreach ($row->accounts as $account)<li><bdi>{{ $account->label }}</bdi>@if ($account->isTest()) <small>{{ translate('test') }}</small>@endif</li>@endforeach
                            </ul>
                        @elseif ($seesAccounts && $row->state !== GatewayRow::BY_HAND)
                            <span class="k-till__none">{{ translate('no_account') }}</span>
                        @endif
                    </div>
                    @if ($row->places !== [])
                        <ul class="k-queue" aria-label="{{ translate('its_place_in_each_market') }}">
                            @foreach (array_intersect_key($markets, $row->places) as $key => $market)
                                <li>
                                    <x-k.flag :market="$key" :size="30" />
                                    <b class="k-num">{{ $row->places[$key] ?? '–' }}</b>
                                    <span class="{{ $isOneMarket ? 'visually-hidden' : '' }}">{{ $market->name }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($row->accounts !== [])
                        <x-k.facts class="k-till__heard">
                            <div>
                                <dt>{{ translate('last_check') }}</dt>
                                <dd>
                                    @if ($check = $row->lastCheck())
                                        <span @class(['is-good' => $check->passed && $check->asked, 'is-bad' => !$check->passed])>{{ translate($check->passed ? ($check->asked ? 'passed' : 'only_the_fields') : 'failed') }}</span> <small>{{ $when($check->updated_at) }}</small>
                                    @else
                                        {{ translate('never_checked') }}
                                    @endif
                                </dd>
                            </div>
                            <div><dt>{{ translate('last_notification') }}</dt><dd>{{ $when($row->news->lastNotification) }}</dd></div>
                            <div><dt>{{ translate('oldest_settlement_that_does_not_agree') }}</dt><dd>{{ $when($row->news->oldestUnmatchedSettlement) }}</dd></div>
                        </x-k.facts>
                    @endif
                    <x-k.icon name="chevron-end" :size="18" :directional="true" class="k-till__go" />
                </li>
            @endforeach
        </ul>

        @if ($maySwitch)
            <form action="{{ route('admin.payments.gateways.switch') }}" method="post" class="k-pay-foot">
                @csrf
                <input type="hidden" name="on" value="0">
                <p>{{ translate('these_pages_can_be_switched_off_and_what_was_published_stays') }}</p>
                <x-k.step-up id="switch" action="integration_switch" class="k-pay-sure" />
                <x-k.button type="submit" variant="ghost" size="sm">{{ translate('switch_these_pages_off') }}</x-k.button>
            </form>
        @endif
    </div>
@endsection
