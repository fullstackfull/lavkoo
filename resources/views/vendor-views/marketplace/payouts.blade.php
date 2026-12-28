@extends('layouts.vendor.app')

@section('title', translate('payouts'))

@section('content')
    @php
        $hasPayoutCurrencies = isset($payoutCurrencies) && $payoutCurrencies->count() > 1;
        $choosesBalance = count($balances) > 1;
        $nothingToAskFor = $inCoolingPeriod || ($choosesBalance ? max(array_column($balances, 'withdrawable')) <= 0 : $withdrawable <= 0);
        $road = ['requested' => translate('you_asked_for_this_payout'), 'under_review' => translate('under_review'), 'approved' => translate('approved'), 'processing' => translate('is_being_sent'), 'paid' => translate('sent_to_you')];
    @endphp
    <x-k.area name="shop-day" />
    <x-k.area name="shop-self" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('payouts')" :subtitle="translate('how_much_is_yours_and_how_far_each_request_has_come')" />

        <section class="k-mine k-night {{ count($account) > 1 ? 'is-many' : '' }}" aria-label="{{ translate('vendor_Wallet') }}">
            @foreach ($account ?: ['' => ['pending' => 0, 'available' => 0, 'reserved' => 0, 'withdrawable' => 0, 'balance' => 0]] as $code => $held)
                @php
                    $inASettlement = round($held['balance'] - $held['pending'] - $held['withdrawable'], 4);
                @endphp
                <div class="k-mine__one">
                    {{-- The ledger writes what is held back for a payout with a minus: how much that is, is the figure without it. --}}
                    @include('vendor-views.dashboard.partials._jar', ['key' => $code ?: 'one', 'free' => $held['available'], 'held' => $held['pending'], 'away' => abs($held['reserved'])])
                    <div class="k-purse__said">
                        <h2>{{ $held['withdrawable'] < 0 ? translate('comes_off_your_next_earnings') : translate('you_can_ask_for') }}</h2>
                        <p class="k-mine__figure k-num">{{ accountMoney((string) $code, abs($held['withdrawable'])) }}</p>
                        <dl>
                            <div class="is-free"><dt>{{ translate('available') }}</dt><dd class="k-num">{{ accountMoney((string) $code, $held['available']) }}</dd></div>
                            @if ($inASettlement > 0)
                                <div class="is-within"><dt>{{ translate('in_a_settlement_being_prepared') }}</dt><dd class="k-num">{{ accountMoney((string) $code, $inASettlement) }}</dd></div>
                            @endif
                            <div class="is-held"><dt>{{ translate('pending_in_return_window') }}</dt><dd class="k-num">{{ accountMoney((string) $code, $held['pending']) }}</dd></div>
                            <div class="is-away"><dt>{{ translate('reserved_for_payouts') }}</dt><dd class="k-num">{{ accountMoney((string) $code, abs($held['reserved'])) }}</dd></div>
                        </dl>
                    </div>
                </div>
            @endforeach
        </section>

        @if ($inCoolingPeriod)
            <p class="k-payout-shut"><x-k.scene name="lock" :height="86" />{{ translate('your_bank_details_changed_recently_so_payouts_are_paused_briefly_for_your_security') }}</p>
        @elseif ($nothingToAskFor)
            <p class="k-payout-shut"><x-k.scene name="sand_turn" :height="86" />{{ translate('there_is_nothing_to_ask_for_today_your_earnings_open_when_the_return_period_of_each_order_ends') }}</p>
        @else
            <form action="{{ route('vendor.business-settings.payouts.store') }}" method="post" class="k-pane k-payout-ask" data-k-bench>
                @csrf
                <h2>{{ translate('ask_for_your_money') }}</h2>
                @if ($choosesBalance)
                    <div class="k-payout-ask__from">
                        <label class="form-label" for="account" id="account-name">{{ translate('balance_to_be_paid_from') }}</label>
                        <select class="form-control" id="account" name="account" required>
                            @foreach ($balances as $balance)
                                <option value="{{ $balance['key'] }}" @selected(old('account') === $balance['key'])>{{ accountMoney($balance['currency'], $balance['withdrawable']) }}{{ $balance['company'] ? ' (' . $balance['company'] . ')' : '' }}</option>
                            @endforeach
                        </select>
                        <x-k.choose for="account">
                            @foreach ($balances as $balance)
                                <x-k.choice :value="$balance['key']" :more="$balance['company']">{{ accountMoney($balance['currency'], $balance['withdrawable']) }}</x-k.choice>
                            @endforeach
                        </x-k.choose>
                    </div>
                @endif
                <x-k.field :label="translate('how_much')" for="amount" required :hint="$choosesBalance ? null : translate('you_can_ask_for') . ': ' . accountMoney((string) array_key_first($account), $withdrawable)">
                    <input type="number" step="{{ $choosesBalance ? 'any' : withinTheCurrencyOf(array_key_first($account), fn () => smallestUnitOfTheDefaultCurrency()) }}" min="{{ $choosesBalance ? 0 : '0.01' }}" max="{{ $choosesBalance ? '' : $withdrawable }}"
                           class="form-control k-payout-ask__amount" id="amount" name="amount" inputmode="decimal" value="{{ old('amount') }}" required>
                </x-k.field>
                <x-k.field :label="translate('how_shall_it_reach_you')" for="method">
                    <select class="form-control" id="method" name="method">
                        <option value="bank_transfer">{{ translate('bank_transfer') }}</option>
                        <option value="manual">{{ translate('by_hand') }}</option>
                    </select>
                </x-k.field>
                @if ($hasPayoutCurrencies)
                    <x-k.field :label="translate('pay_in_currency')" for="payout_currency">
                        <select class="form-control" id="payout_currency" name="payout_currency">
                            @foreach ($payoutCurrencies as $code)
                                <option value="{{ $code }}">{{ $code }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                @endif
                <x-k.button type="submit" variant="primary" size="lg">{{ translate('Send_Request') }}</x-k.button>
            </form>
        @endif

        <section class="k-pane k-draws-of" aria-labelledby="k-draws-name">
            <header><h2 id="k-draws-name">{{ translate('your_requests') }}</h2></header>
            <ul class="k-draws is-long">
                @foreach ($requests as $payout)
                    @php
                        $refused = in_array($payout->status, ['rejected', 'failed'], true);
                        $moments = ['requested' => $payout->created_at, 'approved' => $payout->reviewed_at, 'paid' => $payout->paid_at];
                        $stops = $refused
                            ? [[$road['requested'], $payout->created_at], [$payout->status === 'failed' ? translate('did_not_arrive') : translate('denied'), $payout->reviewed_at ?? $payout->updated_at]]
                            : array_map(static fn (string $stop): array => [$road[$stop], $moments[$stop] ?? null], array_keys($road));
                    @endphp
                    <li>
                        <div class="k-draws__what">
                            <b class="k-num">{{ accountMoney($payout->currency, $payout->amount) }}</b>
                            @if ($payout->payout_currency && $payout->payout_amount)
                                <small>{{ translate('paid_as') }}: <span class="k-num">{{ amountWithCode($payout->payout_amount, $payout->payout_currency) }}</span></small>
                            @endif
                            <small>{{ $payout->method === 'manual' ? translate('by_hand') : translate($payout->method ?? 'bank_transfer') }}</small>
                            <small><bdi class="k-num">{{ $payout->reference }}</bdi></small>
                        </div>
                        @include('vendor-views.partials._road-of-a-payout', [
                            'stops' => $stops,
                            'at' => $refused ? 1 : (int) array_search($payout->status, array_keys($road), true),
                            'end' => $refused ? 'refused' : ($payout->status === 'paid' ? 'paid' : null),
                        ])
                        <div class="k-draws__do">
                            @if ($payout->isOpen())
                                <form action="{{ route('vendor.business-settings.payouts.cancel', $payout->id) }}" method="post" id="k-take-back-{{ $payout->id }}">
                                    @csrf
                                    <button type="button" class="k-round show-delete-data-alert" aria-label="{{ translate('take_the_request_back') }}: {{ $payout->reference }}" data-k-tip="{{ translate('take_the_request_back') }}"
                                            data-alert-title="{{ translate('do_you_take_this_request_back') }}"
                                            data-alert-text="{{ translate('the_amount_returns_to_your_balance_and_you_can_ask_for_it_again') }}"
                                            data-id="k-take-back-{{ $payout->id }}"><x-k.icon name="trash" :size="17" /></button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($requests->isEmpty())
                <x-k.empty scene="card" :title="translate('you_have_not_asked_for_anything_yet')" :text="translate('here_you_see_how_far_each_request_has_come')" />
            @endif
            {!! $requests->links() !!}
        </section>
    </div>
@endsection
