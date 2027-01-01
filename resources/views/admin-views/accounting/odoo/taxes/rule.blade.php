@extends('layouts.admin.app')

@use('App\Services\Odoo\Taxes\TaxWords')

@section('title', translate('tax_rule'))

@use('App\Http\Controllers\Admin\Accounting\OdooTaxFigures')
@php
    $isOpen = $rule->approved_at === null;
    $examples = array_pad($rule->examples ?? [], max(4, count($rule->examples ?? []) + 1), []);
@endphp

@section('content')
    <x-k.area name="odoo-taxes" />
    <div class="content container-fluid">
        <x-k.page-header :title="$rule->title" :subtitle="$entity->legal_name . ' (' . $rule->country . ')'" :back="route('admin.accounting.odoo.taxes.index', ['entity' => $entity->id])" :back-label="translate('tax_file')" />
        @include('admin-views.accounting.odoo.taxes._menu')

        <section class="k-pane k-night k-stage k-tax k-tax--rule" aria-labelledby="k-tax-name">
            <div>
                <h2 id="k-tax-name">{{ TaxWords::say($rule->decides() ? 'tax_rule_decides' : ($rule->approved_at ? 'tax_rule_approved_and_off' : 'tax_state_' . $rule->state->value)) }}</h2>
                <div class="k-tax__figure">@if ($rule->rate !== null)<b class="k-num">{{ OdooTaxFigures::rate($rule->rate, $rule->method->value, $rule->rate_currency) }}</b>@endif<span>{{ TaxWords::say('tax_treatment_' . $rule->treatment->value) }}</span></div>
            </div>
            <div>
                @if ($missing !== [] && $isOpen)
                    <h2>{{ translate('tax_missing_before_approval') }}</h2>
                    <ul class="k-tax__missing">@foreach ($missing as $what)<li>{{ TaxWords::say($what) }}</li>@endforeach</ul>
                @else
                    <x-k.facts :items="[
                        [translate('tax_version'), $rule->version],
                        [translate('tax_lines_decided_by_it'), $decided],
                        [translate('tax_days'), OdooTaxFigures::days($rule)],
                    ]" />
                @endif
            </div>
            <x-k.steps :items="[translate('tax_step_written'), translate('tax_step_ready'), translate('tax_step_approved'), translate('tax_step_decides')]" :at="$rule->decides() ? 4 : ($isOpen ? ($missing === [] ? 2 : 1) : 3)" />
            <div class="k-tax__acts">
                @if ($isOpen)
                    <form method="POST" action="{{ route('admin.accounting.odoo.taxes.rule.approve', $rule->id) }}">@csrf <x-k.step-up id="tax-approve" /><button class="k-btn k-btn--primary" type="submit" @disabled($missing !== [])>{{ translate('approve') }}</button></form>
                @else
                    <form method="POST" action="{{ route('admin.accounting.odoo.taxes.rule.switch', $rule->id) }}">@csrf <input type="hidden" name="is_on" value="{{ $rule->is_on ? 0 : 1 }}"><x-k.step-up id="tax-turn" /><button class="k-btn k-btn--primary" type="submit">{{ translate($rule->is_on ? 'tax_turn_off' : 'tax_turn_on') }}</button></form>
                    <form method="POST" action="{{ route('admin.accounting.odoo.taxes.rule.revise', $rule->id) }}">@csrf <button class="k-btn k-btn--secondary" type="submit">{{ translate('tax_write_next_version') }}</button></form>
                    <form method="POST" action="{{ route('admin.accounting.odoo.taxes.rule.end', $rule->id) }}">@csrf <x-k.field :label="translate('tax_last_day')" for="end-day"><input class="form-control" type="date" id="end-day" name="ends_on" required value="{{ $rule->ends_on?->format('Y-m-d') }}"></x-k.field><button class="k-btn k-btn--secondary" type="submit">{{ translate('save') }}</button></form>
                @endif
            </div>
            @if ($versions->count() > 1)
                <nav class="k-tax__versions" aria-label="{{ translate('tax_every_version') }}">{{ translate('tax_every_version') }} @foreach ($versions as $version)<a href="{{ route('admin.accounting.odoo.taxes.rule', $version->id) }}" class="k-num" @if ($version->id === $rule->id) aria-current="page" @endif>{{ $version->version }}</a>@endforeach</nav>
            @endif
        </section>

        <x-k.bench class="k-bench--side-last">
            <div class="k-pane k-sheet">
                <form class="k-tax-form" method="POST" action="{{ route('admin.accounting.odoo.taxes.rule.save', $rule->id) }}">
                    @csrf
                    <fieldset @disabled(!$isOpen)>
                        <x-k.part :title="translate('tax_rule')">
                            @if (!$isOpen)<p>{{ translate('tax_rule_is_not_edited') }}</p>@endif
                            <div class="k-fields">
                                <x-k.field :label="translate('tax_rule_title')" for="title" required><input class="form-control" id="title" name="title" required maxlength="190" value="{{ old('title', $rule->title) }}"></x-k.field>
                                @include('admin-views.accounting.odoo.taxes._pick', ['name' => 'tax_kind', 'values' => array_column(\App\Enums\Odoo\TaxKind::cases(), 'value'), 'words' => 'tax_kind', 'now' => $rule->tax_kind->value])
                                @include('admin-views.accounting.odoo.taxes._pick', ['name' => 'direction', 'values' => array_column(\App\Enums\Odoo\TaxDirection::cases(), 'value'), 'words' => 'tax_direction', 'now' => $rule->direction->value])
                                @include('admin-views.accounting.odoo.taxes._pick', ['name' => 'treatment', 'values' => array_column(\App\Enums\Odoo\TaxTreatment::ofARule(), 'value'), 'words' => 'tax_treatment', 'now' => $rule->treatment->value])
                                @include('admin-views.accounting.odoo.taxes._pick', ['name' => 'worked_by', 'values' => array_column(\App\Enums\Odoo\TaxMethod::cases(), 'value'), 'words' => 'tax_method', 'now' => $rule->method->value])
                                <x-k.field :label="translate('tax_rate')" for="rate" :hint="translate('tax_rate_help')"><input class="form-control" dir="ltr" inputmode="decimal" id="rate" name="rate" value="{{ old('rate', $rule->rate === null ? '' : OdooTaxFigures::plain($rule->rate)) }}"></x-k.field>
                                <x-k.field :label="translate('tax_rate_currency')" for="in_currency"><input class="form-control" dir="ltr" maxlength="3" id="in_currency" name="in_currency" value="{{ old('in_currency', $rule->rate_currency) }}"></x-k.field>
                                @include('admin-views.accounting.odoo.taxes._pick', ['name' => 'rounding', 'values' => array_column(\App\Enums\Odoo\TaxRounding::cases(), 'value'), 'words' => 'tax_rounding', 'now' => $rule->rounding->value])
                                <x-k.field :label="translate('tax_sequence')" for="sequence" :hint="translate('tax_sequence_help')"><input class="form-control" type="number" min="0" max="999" id="sequence" name="sequence" required value="{{ old('sequence', $rule->sequence) }}"></x-k.field>
                                <x-k.field :label="translate('tax_deductible_percent')" for="deductible" :hint="translate('tax_deductible_percent_help')"><input class="form-control" dir="ltr" inputmode="decimal" id="deductible" name="deductible_percent" value="{{ old('deductible_percent', $rule->deductible_percent === null ? '' : OdooTaxFigures::plain($rule->deductible_percent)) }}"></x-k.field>
                                <x-k.field :label="translate('tax_correction_days')" for="correction"><input class="form-control" type="number" min="0" id="correction" name="correction_days" value="{{ old('correction_days', $rule->correction_days) }}"></x-k.field>
                            </div>
                            <label class="k-tax-form__tick"><input type="checkbox" class="form-check-input" name="enters_next_base" value="1" @checked($rule->enters_next_base)> {{ translate('tax_enters_next_base') }}</label>
                            <label class="k-tax-form__tick"><input type="checkbox" class="form-check-input" name="needs_registration" value="1" @checked($rule->needs_registration)> {{ translate('tax_needs_registration') }}</label>
                        </x-k.part>

                        <x-k.part :title="translate('tax_conditions')">
                            <p>{{ translate('tax_conditions_help') }}</p>
                            <div class="k-fields">
                                @foreach (\App\Services\Odoo\Taxes\Data\TaxQuestion::FACTS as $fact)
                                    <x-k.field :label="TaxWords::say('tax_fact_' . $fact)" :for="'fact-' . $fact"><input class="form-control" dir="ltr" id="fact-{{ $fact }}" name="conditions[{{ $fact }}]" value="{{ implode(', ', (array) ($rule->conditions[$fact] ?? [])) }}"></x-k.field>
                                @endforeach
                            </div>
                        </x-k.part>

                        <x-k.part :title="translate('tax_source')">
                            <div class="k-fields">
                                @include('admin-views.accounting.odoo.taxes._pick', ['name' => 'state', 'values' => array_column(\App\Enums\Odoo\TaxRuleState::cases(), 'value'), 'words' => 'tax_state', 'now' => $rule->state->value])
                                <x-k.field :label="translate('tax_source_title')" for="source_title"><input class="form-control" id="source_title" name="source_title" maxlength="190" value="{{ old('source_title', $rule->source_title) }}"></x-k.field>
                                <x-k.field :label="translate('tax_source_address')" for="source_url"><input class="form-control" type="url" dir="ltr" id="source_url" name="source_url" value="{{ old('source_url', $rule->source_url) }}"></x-k.field>
                                <x-k.field :label="translate('tax_source_article')" for="source_article"><input class="form-control" id="source_article" name="source_article" maxlength="190" value="{{ old('source_article', $rule->source_article) }}"></x-k.field>
                                <x-k.field :label="translate('tax_first_day')" for="begins_on"><input class="form-control" type="date" id="begins_on" name="begins_on" value="{{ old('begins_on', $rule->begins_on?->format('Y-m-d')) }}"></x-k.field>
                                <x-k.field :label="translate('tax_last_day')" for="ends_on"><input class="form-control" type="date" id="ends_on" name="ends_on" value="{{ old('ends_on', $rule->ends_on?->format('Y-m-d')) }}"></x-k.field>
                                <x-k.field :label="translate('tax_last_checked')" for="last_checked_on"><input class="form-control" type="date" id="last_checked_on" name="last_checked_on" value="{{ old('last_checked_on', $rule->last_checked_on?->format('Y-m-d')) }}"></x-k.field>
                                <x-k.field :label="translate('tax_checked_by')" for="checked_by" :hint="translate('tax_checked_by_help')"><input class="form-control" id="checked_by" name="checked_by" maxlength="190" value="{{ old('checked_by', $rule->checked_by) }}"></x-k.field>
                            </div>
                            @if ($rule->source_words)<p class="k-tax__note">{{ translate('tax_words_of_the_search') }} <span dir="ltr">{{ $rule->source_seen_on?->format('Y-m-d') }}</span>: <bdi>{{ $rule->source_words }}</bdi></p>@endif
                            <label class="k-tax-form__tick"><input type="checkbox" class="form-check-input" name="is_read" value="1" @checked($rule->source_reading === \App\Services\Odoo\Taxes\TaxProposals::READ)> {{ translate('tax_source_was_read') }}</label>
                            <x-k.field :label="translate('tax_reason')" for="because"><textarea class="form-control" id="because" name="because" rows="3" maxlength="2000">{{ old('because', $rule->reason) }}</textarea></x-k.field>
                        </x-k.part>

                        <x-k.part :title="translate('tax_examples')">
                            <p class="k-tax__note">{{ translate('tax_examples_help') }}</p>
                            <div class="k-table-wrap">
                                <table class="k-table k-table--folds">
                                    <thead><tr><th>{{ translate('tax_example_amount') }}</th><th>{{ translate('tax_example_inside') }}</th><th>{{ translate('tax_example_decimals') }}</th><th>{{ translate('tax_example_quantity') }}</th><th>{{ translate('tax_example_tax') }}</th></tr></thead>
                                    <tbody>
                                        @foreach ($examples as $place => $example)
                                            <tr>
                                                <td data-k-name="{{ translate('tax_example_amount') }}"><input class="form-control" dir="ltr" inputmode="decimal" name="examples[{{ $place }}][amount]" aria-label="{{ translate('tax_example_amount') }}" value="{{ $example['amount'] ?? '' }}"></td>
                                                <td data-k-name="{{ translate('tax_example_inside') }}"><input class="form-check-input" type="checkbox" name="examples[{{ $place }}][includes_tax]" aria-label="{{ translate('tax_example_inside') }}" value="1" @checked($example['includes_tax'] ?? false)></td>
                                                <td data-k-name="{{ translate('tax_example_decimals') }}"><input class="form-control" type="number" min="0" max="4" name="examples[{{ $place }}][decimals]" aria-label="{{ translate('tax_example_decimals') }}" value="{{ $example['decimals'] ?? 2 }}"></td>
                                                <td data-k-name="{{ translate('tax_example_quantity') }}"><input class="form-control" dir="ltr" name="examples[{{ $place }}][quantity]" aria-label="{{ translate('tax_example_quantity') }}" value="{{ $example['quantity'] ?? 1 }}"></td>
                                                <td data-k-name="{{ translate('tax_example_tax') }}"><input class="form-control" dir="ltr" inputmode="decimal" name="examples[{{ $place }}][tax]" aria-label="{{ translate('tax_example_tax') }}" value="{{ $example['tax'] ?? '' }}"></td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </x-k.part>
                        @if ($isOpen)<button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>@endif
                    </fieldset>
                </form>
            </div>
            <x-slot:side>
                <section class="k-pane k-tax-theirs" aria-labelledby="k-tax-theirs">
                    <h2 id="k-tax-theirs">{{ translate('tax_in_odoo') }}</h2>
                    <p>{{ translate('tax_in_odoo_help') }}</p>
                    <x-k.facts lines>
                        @foreach ($ties as $tie)
                            <div><dt><bdi>{{ $tie->odoo_tax_name }}</bdi> <small class="k-num">{{ $tie->odoo_tax_id }}</small>@if ($tie->odoo_fiscal_position_name) <small><bdi>{{ $tie->odoo_fiscal_position_name }}</bdi></small>@endif</dt>
                                <dd>@if (($tie->differences ?? []) === [])<x-k.badge tone="success">{{ translate('tax_tie_agrees') }}</x-k.badge>@else @foreach ($tie->differences as $difference)<x-k.badge tone="danger">{{ TaxWords::say('tax_differs_' . $difference) }}</x-k.badge> @endforeach @endif</dd></div>
                        @endforeach
                    </x-k.facts>
                    @forelse ($scopes as $scope)
                        <form method="POST" action="{{ route('admin.accounting.odoo.taxes.rule.tie', $rule->id) }}">
                            @csrf
                            <input type="hidden" name="scope" value="{{ $scope->id }}">
                            <div class="k-fields">
                                <x-k.field :label="translate('tax_number_in_odoo')" :for="'tax-' . $scope->id" required><input class="form-control" type="number" min="1" id="tax-{{ $scope->id }}" name="tax" required></x-k.field>
                                <x-k.field :label="translate('tax_position_in_odoo')" :for="'position-' . $scope->id"><input class="form-control" type="number" min="1" id="position-{{ $scope->id }}" name="position"></x-k.field>
                            </div>
                            <button class="k-btn k-btn--secondary" type="submit">{{ translate('tax_tie') }}</button>
                        </form>
                        @if ($mayHaveNoLine)
                            @php $hasNone = in_array($scope->id, $withoutALine, true); @endphp
                            <form method="POST" action="{{ route('admin.accounting.odoo.taxes.rule.no-line', $rule->id) }}">
                                @csrf
                                <input type="hidden" name="scope" value="{{ $scope->id }}">
                                <input type="hidden" name="has_none" value="{{ $hasNone ? 0 : 1 }}">
                                <h3>{{ TaxWords::say('tax_treatment_' . $rule->treatment->value) }}: {{ TaxWords::say($rule->direction->isInput() ? 'tax_direction_purchase' : 'tax_direction_sale') }} @if ($hasNone)<x-k.badge tone="success">{{ translate('tax_kind_has_no_line') }}</x-k.badge>@endif</h3>
                                <p>{{ translate('tax_kind_without_a_line_help') }}</p>
                                <button class="k-btn k-btn--secondary" type="submit">{{ translate($hasNone ? 'tax_kind_has_a_line_after_all' : 'tax_say_it_has_no_line') }}</button>
                            </form>
                        @endif
                    @empty
                        <p>{{ translate('tax_no_books_open') }}</p>
                    @endforelse
                </section>
            </x-slot:side>
        </x-k.bench>
    </div>
@endsection
