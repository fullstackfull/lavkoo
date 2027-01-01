{{-- One contract, step by step. The test asks no provider and moves no money. --}}
@extends('layouts.admin.app')

@section('title', $account->label)

@php
    use App\Enums\Payments\AccountStanding;
    use App\Services\Payments\Panel\WordsOfPaying;

    $tones = [AccountStanding::READY->value => 'success', AccountStanding::READY_TO_TEST->value => 'info', AccountStanding::NOT_ASSIGNED->value => 'neutral'];
@endphp

@section('content')
    <x-k.area name="payments" script />
    <div class="content container-fluid">
        <header class="k-pay-head">
            <a class="k-round" href="{{ route('admin.payments.gateways.show', ['gateway' => $gateway->key, 'section' => 'accounts']) }}" aria-label="{{ translate('gateway_section_accounts') }}"><x-k.icon name="chevron-start" :directional="true" /></a>
            @include('admin-views.payments.gateways._logo', ['gateway' => $gateway, 'name' => $gateway->key])
            <div>
                <h1 class="k-page-head__title"><bdi>{{ $account->label }}</bdi></h1>
                <x-k.badge :tone="$account->isTest() ? 'warning' : 'accent'" :dot="false">{{ translate($account->isTest() ? 'test' : 'live') }}</x-k.badge>
            </div>
        </header>
        @include('admin-views.payments.gateways._head')
        @include('admin-views.payments.gateways._contract-steps', ['at' => $tested === null ? 3 : 4])

        <section class="k-pane k-pay-pad k-contract__part" id="standing">
            <h2 class="k-title">{{ translate('how_it_stands_in_each_shop') }}</h2>
            <ul class="k-standing">
                @forelse ($standing as $one)
                    <li>
                        @if ($one->market)<x-k.flag :market="$one->market" :size="26" /><b>{{ $markets[$one->market]->name }} <bdi class="k-num">{{ $one->currency }}</bdi></b>@endif
                        <x-k.badge :tone="$tones[$one->standing->value] ?? 'warning'">{{ translate($one->standing->value) }}</x-k.badge>
                        @if ($one->market)<small>{{ translate($one->isOn ? 'it_is_on' : 'it_is_off') }}</small>@endif
                        @if ($one->clashesWith !== [])<small>{{ sideBySide(array_map(static fn (int $id): string => $all[$id]->label ?? translate('of_another_market'), $one->clashesWith)) }}</small>@endif
                    </li>
                @empty
                    <li>{{ translate('this_account_runs_on_its_old_settings') }}</li>
                @endforelse
            </ul>
            <p class="k-pay-quiet">{{ translate('one_account_that_does_not_work_closes_no_other') }}</p>
            <div class="k-account__do">
                <x-k.button size="sm" :href="route('admin.payments.gateways.show', ['gateway' => $gateway->key, 'section' => 'markets'])">{{ translate('tie_it_to_markets') }}</x-k.button>
                @if ($seesSettlements)<x-k.button size="sm" variant="ghost" :href="route('admin.payment-settlements.accounts.show', ['account' => $account->id])">{{ translate('books_of_the_company') }}</x-k.button>@endif
                @if ($gateway->provesItsCountries || $gateway->regions !== [])<x-k.button size="sm" variant="ghost" :href="route('admin.payments.gateways.countries', ['gateway' => $gateway->key])">{{ translate('countries_of_the_provider') }}</x-k.button>@endif
            </div>
        </section>

        <section class="k-pane k-pay-pad k-contract__part" id="test">
            <h2 class="k-title">{{ translate('test_if_it_fits') }}</h2>
            <p class="k-pay-quiet">{{ translate('no_provider_is_asked_and_nothing_is_paid') }}</p>
            <form action="{{ route('admin.payments.gateways.accounts.contract', ['account' => $account->id]) }}#test" method="get" class="k-pay-ask k-pay-ask--preview">
                @include('admin-views.payments.gateways._ask')
                <x-k.button type="submit" variant="primary">{{ translate('test_if_it_fits') }}</x-k.button>
            </form>
            @if ($tested !== null)
                @include('admin-views.payments.gateways._basket')
                <ol class="k-three">
                    <li @class(['is-good' => $tested->isConnected()])>
                        <b>{{ translate('the_connection_to_the_provider') }}</b>
                        <span>{{ $tested->check === null ? translate('never_checked') : WordsOfPaying::named($tested->check->words) }}</span>
                        @if ($tested->check)<small>{{ sideBySide([translate($tested->check->asked ? 'the_provider_was_asked' : 'the_provider_was_not_asked'), dateForItsReaders($tested->check->updated_at, 'j M, H:i')]) }}</small>@endif
                    </li>
                    <li @class(['is-good' => $tested->isConfirmed])>
                        <b>{{ translate('the_approval_of_the_merchant') }}</b>
                        <span>{{ translate($tested->isConfirmed ? 'these_keys_are_of_this_merchant' : 'waits_for_a_check') }}</span>
                    </li>
                    <li @class(['is-good' => $tested->isThisOne])>
                        <b>{{ translate('paying_for_this_basket') }}</b>
                        @if ($tested->isThisOne)
                            <span>{{ WordsOfPaying::because($tested->taken->because) }}</span>
                            <small>{{ sideBySide([translate('settles_in') . ': ' . ($tested->taken->settlementCurrency ?? translate('not_known')), isset($gateway->regions[$account->region]) ? parse_url($gateway->regions[$account->region], PHP_URL_HOST) : null]) }}</small>
                        @else
                            @foreach ($tested->against as $left)<span>{{ WordsOfPaying::reason($left->reason->value) }}@if ($left->detail) <bdi>{{ $left->detail }}</bdi>@endif</span>@endforeach
                            @if ($tested->taken !== null)<span>{{ translate('another_account_takes_this_payment') }}: <bdi>{{ $all[$tested->taken->accountId]->label ?? translate('of_another_market') }}</bdi></span>
                            @elseif ($tested->against === [])<span>{{ translate('this_account_serves_no_shop_yet') }}</span>@endif
                        @endif
                        @if ($context->amount === null)<small>{{ translate('write_an_amount_to_see_limits_and_fees') }}</small>@endif
                    </li>
                </ol>
            @endif
        </section>

        @if ($mayWrite)
            <form action="{{ route('admin.payments.gateways.accounts.contract.write', ['account' => $account->id]) }}" method="post" autocomplete="off" class="k-pane k-sheet k-contract">
                @csrf
                <x-k.part :title="'1. ' . translate('who_and_where')">
                    <x-k.facts :items="[[translate('company_it_belongs_to'), $account->companyName], [translate('region_at_the_provider'), WordsOfPaying::region($account->region)], [translate('number_of_the_merchant_at_the_provider'), $account->externalMerchant]]" />
                    <div class="k-pay-fields">@include('admin-views.payments.gateways._contract-who')</div>
                </x-k.part>
                <x-k.part :title="'2. ' . translate('number_and_keys')" :lead="translate('the_keys_are_changed_on_the_page_of_the_accounts')">
                    <div class="k-pay-fields">@include('admin-views.payments.gateways._contract-number')</div>
                </x-k.part>
                <x-k.part :title="'3. ' . translate('what_it_allows')" :lead="translate('as_it_stands_in_the_contract_and_not_as_you_wish_it')">
                    @include('admin-views.payments.gateways._contract-fields')
                </x-k.part>
                <x-k.step-up id="contract" action="credential_change" class="k-pay-sure" />
                <div class="k-pay-keep"><p>{{ translate('it_counts_for_new_payments_at_once_and_what_was_begun_goes_on') }}</p><x-k.button type="submit" variant="primary">{{ translate('save_the_contract') }}</x-k.button></div>
            </form>
        @elseif ($contract->isWritten())
            <section class="k-pane k-pay-pad">
                <h2 class="k-title">{{ translate('what_it_allows') }}</h2>
                <x-k.facts lines :items="[
                    [translate('number_of_the_contract'), $contract->reference],
                    [translate('country_of_the_contract'), $contract->contractCountry],
                    [translate('contract_begins_on'), $contract->startsOn],
                    [translate('contract_ends_on'), $contract->endsOn],
                    [translate('money_the_contract_takes'), sideBySide(array_keys($contract->currencies))],
                    [translate('shops_the_contract_allows'), sideBySide($contract->terms->markets)],
                    [translate('countries_an_order_may_go_to'), sideBySide($contract->terms->orderCountries)],
                ]" />
            </section>
        @endif
    </div>
@endsection
