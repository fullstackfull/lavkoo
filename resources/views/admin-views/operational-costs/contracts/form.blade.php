@extends('layouts.admin.app')

@use('App\Enums\OperationalCosts\CostClass')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Http\Controllers\Admin\OperationalCosts\Filters\SellerScope')

@section('title', $contract ? translate('edit_contract_draft') : translate('new_contract'))

@section('content')
    <x-k.area name="costs" script />
    @php
        $action = $contract ? route('admin.operational-costs.contracts.update', $contract->id) : route('admin.operational-costs.contracts.store');
        $expected = (array) old('expected_components', $contract?->settings['expected_components'] ?? []);
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="$contract ? translate('edit_contract_draft') : translate('new_contract')" :subtitle="translate('a_contract_starts_as_a_draft_with_no_price_in_it_note')"
            :back="$contract ? route('admin.operational-costs.contracts.show', $contract->id) : route('admin.operational-costs.contracts.index')" :back-label="translate('back')" />

        @include('admin-views.operational-costs.partials._module-state')

        @if ($errors->any())
            <div class="k-cost-word is-warning" role="alert"><x-k.icon name="alert" :size="18" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        <form method="POST" action="{{ $action }}" autocomplete="off" class="k-agreeing">
            @csrf
            <section class="k-parties" aria-label="{{ translate('who_the_contract_is_with') }}">
                <div class="k-parties__us k-night">
                    <img src="{{ getStorageImages(path: getWebConfig(name: 'company_web_logo'), type: 'own-logo') }}" alt="{{ getWebConfig(name: 'company_name') }}">
                    @unless ($contract)
                        <x-k.field :label="translate('seller_id_empty_for_the_platform')" for="seller_id" :hint="translate('seller_id_help')" :error="$errors->first('seller_id')">
                            <input class="k-input" type="number" min="0" step="1" id="seller_id" name="seller_id" value="{{ old('seller_id') }}">
                        </x-k.field>
                    @else
                        <p><span>{{ translate('books_of') }}</span> <b>{{ SellerScope::label($contract->seller_id) }}</b></p>
                    @endunless
                </div>
                <div class="k-parties__ring" aria-hidden="true"><x-k.scene name="rings_link" :height="92" /></div>
                <div class="k-parties__them">
                    <x-k.field :label="translate('Company_Name')" for="party_name" required :error="$errors->first('party_name')">
                        <input class="k-input k-parties__name" id="party_name" name="party_name" value="{{ old('party_name', $contract?->party_name ?? $asked['party_name'] ?? null) }}" maxlength="160" required>
                    </x-k.field>
                    <x-k.field :label="translate('kind_of_company')" for="party_type" required :error="$errors->first('party_type')">
                        <select class="k-select" id="party_type" name="party_type" required>
                            <option value="">{{ translate('choose') }}</option>
                            @foreach ($partyTypes as $partyType)
                                <option value="{{ $partyType }}" @selected(old('party_type', $contract?->party_type) === $partyType)>{{ CostLabels::of('party_type', $partyType) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('contract_reference')" for="reference" :error="$errors->first('reference')">
                        <input class="k-input" id="reference" name="reference" value="{{ old('reference', $contract?->reference) }}" maxlength="120">
                    </x-k.field>
                    <x-k.field class="is-wide" :label="translate('company_code')" for="provider_code" required :hint="translate('company_code_help')" :error="$errors->first('provider_code')">
                        <input class="k-input" id="provider_code" name="provider_code" value="{{ old('provider_code', $contract?->provider_code ?? $asked['provider_code'] ?? null) }}" maxlength="64" required list="provider-codes" dir="ltr">
                        <datalist id="provider-codes">
                            @foreach ($providerCodes as $providerCode)<option value="{{ $providerCode }}"></option>@endforeach
                        </datalist>
                    </x-k.field>
                </div>
            </section>

            <section class="k-lasting" aria-label="{{ translate('currency_and_validity') }}">
                <x-k.field :label="translate('valid_from')" for="effective_from" required :error="$errors->first('effective_from')">
                    <label class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('valid_from')])<input type="date" id="effective_from" name="effective_from" value="{{ old('effective_from', $contract?->effective_from->toDateString()) }}" required></label>
                </x-k.field>
                <i aria-hidden="true"></i>
                <x-k.field :label="translate('valid_to')" for="effective_to" :hint="translate('leave_empty_for_a_contract_with_no_end_date')" :error="$errors->first('effective_to')">
                    <label class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('valid_to')])<input type="date" id="effective_to" name="effective_to" value="{{ old('effective_to', $contract?->effective_to?->toDateString()) }}"></label>
                </x-k.field>
                <x-k.field class="k-lasting__in" :label="translate('Currency')" for="currency" required :hint="translate('contract_currency_help')" :error="$errors->first('currency')">
                    <input class="k-input" id="currency" name="currency" value="{{ old('currency', $contract?->currency) }}" maxlength="8" required list="currency-codes" dir="ltr">
                    <datalist id="currency-codes">
                        @foreach ($currencyCodes as $currencyCode)<option value="{{ $currencyCode }}"></option>@endforeach
                    </datalist>
                </x-k.field>
            </section>

            <section class="k-wished">
                <header>
                    <h2>{{ translate('what_the_contract_is_expected_to_price') }}</h2>
                    <p class="k-cost-help">{{ translate('expected_services_help') }}</p>
                </header>
                @foreach (CostClass::cases() as $class)
                    @php $inClass = array_filter($components, static fn ($costComponent): bool => $costComponent->costClass() === $class); @endphp
                    @continue($inClass === [])
                    <fieldset>
                        <legend>{{ translate($class->labelKey()) }}</legend>
                        <div>
                            @foreach ($inClass as $costComponent)
                                <label for="expected-{{ $costComponent->value }}"><input type="checkbox" id="expected-{{ $costComponent->value }}" name="expected_components[]" value="{{ $costComponent->value }}" @checked(in_array($costComponent->value, $expected, true))><i aria-hidden="true"><x-k.icon name="check" :size="12" /></i>{{ translate($costComponent->labelKey()) }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </section>

            <section class="k-agreeing__rest">
                <x-k.field :label="translate('reconciliation_tolerance_percent')" for="tolerance_percent" :hint="translate('reconciliation_tolerance_help') . ': ' . percentInFigures(figure: config('operational_costs.reconciliation.tolerance_percent'))" :error="$errors->first('tolerance_percent')">
                    <input class="k-input" type="number" min="0" max="999" step="any" id="tolerance_percent" name="tolerance_percent" value="{{ old('tolerance_percent', $contract?->settings['tolerance_percent'] ?? null) }}">
                </x-k.field>
                <x-k.field :label="translate('cubic_centimetres_that_weigh_a_kilogram')" for="volume_divisor" :hint="translate('volume_divisor_help')" :error="$errors->first('volume_divisor')">
                    <input class="k-input" type="number" min="0" step="any" id="volume_divisor" name="volume_divisor" value="{{ old('volume_divisor', $contract?->settings['volume_divisor'] ?? null) }}">
                </x-k.field>
                <x-k.field :label="translate('weight_is_rounded_up_to_kg')" for="weight_step_kg" :hint="translate('a_term_left_empty_is_not_known')" :error="$errors->first('weight_step_kg')">
                    <input class="k-input" type="number" min="0" step="any" id="weight_step_kg" name="weight_step_kg" value="{{ old('weight_step_kg', $contract?->settings['weight_step_kg'] ?? null) }}">
                </x-k.field>
                <x-k.field :label="translate('amount_is_rounded_up_to')" for="money_step" :hint="translate('a_term_left_empty_is_not_known')" :error="$errors->first('money_step')">
                    <input class="k-input" type="number" min="0" step="any" id="money_step" name="money_step" value="{{ old('money_step', $contract?->settings['money_step'] ?? null) }}">
                </x-k.field>
                <x-k.field :label="translate('tax_of_the_contract_percent')" for="tax_percent" :hint="translate('tax_of_the_contract_help')" :error="$errors->first('tax_percent')">
                    <input class="k-input" type="number" min="0" step="any" id="tax_percent" name="tax_percent" value="{{ old('tax_percent', $contract?->settings['tax_percent'] ?? null) }}">
                </x-k.field>
                <x-k.field :label="translate('days_the_company_promises')" for="delivery_days" :hint="translate('a_term_left_empty_is_not_known')" :error="$errors->first('delivery_days')">
                    <input class="k-input" type="number" min="0" step="1" id="delivery_days" name="delivery_days" value="{{ old('delivery_days', $contract?->settings['delivery_days'] ?? null) }}">
                </x-k.field>
                <x-k.field :label="translate('notes')" for="notes" :error="$errors->first('notes')">
                    <textarea class="k-input" id="notes" name="notes" rows="3" maxlength="2000">{{ old('notes', $contract?->notes) }}</textarea>
                </x-k.field>
            </section>

            <footer class="k-agreeing__do">
                <button class="k-btn k-btn--primary" type="submit">{{ $contract ? translate('save_draft') : translate('create_draft_contract') }}</button>
                <a class="k-btn k-btn--quiet" href="{{ $contract ? route('admin.operational-costs.contracts.show', $contract->id) : route('admin.operational-costs.contracts.index') }}">{{ translate('cancel') }}</a>
            </footer>
        </form>
    </div>
@endsection
