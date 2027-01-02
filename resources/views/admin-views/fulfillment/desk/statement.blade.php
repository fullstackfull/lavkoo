@php
    use App\Models\CarrierStatement;
    use App\Models\CarrierStatementLine;
    use App\Services\OperationalCosts\Support\Money;
    $sum = static fn (?Money $amount, string $currency): string => $amount === null ? '—' : amountWithCode($amount->toFloat(), $currency);
    $word = static fn (string $kind, ?string $component): string => sideBySide([translate($component === null ? 'statement_line_' . $kind : 'statement_fee_' . $component), $kind === 'refund' ? translate('given_back') : null]);
@endphp
@extends('layouts.admin.app')

@section('title', sideBySide([$here->carrier->label(), translate('statement') . ' #' . $statement->id]))

@section('content')
    <x-k.area name="supply" script />
    <x-k.area name="depot" />
    <div class="content container-fluid k-depot">
        @include('admin-views.fulfillment.desk._head', ['open' => 'statements'])
        @if ($errors->any())<p class="k-field__error" role="alert">{{ $errors->first() }}</p>@endif

        <x-k.pane class="k-night k-stage" :title="$statement->file_name" :note="translate('statement_' . $statement->state . '_means')">
            <x-k.figures :rows="$sums->map(static fn (array $one): array => ['label' => $word($one['kind'], $one['component']), 'value' => $sum($one['sum'], $one['currency'])])->all()" />
            <x-k.facts :items="[
                [translate('its_days'), $statement->first_day ? dateForItsReaders($statement->first_day, 'j M') . ' – ' . dateForItsReaders($statement->last_day, 'j M Y') : null],
                [translate('set_aside_and_not_counted'), number_format($setAside)],
                [translate('without_a_parcel'), number_format($withoutAParcel)],
                [translate('fees'), translate($statement->fees_are_kept_from_the_cash ? 'it_pays_the_cash_over_without_its_fees' : 'it_pays_all_of_the_cash_over')],
                [translate('why_it_was_taken_back'), $statement->taken_back_because],
            ]" />
            <div class="k-row">
                @if ($statement->state === CarrierStatement::PREVIEW)
                    <form method="POST" action="{{ $here->url('statements.take', ['statement' => $statement->id]) }}">@csrf<button class="k-btn k-btn--primary" type="submit"><x-k.icon name="check" :size="17" />{{ translate('it_is_right_count_it') }}</button></form>
                    <form method="POST" action="{{ $here->url('statements.throw-away', ['statement' => $statement->id]) }}">@csrf<button class="k-btn k-btn--quiet" type="submit">{{ translate('throw_it_away') }}</button></form>
                @elseif ($statement->state === CarrierStatement::TAKEN)
                    <button class="k-btn k-btn--quiet" type="button" data-bs-toggle="modal" data-bs-target="#k-take-back">{{ translate('take_it_back') }}</button>
                @endif
            </div>
        </x-k.pane>

        @if ($facts->isNotEmpty())
            <x-k.pane :title="translate('four_facts_of_the_cash')" :note="translate('none_of_them_follows_from_another')">
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('shipment') }}</th><th class="k-table__num">{{ translate('cash_to_collect') }}</th><th>{{ translate('was_it_delivered') }}</th><th class="k-table__num">{{ translate('the_company_took') }}</th><th class="k-table__num">{{ translate('the_bank_received') }}</th><th>{{ translate('is_it_matched') }}</th></tr></thead>
                        <tbody>
                            @foreach ($parcels as $parcel)
                                @continue(!$facts->has($parcel->id))
                                @php $fact = $facts[$parcel->id]; @endphp
                                <tr>
                                    <td class="k-cell--grows"><a href="{{ route('admin.fulfillment-providers.fulfillments.show', $parcel->id) }}"><b class="k-num" dir="ltr">{{ $parcel->reference }}</b></a></td>
                                    <td class="k-table__num"><span class="k-num" dir="ltr">{{ $sum($fact->due, $fact->currency) }}</span></td>
                                    <td>{{ $fact->deliveredAt ? dateForItsReaders($fact->deliveredAt, 'j M Y') : translate('not_yet') }}</td>
                                    <td class="k-table__num"><span class="k-num" dir="ltr">{{ $sum($fact->taken, $fact->currency) }}</span></td>
                                    <td class="k-table__num"><span class="k-num" dir="ltr">{{ $sum($fact->received, $fact->currency) }}</span></td>
                                    <td>
                                        @if ($fact->isMatched())<x-k.badge tone="success">{{ translate('matched') }}</x-k.badge>
                                        @elseif ($fact->isOpen())<x-k.badge tone="warning">{{ translate('difference') }} <span class="k-num" dir="ltr">{{ $sum($fact->difference(), $fact->currency) }}</span></x-k.badge>
                                            <button class="k-btn k-btn--ghost k-btn--sm" type="button" data-bs-toggle="modal" data-bs-target="#k-explain-{{ $parcel->id }}">{{ translate('what_proves_the_difference') }}</button>
                                        @else<x-k.badge>{{ translate('not_yet') }}</x-k.badge>@if ($fact->proofOfTheDifference) <bdi class="k-note">{{ $fact->proofOfTheDifference }}</bdi>@endif
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-k.pane>
        @endif

        <x-k.pane :title="translate('its_lines')">
            <div class="k-table-wrap">
                <table class="k-table k-table--folds">
                    <thead><tr><th>{{ translate('order_or_waybill') }}</th><th>{{ translate('what_it_is') }}</th><th class="k-table__num">{{ translate('amount') }}</th><th>{{ translate('transfer') }}</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr>
                                <td class="k-cell--grows">@if ($line->parcel)<a href="{{ route('admin.fulfillment-providers.fulfillments.show', $line->parcel->id) }}"><b class="k-num" dir="ltr">{{ $line->parcel->reference }}</b></a>@else<bdi class="k-num" dir="ltr">{{ $line->order_reference ?? $line->shipment_reference ?? '—' }}</bdi>@endif
                                    <p class="k-note">{{ translate('row') }} <span class="k-num">{{ $line->row_number }}</span></p>@if ($line->day)<p class="k-note">{{ dateForItsReaders($line->day, 'j M Y') }}</p>@endif</td>
                                <td>{{ $word($line->kind, $line->component) }}</td>
                                <td class="k-table__num"><span class="k-num" dir="ltr">{{ $sum(Money::of($line->amount), $line->currency) }}</span></td>
                                <td><bdi class="k-num" dir="ltr">{{ $line->transfer_reference ?? '—' }}</bdi></td>
                                <td>@if (in_array($line->state, [CarrierStatementLine::REPEATED, CarrierStatementLine::A_TOTAL, CarrierStatementLine::NAMELESS], true))<x-k.badge tone="warning">{{ translate('statement_line_is_' . $line->state) }}</x-k.badge>@elseif (!$line->parcel)<x-k.badge>{{ translate('without_a_parcel') }}</x-k.badge>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $lines->links() }}
        </x-k.pane>

        @if ($statement->state === CarrierStatement::TAKEN)
            <x-k.dialog id="k-take-back" size="narrow" :title="translate('take_it_back')" :of="$statement->file_name" :lead="translate('its_money_cash_and_costs_are_taken_out_again')">
                <form method="POST" action="{{ $here->url('statements.take-back', ['statement' => $statement->id]) }}">@csrf
                    <div class="modal-body">
                        <x-k.field :label="translate('why_it_was_taken_back')" for="k-because" required><textarea class="form-control" id="k-because" name="because" rows="2" maxlength="500" required></textarea></x-k.field>
                        <x-k.step-up id="k-take-back-sure" action="credential_change" :words="false" />
                    </div>
                    <div class="modal-footer"><button class="k-btn k-btn--primary" type="submit">{{ translate('take_it_back') }}</button></div>
                </form>
            </x-k.dialog>
        @endif
        @foreach ($parcels as $parcel)
            @continue(!$facts->has($parcel->id) || !$facts[$parcel->id]->isOpen())
            <x-k.dialog id="k-explain-{{ $parcel->id }}" size="narrow" :title="translate('what_proves_the_difference')" :of="$parcel->reference">
                <form method="POST" action="{{ $here->url('statements.close', ['parcel' => $parcel->id]) }}">@csrf
                    <div class="modal-body"><x-k.field :label="translate('what_proves_the_difference')" for="k-proof-{{ $parcel->id }}" required><textarea class="form-control" id="k-proof-{{ $parcel->id }}" name="proof" rows="2" maxlength="500" required></textarea></x-k.field></div>
                    <div class="modal-footer"><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></div>
                </form>
            </x-k.dialog>
        @endforeach
    </div>
@endsection
