@extends('layouts.admin.app')

@use('App\Enums\Expenses\ExpenseCategory')
@use('App\Enums\Expenses\ExpenseDocument')
@use('App\Enums\Expenses\ExpenseNature')
@use('App\Models\ShopExpense')
@use('App\Services\OperationalCosts\Support\Money')
@use('App\Services\Storefront\StorefrontChoice')

@section('title', $expense ? translate('change_the_expense') : translate('add_an_expense'))

@section('content')
    <x-k.area name="expenses" script />
    @php
        // A figure is written as it was typed, without the zeros the shop keeps behind it.
        $plain = static fn (mixed $amount): string => $amount === null ? '' : (str_contains((string) $amount, '.') ? rtrim(rtrim((string) $amount, '0'), '.') : (string) $amount);
        $said = static function (string $field, mixed $otherwise = '') use ($expense): mixed {
            $kept = $expense?->{$field};

            return old($field, $kept instanceof BackedEnum ? $kept->value : ($kept instanceof DateTimeInterface ? $kept->format('Y-m-d') : ($kept ?? $otherwise)));
        };
        $figure = static fn (string $field): string => old($field, $plain($expense?->{$field}) === '0' && $field !== 'net' ? '' : $plain($expense?->{$field}));
        $country = $said('country', $countries[0] ?? '');
        $shares = old('shares', $expense?->shares->map(static fn ($share): array => ['kind' => $share->kind->value, 'country' => $share->country, 'target' => $share->target, 'percent' => $plain($share->percent), 'amount' => $share->percent === null ? $plain($share->amount) : ''])->all() ?? []);
        $shareKind = $shares[0]['kind'] ?? ($shareKinds[0]->value ?? '');
        $lines = old('lines', $expense?->lines->map(static fn ($line): array => ['description' => $line->description, 'quantity' => $plain($line->quantity), 'unit_price' => $plain($line->unit_price)])->all() ?? []);
        $day = static fn (string $name) => $said($name);
        $isMore = static fn (array $fields): bool => array_filter($fields, static fn (string $field): bool => filled($said($field))) !== [];
    @endphp
    <div class="content container-fluid k-exp">
        <x-k.page-header :title="$expense ? translate('change_the_expense') : translate('add_an_expense')" :subtitle="$expense ? $expense->name() : translate('add_an_expense_help')"
                         :back="$expense ? route('admin.odoo.expenses.show', $expense->id) : route('admin.odoo.expenses.index')" :back-label="translate('shop_expenses')" />

        @include('admin-views.odoo.expenses.partials._wrong')
        @if ($expense && in_array($expense->state->value, ['submitted', 'approved'], true))
            <x-k.word tone="warning">{{ translate('the_approval_falls_when_these_change') }}</x-k.word>
        @endif

        <form method="POST" action="{{ $expense ? route('admin.odoo.expenses.update', $expense->id) : route('admin.odoo.expenses.store') }}" enctype="multipart/form-data" autocomplete="off" class="k-exp-form" data-k-exp-form data-currencies="{{ json_encode($currencies) }}" data-decimals="{{ json_encode($decimals) }}" @if (getWebConfig(name: 'currency_symbol_position') === 'left') data-code-first @endif>
            @csrf
            @if ($expense)<input type="hidden" name="version" value="{{ $expense->version }}">@endif
            <div class="k-exp-form__sheet">
                <x-k.part :title="translate('the_paper')">
                    <div class="k-fields">
                        <x-k.field :label="translate('company')" for="country" required :error="$errors->first('country')">
                            <select class="k-select" id="country" name="country" required>@foreach ($countries as $one)<option value="{{ $one }}" @selected($country === $one)>{{ StorefrontChoice::nameOf(country: $one) }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('kind_of_paper')" for="document_type">
                            <select class="k-select" id="document_type" name="document_type">@foreach (ExpenseDocument::cases() as $type)<option value="{{ $type->value }}" @selected($said('document_type', 'bill') === $type->value)>{{ $type->label() }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('number_on_the_paper')" for="document_number"><input class="k-input" id="document_number" name="document_number" value="{{ $said('document_number') }}" maxlength="120" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('supplier')" for="supplier_id" :error="$errors->first('supplier_id')">
                            <select class="k-select" id="supplier_id" name="supplier_id"><option value="">{{ translate('not_in_the_list') }}</option>@foreach ($suppliers as $id => $name)<option value="{{ $id }}" @selected((int) $said('supplier_id', 0) === $id)>{{ $name }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('payee')" for="party_name" :hint="translate('payee_help')" :error="$errors->first('party_name')" data-k-exp-payee><input class="k-input" id="party_name" name="party_name" value="{{ $said('party_name') }}" maxlength="191"></x-k.field>
                        <x-k.field :label="translate('day_of_the_paper')" for="issued_on" required :error="$errors->first('issued_on')"><input class="k-input" type="date" id="issued_on" name="issued_on" value="{{ $said('issued_on', today()->toDateString()) }}" required></x-k.field>
                        <x-k.field :label="translate('due_on')" for="due_on" :error="$errors->first('due_on')"><input class="k-input" type="date" id="due_on" name="due_on" value="{{ $day('due_on') }}"></x-k.field>
                    </div>
                    <div class="k-fields">
                        <x-k.field :label="translate('expense_category')" for="category" required :error="$errors->first('category')">
                            <select class="k-select" id="category" name="category" required><option value="">{{ translate('choose') }}</option>@foreach (ExpenseCategory::cases() as $category)<option value="{{ $category->value }}" @selected($said('category') === $category->value)>{{ $category->label() }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('what_it_is_to_the_books')" for="nature" :help="translate('what_it_is_to_the_books_help')">
                            <select class="k-select" id="nature" name="nature">@foreach (ExpenseNature::cases() as $nature)<option value="{{ $nature->value }}" @selected($said('nature', 'running') === $nature->value)>{{ $nature->label() }}</option>@endforeach</select>
                        </x-k.field>
                        <x-k.field :label="translate('description')" for="description"><input class="k-input" id="description" name="description" value="{{ $said('description') }}" maxlength="500"></x-k.field>
                    </div>
                </x-k.part>

                <x-k.part :title="translate('the_amounts')" :lead="translate('the_amounts_help')">
                    <div class="k-fields k-exp-money">
                        <x-k.field :label="translate('Currency')" for="currency" :error="$errors->first('currency')"><input class="k-input" id="currency" name="currency" value="{{ $said('currency', $currencies[$country] ?? '') }}" maxlength="3" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('net_before_tax')" for="net" required :error="$errors->first('net')"><input class="k-input" id="net" name="net" inputmode="decimal" value="{{ $figure('net') }}" required dir="ltr"></x-k.field>
                        <x-k.field :label="translate('discount')" for="discount" :error="$errors->first('discount')"><input class="k-input" id="discount" name="discount" inputmode="decimal" value="{{ $figure('discount') }}" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('expense_tax_recoverable')" for="tax_recoverable" :help="translate('expense_tax_recoverable_help')" :error="$errors->first('tax_recoverable')"><input class="k-input" id="tax_recoverable" name="tax_recoverable" inputmode="decimal" value="{{ $figure('tax_recoverable') }}" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('expense_tax_not_recoverable')" for="tax_not_recoverable" :help="translate('expense_tax_not_recoverable_help')" :error="$errors->first('tax_not_recoverable')"><input class="k-input" id="tax_not_recoverable" name="tax_not_recoverable" inputmode="decimal" value="{{ $figure('tax_not_recoverable') }}" dir="ltr"></x-k.field>
                    </div>
                    <div class="k-fields" data-k-exp-rate>
                        <x-k.field :label="translate('rate_to_the_companys_currency')" for="rate" :hint="translate('rate_help')" :error="$errors->first('rate')"><input class="k-input" id="rate" name="rate" inputmode="decimal" value="{{ $expense?->rate_source === 'shop' ? '' : $figure('rate') }}" dir="ltr"></x-k.field>
                        <x-k.field :label="translate('where_the_rate_is_from')" for="rate_source"><input class="k-input" id="rate_source" name="rate_source" value="{{ $said('rate_source') === 'shop' ? '' : $said('rate_source') }}" maxlength="60"></x-k.field>
                        <x-k.field :label="translate('day_of_the_rate')" for="rate_on"><input class="k-input" type="date" id="rate_on" name="rate_on" value="{{ $day('rate_on') }}"></x-k.field>
                    </div>
                    <details class="k-exp-more" @if ($lines !== []) open @endif><summary>{{ translate('lines_of_the_paper') }}</summary>
                        <div class="k-exp-lines" data-k-exp-rows="lines">
                            @foreach ($lines === [] ? [[]] : array_values($lines) as $index => $line)
                                <div class="k-exp-line">
                                    <input class="k-input" name="lines[{{ $index }}][description]" value="{{ $line['description'] ?? '' }}" placeholder="{{ translate('description') }}" aria-label="{{ translate('description') }}">
                                    <input class="k-input" name="lines[{{ $index }}][quantity]" inputmode="decimal" value="{{ $line['quantity'] ?? '' }}" placeholder="{{ translate('quantity') }}" aria-label="{{ translate('quantity') }}" dir="ltr">
                                    <input class="k-input" name="lines[{{ $index }}][unit_price]" inputmode="decimal" value="{{ $line['unit_price'] ?? '' }}" placeholder="{{ translate('unit_price') }}" aria-label="{{ translate('unit_price') }}" dir="ltr">
                                </div>
                            @endforeach
                        </div>
                        <button type="button" class="k-btn k-btn--ghost" data-k-exp-add="lines"><x-k.icon name="plus" :size="15" />{{ translate('add_a_line') }}</button>
                    </details>
                </x-k.part>

                <x-k.part :title="translate('who_paid')">
                    <div class="k-exp-who">
                        <label><input type="radio" name="paid_by" value="{{ ShopExpense::PAID_BY_THE_COMPANY }}" @checked($said('paid_by', ShopExpense::PAID_BY_THE_COMPANY) === ShopExpense::PAID_BY_THE_COMPANY)><span><x-k.icon name="building" :size="18" />{{ translate('the_company_pays') }}</span></label>
                        <label><input type="radio" name="paid_by" value="{{ ShopExpense::PAID_BY_AN_EMPLOYEE }}" @checked($said('paid_by') === ShopExpense::PAID_BY_AN_EMPLOYEE)><span><x-k.icon name="user" :size="18" />{{ translate('an_employee_paid_and_is_repaid') }}</span></label>
                    </div>
                    <div class="k-fields">
                        <x-k.field :label="translate('employee')" for="employee_id" data-k-exp-employee :error="$errors->first('employee_id')"><select class="k-select" id="employee_id" name="employee_id"><option value="">{{ translate('choose') }}</option>@foreach ($employees as $id => $name)<option value="{{ $id }}" @selected((int) $said('employee_id', count($employees) === 1 ? $id : 0) === $id)>{{ $name }}</option>@endforeach</select></x-k.field>
                        <x-k.field :label="translate('paid_from')" for="payment_source"><input class="k-input" id="payment_source" name="payment_source" value="{{ $said('payment_source') }}" maxlength="60" placeholder="{{ translate('paid_from_like') }}"></x-k.field>
                    </div>
                </x-k.part>

                <x-k.part :title="translate('who_bears_it')" :lead="translate('who_bears_it_help')">
                    <div class="k-segments k-segments--fields k-exp-bears" role="radiogroup" data-k-segments aria-label="{{ translate('who_bears_it') }}" data-k-exp-bears>
                        @foreach ($shareKinds as $kind)
                            @continue($kind->value === 'shop' && count($companies) < 2)
                            <label for="k-bears-{{ $kind->value }}"><input class="visually-hidden" type="radio" id="k-bears-{{ $kind->value }}" form="k-of-no-form" name="k-bears" value="{{ $kind->value }}" @checked($shareKind === $kind->value)>{{ $kind->label() }}</label>
                        @endforeach
                    </div>
                    <div class="k-exp-lines k-exp-shares" data-k-exp-rows="shares">
                        @foreach ($shares === [] ? [[], []] : array_values($shares) as $index => $share)
                            <div class="k-exp-line">
                                <input type="hidden" name="shares[{{ $index }}][kind]" value="{{ $share['kind'] ?? $shareKind }}" data-k-exp-kind>
                                <select class="k-select" name="shares[{{ $index }}][country]" aria-label="{{ translate('company') }}" data-k-exp-shop><option value="">{{ translate('choose') }}</option>@foreach ($companies as $one)<option value="{{ $one }}" @selected(($share['country'] ?? '') === $one)>{{ StorefrontChoice::nameOf(country: $one) }}</option>@endforeach</select>
                                <input class="k-input" name="shares[{{ $index }}][target]" value="{{ $share['target'] ?? '' }}" maxlength="120" placeholder="{{ translate('its_name_or_number') }}" aria-label="{{ translate('its_name_or_number') }}" data-k-exp-target>
                                <span class="k-unit"><input class="k-input" name="shares[{{ $index }}][percent]" inputmode="decimal" value="{{ $share['percent'] ?? '' }}" aria-label="{{ translate('percent') }}" dir="ltr" data-k-exp-percent><span class="k-unit__of">%</span></span>
                                <input class="k-input" name="shares[{{ $index }}][amount]" inputmode="decimal" value="{{ $share['amount'] ?? '' }}" placeholder="{{ translate('or_an_amount') }}" aria-label="{{ translate('amount') }}" dir="ltr" data-k-exp-amount>
                            </div>
                        @endforeach
                    </div>
                    <button type="button" class="k-btn k-btn--ghost" data-k-exp-add="shares"><x-k.icon name="plus" :size="15" />{{ translate('add_a_part') }}</button>
                    @if (count($companies) > 1)<p class="k-note">{{ translate('a_part_of_another_company_waits_for_a_paper') }}</p>@endif
                </x-k.part>

                <x-k.part :title="translate('what_it_belongs_to')" :lead="translate('what_it_belongs_to_help')">
                    <div class="k-fields">
                        @foreach (['branch', 'channel', 'department', 'cost_centre', 'project', 'campaign'] as $name)
                            <x-k.field :label="translate('expense_field_' . $name)" :for="$name" :error="$errors->first($name)"><input class="k-input" id="{{ $name }}" name="{{ $name }}" value="{{ $said($name) }}" maxlength="60"></x-k.field>
                        @endforeach
                    </div>
                    <details class="k-exp-more" @if ($isMore(['order_id', 'shipment_reference', 'settlement_reference', 'cost_invoice_id', 'served_on', 'period_start', 'period_end', 'journal', 'account', 'note'])) open @endif><summary>{{ translate('references_period_and_accounts') }}</summary>
                        <div class="k-fields">
                            @foreach (['order_id', 'shipment_reference', 'settlement_reference', 'cost_invoice_id', 'journal', 'account'] as $name)
                                <x-k.field :label="translate('expense_field_' . $name)" :for="$name" :help="$name === 'cost_invoice_id' ? translate('expense_field_cost_invoice_id_help') : null" :error="$errors->first($name)"><input class="k-input" id="{{ $name }}" name="{{ $name }}" value="{{ $said($name) }}" maxlength="60" dir="ltr"></x-k.field>
                            @endforeach
                            @foreach (['served_on', 'period_start', 'period_end'] as $name)
                                <x-k.field :label="translate('expense_field_' . $name)" :for="$name" :error="$errors->first($name)"><input class="k-input" type="date" id="{{ $name }}" name="{{ $name }}" value="{{ $day($name) }}"></x-k.field>
                            @endforeach
                            <x-k.field :label="translate('note')" for="note"><input class="k-input" id="note" name="note" value="{{ $said('note') }}" maxlength="1000"></x-k.field>
                        </div>
                    </details>
                </x-k.part>
            </div>

            <aside class="k-exp-form__side">
                <section class="k-pane k-night k-exp-count" aria-live="polite">
                    <h2>{{ translate('what_will_be_written_down') }}</h2>
                    <p class="k-exp-count__sum"><b class="k-num" data-k-exp-total>—</b><span>{{ translate('total_of_the_paper') }}</span></p>
                    <dl><div><dt>{{ translate('of_it_a_cost') }}</dt><dd class="k-num" data-k-exp-cost>—</dd></div></dl>
                    <ol data-k-exp-parts data-rest="{{ translate('nobody_was_given_to_bear_it') }}"></ol>
                    <p class="is-too-much" data-k-exp-over hidden><x-k.icon name="alert" :size="15" />{{ translate('expense_the_parts_are_more_than_the_whole') }}</p>
                </section>
                <label class="k-exp-shot k-exp-shot--small" for="k-exp-paper" data-k-exp-shot>
                    <span class="k-exp-shot__ask"><x-k.icon name="upload" :size="24" /><b>{{ translate('the_paper') }}</b><small>{{ translate('a_picture_or_a_pdf') }}</small></span>
                    <img alt="{{ translate('the_paper') }}" hidden>
                    <span class="k-exp-shot__name" hidden><x-k.icon name="file-text" :size="20" /><bdi></bdi></span>
                    <input class="visually-hidden" type="file" id="k-exp-paper" name="papers[]" data-picture="expense_paper" accept="image/jpeg,image/png,image/webp,application/pdf" multiple>
                </label>
                <x-media-guide for="expense_paper" />
                <p class="k-exp-stays"><x-k.icon name="lock" :size="15" />{{ translate('papers_stay_in_the_shop') }}</p>
                <div class="k-exp-form__end">
                    @unless ($expense)<button class="k-btn k-btn--primary" type="submit" name="submit" value="1">{{ translate('save_and_hand_in') }}</button>@endunless
                    <button @class(['k-btn', 'k-btn--primary' => $expense]) type="submit">{{ $expense ? translate('save_changes') : translate('keep_as_a_draft') }}</button>
                </div>
            </aside>
        </form>
    </div>
@endsection
