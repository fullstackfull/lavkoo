@extends('layouts.admin.app')

@use('App\Services\DirectSupply\Support\SupplyWords')

@section('title', translate('add_a_bill'))

@section('content')
    <x-k.area name="costs" script />
    @php
        $typed = array_values((array) old('items', []));
        $fields = ['description' => 500, 'sku' => 120, 'external_reference' => 191];
        $figures = ['quantity', 'unit_price', 'discount', 'amount', 'tax_amount'];
        $names = ['description' => translate('description'), 'sku' => translate('sku'), 'external_reference' => translate('number_of_the_request'), 'quantity' => translate('quantity'), 'unit_price' => translate('unit_price'), 'discount' => translate('discount'), 'amount' => translate('amount'), 'tax_amount' => translate('tax')];
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('add_a_bill')" :subtitle="translate('add_a_bill_help')" :back="route('admin.odoo.purchases.bills.index')" :back-label="translate('bills_of_suppliers')" />
        @include('admin-views.odoo.purchases._ways')

        <form method="POST" action="{{ route('admin.odoo.purchases.bills.store') }}" enctype="multipart/form-data" autocomplete="off" class="k-copying">
            @csrf
            <section class="k-sheetform" aria-label="{{ translate('bill_of_the_supplier') }}">
                <div class="k-fields">
                    <x-k.field :label="translate('what_it_is')" for="kind" required :error="$errors->first('kind')">
                        <select class="k-select" id="kind" name="kind" required>@foreach (['bill', 'credit_note'] as $kind)<option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ SupplyWords::of('supplier_' . $kind) }}</option>@endforeach</select>
                    </x-k.field>
                    @include('admin-views.odoo.purchases._supplier', ['isNeeded' => true])
                    <x-k.field :label="translate('invoice_number')" for="invoice_number" required :error="$errors->first('invoice_number')"><input class="k-input" id="invoice_number" name="invoice_number" maxlength="120" required value="{{ old('invoice_number') }}"></x-k.field>
                    @include('admin-views.odoo.purchases._day', ['name' => 'invoice_date', 'label' => translate('Invoice_Date'), 'isNeeded' => true])
                    @include('admin-views.odoo.purchases._day', ['name' => 'due_on', 'label' => translate('pay_until')])
                    <x-k.field :label="translate('Currency')" for="currency" required :error="$errors->first('currency')"><input class="k-input" id="currency" name="currency" maxlength="3" required value="{{ old('currency') }}" dir="ltr"></x-k.field>
                    @include('admin-views.odoo.purchases._company')
                    <x-k.field :label="translate('the_tax_of_this_bill')" for="tax_state" required :hint="translate('the_tax_of_this_bill_help')" :error="$errors->first('tax_state')">
                        <select class="k-select" id="tax_state" name="tax_state" required>@foreach ($taxStates as $taxState)<option value="{{ $taxState }}" @selected(old('tax_state') === $taxState)>{{ SupplyWords::of('bill_tax_' . $taxState) }}</option>@endforeach</select>
                    </x-k.field>
                    <x-k.field :label="translate('bill_it_puts_right')" for="corrects_invoice_id" :hint="translate('bill_it_puts_right_help')" :error="$errors->first('corrects_invoice_id')"><input class="k-input" type="number" min="1" step="1" id="corrects_invoice_id" name="corrects_invoice_id" value="{{ old('corrects_invoice_id', request()->integer('corrects') ?: '') }}"></x-k.field>
                </div>

                <x-k.field :label="translate('file_of_the_bill')" for="paper" :hint="translate('file_of_the_bill_help')" :error="$errors->first('paper')">
                    <input class="k-input" type="file" id="paper" name="paper" accept=".pdf,.jpg,.jpeg,.png,.csv" data-picture="supplier_bill">
                    <x-media-guide for="supplier_bill" />
                </x-k.field>

                <h2>{{ translate('invoice_lines') }}</h2>
                <table data-repeat="items" class="k-ruled k-ruled--bill">
                    <thead><tr><th>{{ translate('what_it_is') }}</th>@foreach ($names as $name)<th>{{ $name }}</th>@endforeach</tr></thead>
                    <tbody>
                    @for ($index = 0; $index < max(count($typed), $blankLines); $index++)
                        <tr>
                            <td data-k-name="{{ translate('what_it_is') }}"><select class="k-select" name="items[{{ $index }}][kind]" aria-label="{{ translate('what_it_is') }}">@foreach (['goods', 'shipping', 'fee'] as $kind)<option value="{{ $kind }}" @selected(($typed[$index]['kind'] ?? '') === $kind)>{{ SupplyWords::of('bill_line_' . $kind) }}</option>@endforeach</select></td>
                            @foreach ($fields as $field => $longest)
                                <td data-k-name="{{ $names[$field] }}"><input class="k-input" name="items[{{ $index }}][{{ $field }}]" maxlength="{{ $longest }}" value="{{ $typed[$index][$field] ?? '' }}" aria-label="{{ $names[$field] }}"></td>
                            @endforeach
                            @foreach ($figures as $field)
                                <td data-k-name="{{ $names[$field] }}"><input class="k-input" type="number" min="0" step="any" name="items[{{ $index }}][{{ $field }}]" value="{{ $typed[$index][$field] ?? '' }}" aria-label="{{ $names[$field] }}"></td>
                            @endforeach
                        </tr>
                    @endfor
                    </tbody>
                </table>
                <button class="k-btn k-ruled__add" type="button" data-add-row="items"><x-k.icon name="plus" :size="16" />{{ translate('add_a_line') }}</button>

                <details class="k-pasting" @if (old('pasted_lines')) open @endif>
                    <summary><x-k.icon name="copy" :size="16" />{{ translate('paste_lines_from_a_spreadsheet') }}</summary>
                    <label for="pasted_lines">{{ translate('first_row_names_the_columns') }}: <code dir="ltr">order;sku;description;kind;quantity;unit_price;discount;amount;tax</code></label>
                    <textarea class="k-textarea" id="pasted_lines" name="pasted_lines" rows="6" dir="ltr" spellcheck="false">{{ old('pasted_lines') }}</textarea>
                </details>

                <div class="k-sheetform__sum">
                    <x-k.field class="is-total" :label="translate('total')" for="total" :hint="translate('total_as_the_bill_writes_it')" :error="$errors->first('total')"><input class="k-input" type="number" min="0" step="any" id="total" name="total" value="{{ old('total') }}"></x-k.field>
                    <x-k.field :label="translate('note')" for="notes" :error="$errors->first('notes')"><input class="k-input" id="notes" name="notes" maxlength="2000" value="{{ old('notes') }}"></x-k.field>
                </div>
                <div class="k-row"><button class="k-btn k-btn--primary" type="submit">{{ translate('keep_the_bill') }}</button></div>
            </section>
        </form>
    </div>
    @include('admin-views.operational-costs.partials._add-row-script')
@endsection
