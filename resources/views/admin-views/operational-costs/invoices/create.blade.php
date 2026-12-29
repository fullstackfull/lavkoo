@extends('layouts.admin.app')

@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')

@section('title', translate('add_an_invoice'))

@section('content')
    <x-k.area name="costs" script />
    @php
        // The form request reads only the lines that say something, so those come back first and its messages stand at their place.
        $typedLines = array_values(array_filter((array) old('items', []), static fn ($line): bool => is_array($line) && array_filter(array_diff_key($line, ['cost_component' => true])) !== []));
        $rowCount = max(count($typedLines), $blankLines);
        $wrong = static fn (int $line, string $field): string => $errors->has("items.$line.$field") ? ' is-wrong' : '';
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('add_an_invoice')" :subtitle="translate('an_invoice_is_kept_as_received_note')" :back="route('admin.operational-costs.invoices.index')" :back-label="translate('invoices_and_reconciliation')" />

        @include('admin-views.operational-costs.partials._module-state')

        @if ($errors->any())
            <div class="k-cost-word is-warning" role="alert"><x-k.icon name="alert" :size="17" /><ul>
                @foreach ($errors->getMessages() as $field => $messages)
                    @foreach ($messages as $message)
                        <li>@if (preg_match('/^items\.(\d+)\./', $field, $place)){{ translate('line') }} {{ $place[1] + 1 }}: @endif{{ $message }}</li>
                    @endforeach
                @endforeach
            </ul></div>
        @endif

        <form method="POST" action="{{ route('admin.operational-costs.invoices.store') }}" autocomplete="off" class="k-copying" data-k-copying>
            @csrf
            <section class="k-sheetform" aria-label="{{ translate('the_invoice') }}">
                <header>
                    <div class="k-sheetform__from">
                        <x-k.field :label="translate('Company_Name')" for="party_name" required :error="$errors->first('party_name')">
                            <input class="k-input" id="party_name" name="party_name" value="{{ old('party_name') }}" maxlength="160" required>
                        </x-k.field>
                        <div class="k-sheetform__pair">
                            <x-k.field :label="translate('company_code')" for="provider_code" required :help="translate('company_code_help')" :error="$errors->first('provider_code')">
                                <input class="k-input" id="provider_code" name="provider_code" value="{{ old('provider_code') }}" maxlength="64" required dir="ltr">
                            </x-k.field>
                            <x-k.field :label="translate('kind_of_company')" for="party_type" required :error="$errors->first('party_type')">
                                <select class="k-select" id="party_type" name="party_type" required>
                                    <option value="">{{ translate('choose') }}</option>
                                    @foreach ($partyTypes as $partyType)
                                        <option value="{{ $partyType }}" @selected(old('party_type') === $partyType)>{{ CostLabels::of('party_type', $partyType) }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                        </div>
                    </div>
                    <div class="k-sheetform__which">
                        <x-k.field :label="translate('invoice_number')" for="invoice_number" required :error="$errors->first('invoice_number')">
                            <input class="k-input" id="invoice_number" name="invoice_number" value="{{ old('invoice_number') }}" maxlength="120" required>
                        </x-k.field>
                        <x-k.field :label="translate('Invoice_Date')" for="invoice_date" required :error="$errors->first('invoice_date')">
                            <label class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('Invoice_Date')])<input type="date" id="invoice_date" name="invoice_date" value="{{ old('invoice_date') }}" required></label>
                        </x-k.field>
                    </div>
                </header>

                <div class="k-sheetform__about">
                    <x-k.field :label="translate('invoice_kind')" for="kind" required :error="$errors->first('kind')">
                        <x-k.choose for="kind" look="words" :label="translate('invoice_kind')">
                            @foreach ($kinds as $kind)
                                <x-k.choice :value="$kind">{{ CostLabels::of('invoice_kind', $kind) }}</x-k.choice>
                            @endforeach
                        </x-k.choose>
                        <select class="k-select" id="kind" name="kind" required>
                            @foreach ($kinds as $kind)
                                <option value="{{ $kind }}" @selected(old('kind') === $kind)>{{ CostLabels::of('invoice_kind', $kind) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('period_start')" for="period_start" :error="$errors->first('period_start')">
                        <label class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('period_start')])<input type="date" id="period_start" name="period_start" value="{{ old('period_start') }}"></label>
                    </x-k.field>
                    <x-k.field :label="translate('period_end')" for="period_end" :error="$errors->first('period_end')">
                        <label class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('period_end')])<input type="date" id="period_end" name="period_end" value="{{ old('period_end') }}"></label>
                    </x-k.field>
                </div>

                <h2>{{ translate('invoice_lines') }}</h2>
                <table data-repeat="items" class="k-ruled">
                    <thead><tr><th>{{ translate('description') }}</th><th>{{ translate('cost_component') }}</th><th>{{ translate('quantity') }}</th><th>{{ translate('amount') }}</th></tr></thead>
                    <tbody>
                    @for ($index = 0; $index < $rowCount; $index++)
                        @php
                            $line = $typedLines[$index] ?? [];
                            $saysMore = array_filter(array_intersect_key($line, array_flip(['external_reference', 'service_date', 'product_id', 'variant_key', 'purchase_order_item_id'])));
                        @endphp
                        <tr>
                            <td data-k-name="{{ translate('description') }}"><input class="k-input{{ $wrong($index, 'description') }}" name="items[{{ $index }}][description]" maxlength="500" value="{{ $line['description'] ?? '' }}" aria-label="{{ translate('description') }}"></td>
                            <td data-k-name="{{ translate('cost_component') }}">
                                <select class="k-select{{ $wrong($index, 'cost_component') }}" name="items[{{ $index }}][cost_component]" aria-label="{{ translate('cost_component') }}">
                                    <option value="">{{ translate('choose') }}</option>
                                    @foreach ($components as $costComponent)
                                        <option value="{{ $costComponent->value }}" @selected(($line['cost_component'] ?? '') === $costComponent->value)>{{ translate($costComponent->labelKey()) }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td data-k-name="{{ translate('quantity') }}"><input class="k-input{{ $wrong($index, 'quantity') }}" type="number" min="0" step="any" name="items[{{ $index }}][quantity]" value="{{ $line['quantity'] ?? '' }}" aria-label="{{ translate('quantity') }}"></td>
                            <td data-k-name="{{ translate('amount') }}"><input class="k-input{{ $wrong($index, 'amount') }}" type="number" step="any" name="items[{{ $index }}][amount]" value="{{ $line['amount'] ?? '' }}" aria-label="{{ translate('amount') }}" data-k-line-amount></td>
                            <td class="k-ruled__more">
                                <details @if ($saysMore !== []) open @endif>
                                    <summary>{{ translate('more_about_this_line') }}</summary>
                                    <div>
                                        <label>{{ translate('line_reference') }}<input class="k-input{{ $wrong($index, 'external_reference') }}" name="items[{{ $index }}][external_reference]" maxlength="191" value="{{ $line['external_reference'] ?? '' }}" dir="ltr"></label>
                                        <div>{{ translate('service_date') }}<label class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('service_date')])<input type="date" name="items[{{ $index }}][service_date]" value="{{ $line['service_date'] ?? '' }}"></label></div>
                                        <label>{{ translate('product_id') }}<input class="k-input{{ $wrong($index, 'product_id') }}" type="number" min="1" step="1" name="items[{{ $index }}][product_id]" value="{{ $line['product_id'] ?? '' }}"></label>
                                        <label>{{ translate('variant_key') }}<input class="k-input{{ $wrong($index, 'variant_key') }}" name="items[{{ $index }}][variant_key]" maxlength="191" value="{{ $line['variant_key'] ?? '' }}"></label>
                                        <label>{{ translate('purchase_order_line') }}<input class="k-input{{ $wrong($index, 'purchase_order_item_id') }}" type="number" min="1" step="1" name="items[{{ $index }}][purchase_order_item_id]" value="{{ $line['purchase_order_item_id'] ?? '' }}"></label>
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @endfor
                    </tbody>
                </table>
                <button class="k-btn k-ruled__add" type="button" data-add-row="items"><x-k.icon name="plus" :size="16" />{{ translate('add_a_line') }}</button>
                <p class="k-sheetform__word" data-k-of-goods>{{ translate('a_purchase_line_is_goods_with_a_quantity_and_a_product_id') }} {{ translate('purchase_order_line_help') }}</p>

                <details class="k-pasting" @if (old('pasted_lines') || $errors->has('pasted_lines')) open @endif>
                    <summary><x-k.icon name="copy" :size="16" />{{ translate('paste_lines_from_a_spreadsheet') }}</summary>
                    <label for="pasted_lines">{{ translate('one_line_per_item') }}: <code dir="ltr">reference;date;component;amount;currency;quantity</code></label>
                    <textarea class="k-textarea" id="pasted_lines" name="pasted_lines" rows="6" dir="ltr" spellcheck="false">{{ old('pasted_lines') }}</textarea>
                    <p class="k-sheetform__word">{{ translate('pasted_lines_help') }}</p>
                </details>

                <div class="k-sheetform__sum">
                    <x-k.field :label="translate('Currency')" for="currency" required :error="$errors->first('currency')">
                        <input class="k-input" id="currency" name="currency" value="{{ old('currency') }}" maxlength="8" required dir="ltr">
                    </x-k.field>
                    <x-k.field :label="translate('subtotal')" for="subtotal" :error="$errors->first('subtotal')">
                        <input class="k-input" type="number" step="any" id="subtotal" name="subtotal" value="{{ old('subtotal') }}">
                    </x-k.field>
                    <x-k.field :label="translate('tax_total')" for="tax_total" :error="$errors->first('tax_total')">
                        <input class="k-input" type="number" step="any" id="tax_total" name="tax_total" value="{{ old('tax_total') }}">
                    </x-k.field>
                    <x-k.field class="is-total" :label="translate('total')" for="total" required :error="$errors->first('total')">
                        <input class="k-input" type="number" step="any" id="total" name="total" value="{{ old('total') }}" required>
                    </x-k.field>
                </div>
            </section>

            <aside class="k-copying__side">
                <section class="k-pane k-night k-addsup" data-k-adds-up hidden aria-live="polite">
                    <h2>{{ translate('does_it_add_up') }}</h2>
                    <dl>
                        <div><dt>{{ translate('invoice_lines') }}</dt><dd class="k-num" data-k-sum="lines">—</dd></div>
                        <div><dt>{{ translate('the_invoice') }}</dt><dd class="k-num" data-k-sum="says">—</dd></div>
                    </dl>
                    <div class="k-addsup__level" aria-hidden="true"><i></i></div>
                    <p data-k-sum="apart" hidden>{{ translate('still_to_be_found_between_them') }}: <b class="k-num"></b></p>
                    <p data-k-sum="level" hidden><x-k.icon name="check" :size="16" />{{ translate('the_typed_lines_and_the_invoice_agree') }}</p>
                    <small data-k-sum="pasted" hidden>{{ translate('pasted_lines_are_added_when_saved') }}</small>
                </section>
                <x-k.pane class="k-sheeted k-copying__ours" :title="translate('on_our_side')">
                    <x-k.field :label="translate('location_the_goods_arrived_at')" for="inventory_location_id" :hint="translate('a_purchase_invoice_needs_a_location')" :error="$errors->first('inventory_location_id')">
                        <select class="k-select" id="inventory_location_id" name="inventory_location_id">
                            <option value="">{{ translate('not_applicable') }}</option>
                            @foreach ($locations as $location)
                                <option value="{{ $location->id }}" @selected((int) old('inventory_location_id') === (int) $location->id)>{{ $location->name }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('seller_id_empty_for_the_platform')" for="seller_id" :error="$errors->first('seller_id')">
                        <input class="k-input" type="number" min="0" step="1" id="seller_id" name="seller_id" value="{{ old('seller_id') }}">
                    </x-k.field>
                    <x-k.field :label="translate('notes')" for="notes" :error="$errors->first('notes')">
                        <input class="k-input" id="notes" name="notes" value="{{ old('notes') }}" maxlength="2000">
                    </x-k.field>
                </x-k.pane>
                <div class="k-copying__end">
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('save_invoice') }}</button>
                    <a class="k-btn" href="{{ route('admin.operational-costs.invoices.index') }}">{{ translate('cancel') }}</a>
                </div>
            </aside>
        </form>
    </div>

    @include('admin-views.operational-costs.partials._add-row-script')
@endsection
