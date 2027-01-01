@php
    use App\Models\CarrierCashMovement;
    use App\Services\OperationalCosts\Support\Money;
    $sum = static fn (?Money $amount, ?string $currency): string => $amount === null ? '—' : ($currency === null ? $amount->toDisplay() . ' ' . translate('currency_not_said') : amountWithCode($amount->toFloat(), $currency));
    $days = ['from' => $from->format('Y-m-d'), 'until' => $until->format('Y-m-d')];
@endphp
@extends('layouts.admin.app')

@section('title', sideBySide([$here->carrier->label(), translate('its_money')]))

@section('content')
    <x-k.area name="supply" script />
    <x-k.area name="depot" />
    <div class="content container-fluid k-depot">
        @include('admin-views.fulfillment.desk._head', ['open' => 'money'])
        @if ($errors->any())<p class="k-field__error" role="alert">{{ $errors->first() }}</p>@endif

        <form method="GET" action="{{ $here->url('money') }}" class="k-row">
            @if ($here->accountKey() !== '')<input type="hidden" name="account" value="{{ $here->accountKey() }}">@endif
            <input class="form-control" type="date" name="from" value="{{ $days['from'] }}" aria-label="{{ translate('from_day') }}">
            <input class="form-control" type="date" name="until" value="{{ $days['until'] }}" aria-label="{{ translate('until_day') }}">
            <button class="k-btn k-btn--secondary" type="submit">{{ translate('show') }}</button>
        </form>

        <x-k.pane class="k-night k-stage" :title="translate('cash_it_took_at_the_doors')" :note="translate('taking_it_from_a_customer_is_not_paying_it_to_you')">
            <x-k.figures :rows="[
                ['label' => translate('still_with_the_carrier_by_its_own_words'), 'value' => $sum($stillHeld, $desk->money_currency)],
                ['label' => translate('put_into_its_wallet_and_no_cost'), 'value' => $sum(Money::of($topUps), $desk->money_currency)],
            ]" />
            @if ($movements->isEmpty())
                <x-k.empty scene="rings" :title="translate('no_cash_was_told_yet')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('what_it_is') }}</th><th class="k-table__num">{{ translate('should_be') }}</th><th class="k-table__num">{{ translate('the_carrier_says') }}</th><th class="k-table__num">{{ translate('the_bank_says') }}</th><th class="k-table__num">{{ translate('difference') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($movements as $row)
                                @php $movement = $row['is']; @endphp
                                <tr>
                                    <td class="k-cell--grows"><b>{{ translate('cash_movement_' . $movement->kind) }}</b> <bdi class="k-note k-num" dir="ltr">{{ $movement->external_key }}</bdi>
                                        @if ($movement->happened_at)<p class="k-note">{{ dateForItsReaders($movement->happened_at, 'j M Y') }}</p>@endif
                                        @if ($movement->period_from && $movement->period_until)<p class="k-note">{{ dateForItsReaders($movement->period_from, 'j M') }} – {{ dateForItsReaders($movement->period_until, 'j M Y') }}</p>@endif
                                        @if ($movement->received_reference)<p class="k-note"><bdi dir="ltr">{{ $movement->received_reference }}</bdi></p>@endif
                                    </td>
                                    <td class="k-table__num"><span class="k-num" dir="ltr">{{ $sum($row['due'], $movement->currency) }}</span></td>
                                    <td class="k-table__num"><span class="k-num" dir="ltr">{{ $sum(Money::of($movement->amount), $movement->currency) }}</span></td>
                                    <td class="k-table__num"><span class="k-num" dir="ltr">{{ $sum(Money::ofNullable($movement->received_amount), $movement->currency) }}</span></td>
                                    <td class="k-table__num">
                                        <b class="k-num" dir="ltr">{{ $sum($row['difference'], $movement->currency) }}</b>
                                        @if ($movement->difference_closed_at)<p class="k-note"><bdi>{{ $movement->difference_proof }}</bdi></p>@elseif ($row['isOpen'] && $movement->kind !== CarrierCashMovement::OTHER)<x-k.badge tone="warning">{{ translate('still_open') }}</x-k.badge>@endif
                                    </td>
                                    <td class="k-table__num">
                                        @if ($movement->kind === CarrierCashMovement::TRANSFER && $readsTheBank)<a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.accounting.odoo.settlements.bank.index') }}">{{ translate('line_of_the_bank') }}</a>@elseif ($movement->kind === CarrierCashMovement::TRANSFER)<button class="k-btn k-btn--secondary k-btn--sm" type="button" data-bs-toggle="modal" data-bs-target="#k-bank-{{ $movement->id }}">{{ translate('line_of_the_bank') }}</button>@endif
                                        @if ($row['isOpen'] && $row['difference'] !== null)<button class="k-btn k-btn--ghost k-btn--sm" type="button" data-bs-toggle="modal" data-bs-target="#k-close-{{ $movement->id }}">{{ translate('what_proves_the_difference') }}</button>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-k.pane>

        <x-k.pane :title="translate('what_each_parcel_cost')" :note="translate('a_price_list_is_shown_beside_it_and_never_booked')">
            <x-slot:beside>
                @if ($desk->reads_money)
                    <form method="POST" action="{{ $here->url('money.read') }}">@csrf<input type="hidden" name="from" value="{{ $days['from'] }}"><input type="hidden" name="until" value="{{ $days['until'] }}"><button class="k-btn k-btn--primary k-btn--sm" type="submit"><x-k.icon name="refresh" :size="16" />{{ translate('read_these_days') }}</button></form>
                @endif
            </x-slot:beside>
            <x-k.facts :items="[[translate('tax_in_charges'), $desk->decided('tax_in_charges')], [translate('storage_bills_by'), $desk->decided('storage_bills_by')]]" />
            @if ($parcels->isEmpty())
                <x-k.empty scene="rings" :title="translate('no_charge_was_told_for_these_days')" :text="$desk->reads_money ? null : translate('reading_its_money_is_switched_off_for_this_account')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('shipment') }}</th><th class="k-table__num">{{ translate('charged') }}</th><th class="k-table__num">{{ translate('given_back') }}</th><th class="k-table__num">{{ translate('its_list_of_parcels_says') }}</th><th class="k-table__num">{{ translate('price_list') }}</th><th class="k-table__num">{{ translate('difference') }}</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($parcels as $row)
                                <tr>
                                    <td class="k-cell--grows">
                                        @if ($row['parcel'])<a href="{{ route('admin.fulfillment-providers.fulfillments.show', $row['parcel']->id) }}"><b class="k-num" dir="ltr">{{ $row['parcel']->reference }}</b></a>@else<bdi class="k-num" dir="ltr">{{ $row['reference'] ?? '—' }}</bdi> <x-k.badge tone="warning">{{ translate('without_a_parcel') }}</x-k.badge>@endif
                                        <p class="k-note"><bdi>{{ $row['carrier'] }}</bdi></p>@if ($row['bill'])<p class="k-note"><bdi dir="ltr">{{ $row['bill'] }}</bdi></p>@endif @if ($row['unclear'] > 0)<p class="k-note"><x-k.badge tone="warning">{{ translate('lines_that_say_no_clear_thing') }}: {{ number_format($row['unclear']) }}</x-k.badge></p>@endif
                                    </td>
                                    @foreach (['charged', 'refunded', 'billed', 'expected'] as $figure)<td class="k-table__num"><span class="k-num" dir="ltr">{{ $sum($row[$figure], $row['currency']) }}</span></td>@endforeach
                                    <td class="k-table__num"><b class="k-num" dir="ltr">{{ $sum($row['difference'], $row['currency']) }}</b></td>
                                    <td class="k-table__num">
                                        @if ($desk->reads_money && $row['parcel'] && !$row['expected'])<form method="POST" action="{{ $here->url('money.expected') }}">@csrf<input type="hidden" name="parcel" value="{{ $row['parcel']->reference }}"><button class="k-btn k-btn--ghost k-btn--sm" type="submit">{{ translate('ask_the_price_list') }}</button></form>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{ $parcels->links() }}
            @endif
        </x-k.pane>

        @foreach ($movements as $row)
            @php $movement = $row['is']; @endphp
            @if ($movement->kind === CarrierCashMovement::TRANSFER && !$readsTheBank)
                <x-k.dialog id="k-bank-{{ $movement->id }}" size="narrow" :title="translate('line_of_the_bank')" :of="$movement->external_key">
                    <form method="POST" action="{{ $here->url('money.bank', ['movement' => $movement->id]) }}">@csrf
                        <div class="modal-body k-fields">
                            <x-k.field class="is-whole" :label="translate('reference_at_the_bank')" for="k-bank-ref-{{ $movement->id }}" required><input class="form-control" id="k-bank-ref-{{ $movement->id }}" name="reference" maxlength="120" dir="ltr" value="{{ $movement->received_reference }}" required></x-k.field>
                            <x-k.field :label="translate('what_reached_the_bank')" for="k-bank-sum-{{ $movement->id }}" required><input class="form-control" id="k-bank-sum-{{ $movement->id }}" name="amount" type="number" step="any" min="0" dir="ltr" required></x-k.field>
                            <x-k.field :label="translate('the_day_it_was_paid')" for="k-bank-day-{{ $movement->id }}" required><input class="form-control" id="k-bank-day-{{ $movement->id }}" name="day" type="date" value="{{ $movement->received_day?->format('Y-m-d') }}" required></x-k.field>
                        </div>
                        <div class="modal-footer"><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></div>
                    </form>
                </x-k.dialog>
            @endif
            @if ($row['isOpen'] && $row['difference'] !== null)
                <x-k.dialog id="k-close-{{ $movement->id }}" size="narrow" :title="translate('what_proves_the_difference')" :of="$movement->external_key">
                    <form method="POST" action="{{ $here->url('money.close', ['movement' => $movement->id]) }}">@csrf
                        <div class="modal-body"><x-k.field :label="translate('what_proves_the_difference')" for="k-proof-of-{{ $movement->id }}" required><textarea class="form-control" id="k-proof-of-{{ $movement->id }}" name="proof" rows="2" maxlength="500" required></textarea></x-k.field></div>
                        <div class="modal-footer"><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></div>
                    </form>
                </x-k.dialog>
            @endif
        @endforeach
    </div>
@endsection
