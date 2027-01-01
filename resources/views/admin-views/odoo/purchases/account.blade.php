@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Services\DirectSupply\Support\SupplyWords')

@section('title', $supplier->name)

@section('content')
    <x-k.area name="costs" script />
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="$supplier->name" :subtitle="translate('accounts_of_suppliers_help')" :back="route('admin.odoo.purchases.accounts.index')" :back-label="translate('accounts_of_suppliers')" />
        @include('admin-views.odoo.purchases._ways')

        @foreach ($balances as $balance)
            @include('admin-views.odoo.purchases._balance')
        @endforeach

        <x-k.pane class="k-sheeted" :title="translate('money_given_to_them')">
            <p class="k-cost-help">{{ translate('money_given_to_them_help') }}</p>
            @if ($money->isNotEmpty())
                <div class="k-table-wrap"><table class="k-table k-table--folds">
                    <thead><tr><th>{{ translate('what_it_was_for') }}</th><th>{{ translate('Day') }}</th><th class="k-table__num">{{ translate('amount') }}</th><th class="k-table__num">{{ translate('not_used_yet') }}</th><th><span class="visually-hidden">{{ translate('action') }}</span></th></tr></thead>
                    <tbody>
                    @foreach ($money as $given)
                        <tr>
                            <td class="k-cell--key">{{ SupplyWords::of('supplier_money_' . $given->kind) }}<span class="k-table__under"><bdi>{{ $given->reference }}</bdi></span></td>
                            <td>{{ dateForItsReaders($given->happened_on, 'j M Y') }}</td>
                            <td class="k-table__num"><span class="k-num">{{ CostFormat::amount($given->amount, $given->currency) }}</span></td>
                            <td class="k-table__num"><span class="k-num">{{ CostFormat::amount($leftOf[$given->id], $given->currency) }}</span></td>
                            <td>
                                @if ($leftOf[$given->id]->isPositive() && $unpaid->isNotEmpty())
                                    <details><summary>{{ translate('use_it_for_a_bill') }}</summary>
                                        <form method="POST" action="{{ route('admin.odoo.purchases.accounts.use', [$supplier->id, $given->id]) }}" class="k-fields">
                                            @csrf
                                            <select class="k-select" name="invoice_id" required aria-label="{{ translate('bill_of_the_supplier') }}">@foreach ($unpaid as $invoiceId => $row)<option value="{{ $invoiceId }}">{{ sideBySide([$row['bill']->invoice->invoice_number, CostFormat::amount($row['amount'], $row['bill']->invoice->currency)]) }}</option>@endforeach</select>
                                            <input class="k-input" type="number" min="0" step="any" name="amount" required aria-label="{{ translate('amount') }}" placeholder="{{ translate('amount') }}">
                                            @include('admin-views.odoo.purchases._day', ['name' => 'used_on', 'key' => 'used-' . $given->id, 'label' => translate('Day'), 'isNeeded' => true, 'value' => now()->toDateString()])
                                            <input class="k-input" name="reference" required maxlength="120" aria-label="{{ translate('number_of_the_paper') }}" placeholder="{{ translate('number_of_the_paper') }}">
                                            <button class="k-btn" type="submit">{{ translate('save') }}</button>
                                        </form>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
            <details>
                <summary>{{ translate('record_money_given') }}</summary>
                <form method="POST" action="{{ route('admin.odoo.purchases.accounts.money', $supplier->id) }}" class="k-fields">
                    @csrf
                    <x-k.field :label="translate('what_it_was_for')" for="money-kind" required><select class="k-select" id="money-kind" name="kind">@foreach ($kinds as $kind)<option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ SupplyWords::of('supplier_money_' . $kind) }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('amount')" for="money-amount" required :error="$errors->first('amount')"><input class="k-input" type="number" min="0" step="any" id="money-amount" name="amount" required value="{{ old('amount') }}"></x-k.field>
                    <x-k.field :label="translate('Currency')" for="money-currency" required :error="$errors->first('currency')"><input class="k-input" id="money-currency" name="currency" maxlength="3" required value="{{ old('currency') }}" dir="ltr"></x-k.field>
                    @include('admin-views.odoo.purchases._day', ['name' => 'happened_on', 'label' => translate('Day'), 'isNeeded' => true, 'value' => now()->toDateString()])
                    <x-k.field :label="translate('number_of_the_paper')" for="money-reference" required :error="$errors->first('reference')"><input class="k-input" id="money-reference" name="reference" maxlength="120" required value="{{ old('reference') }}"></x-k.field>
                    @include('admin-views.odoo.purchases._company')
                    <x-k.field :label="translate('note')" for="money-note"><input class="k-input" id="money-note" name="note" maxlength="500" value="{{ old('note') }}"></x-k.field>
                    <div class="k-row"><button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button></div>
                </form>
            </details>
        </x-k.pane>

        <x-k.pane class="k-sheeted" :title="translate('what_they_owe_back')">
            <p class="k-cost-help">{{ translate('what_they_owe_back_help') }}</p>
            @forelse ($claims as $claim)
                <div class="k-return">
                    <x-k.facts :items="[
                        [translate('why'), SupplyWords::of('claim_reason_' . $claim->reason)],
                        [translate('request'), $claim->line?->directOrder?->reference],
                        [translate('quantity'), CostFormat::figure($claim->quantity)],
                        [translate('still_open'), $leftOfClaim[$claim->id] === null ? translate('amount_not_known') : CostFormat::amount($leftOfClaim[$claim->id], $claim->currency)],
                        [translate('since'), dateForItsReaders($claim->opened_on, 'j M Y')],
                    ]" />
                    <form method="POST" action="{{ route('admin.odoo.purchases.accounts.give-up', [$supplier->id, $claim->id]) }}" class="k-cost-ask is-line">
                        @csrf
                        <input class="k-input" name="why" required maxlength="500" aria-label="{{ translate('why') }}" placeholder="{{ translate('why') }}">
                        <button class="k-btn k-btn--ghost" type="submit">{{ translate('give_it_up') }}</button>
                    </form>
                </div>
            @empty
                <p>{{ translate('they_owe_nothing_back') }}</p>
            @endforelse
        </x-k.pane>
    </div>
@endsection
