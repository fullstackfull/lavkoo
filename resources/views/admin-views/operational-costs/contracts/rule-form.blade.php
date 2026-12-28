@extends('layouts.admin.app')

@use('App\Enums\OperationalCosts\CalcMethod')
@use('App\Enums\OperationalCosts\CostClass')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')

@section('title', $rule ? translate('edit_price_rule') : translate('add_a_price_rule'))

@section('content')
    <x-k.area name="costs" script />
    @php
        $action = $rule
            ? route('admin.operational-costs.contracts.rules.update', [$contract->id, $rule->id])
            : route('admin.operational-costs.contracts.rules.store', $contract->id);
        $value = static fn (string $key) => old($key, $values[$key]);
        $selectedMethod = $value('calc_method');
        $selectedConditions = old('conditions', $values['conditions']);
        $methodGroup = static fn (array $methods): string => implode(' ', array_map(static fn (CalcMethod $method): string => $method->value, $methods));
        $isNarrowed = array_filter((array) $selectedConditions) !== [] || $errors->has('conditions.*');
        $words = [
            'upToKg' => translate('rule_up_to_kg'), 'upToM3' => translate('rule_up_to_m3'), 'kg' => translate('rule_kg'), 'm3' => translate('rule_m3'),
            'eachExtra' => translate('rule_beyond_the_last_step_each_extra'), 'beyond' => translate('rule_beyond_the_last_step') . ': ' . translate('rule_not_priced_so_the_cost_is_missing'),
            'least' => translate('rule_minimum_charge'), 'most' => translate('rule_maximum_charge'), 'place' => translate('rule_zone'),
            'unitsFromTo' => translate('rule_tier_of_units_from_to'), 'unitsFromOn' => translate('rule_tier_of_units_from_on'),
            'valueFromTo' => translate('rule_tier_of_value_from_to'), 'valueFromOn' => translate('rule_tier_of_value_from_on'),
        ];
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="$rule ? translate('edit_price_rule') : translate('add_a_price_rule')" :subtitle="CostLabels::filled(translate('no_figure_is_filled_in_for_you_note'), ['currency' => $contract->currency])"
            :back="route('admin.operational-costs.contracts.show', $contract->id)" :back-label="translate('back_to_the_contract')" />

        @include('admin-views.operational-costs.partials._module-state')

        @if ($errors->any())
            <div class="k-cost-word is-warning" role="alert"><x-k.icon name="alert" :size="18" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        <form method="POST" action="{{ $action }}" autocomplete="off" class="k-ruling" data-rule-form data-currency="{{ $contract->currency }}" data-words="{{ json_encode($words) }}">
            @csrf
            <div class="k-ruling__writes">
                <section class="k-ruling__first" aria-label="{{ translate('what_is_priced_and_how') }}">
                    <x-k.field :label="translate('service')" for="service_type" required :error="$errors->first('service_type')">
                        <select class="k-select" id="service_type" name="service_type" required>
                            <option value="">{{ translate('choose') }}</option>
                            @foreach (CostClass::cases() as $class)
                                @php $inClass = array_filter($components, static fn ($costComponent): bool => $costComponent->costClass() === $class); @endphp
                                @if ($inClass !== [])
                                    <optgroup label="{{ translate($class->labelKey()) }}">
                                        @foreach ($inClass as $costComponent)
                                            <option value="{{ $costComponent->value }}" @selected($value('service_type') === $costComponent->value)>{{ translate($costComponent->labelKey()) }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                        </select>
                    </x-k.field>
                    <x-k.field :label="translate('calculation_method')" for="calc_method" required :error="$errors->first('calc_method')">
                        <select class="k-select" id="calc_method" name="calc_method" required data-method-select>
                            <option value="">{{ translate('choose') }}</option>
                            @foreach ($methods as $method)
                                <option value="{{ $method->value }}" @selected($selectedMethod === $method->value)>{{ translate($method->labelKey()) }}</option>
                            @endforeach
                        </select>
                    </x-k.field>
                    <div class="k-ruling__help">
                        @foreach ($methods as $method)
                            <p data-method-help="{{ $method->value }}"><strong>{{ translate($method->labelKey()) }}:</strong> {{ CostLabels::of('calc_method_help', $method->value) }}</p>
                        @endforeach
                    </div>
                </section>

                <section class="k-ruling__figures" data-k-figures aria-label="{{ translate('the_figures') }}">
                    <div class="k-ruling__sums">
                        <div data-methods="{{ $methodGroup([CalcMethod::Percent, CalcMethod::PercentPlusFixed]) }}">
                            <x-k.field :label="translate('rule_percentage')" for="percent" :error="$errors->first('percent')">
                                <span class="k-figure"><input type="number" min="0" max="100" step="any" id="percent" name="percent" value="{{ $value('percent') }}"><i aria-hidden="true">%</i></span>
                            </x-k.field>
                        </div>
                        <div data-methods="{{ $methodGroup([CalcMethod::Fixed, CalcMethod::PerUnit, CalcMethod::PerShipment, CalcMethod::PerOrder, CalcMethod::PerDay, CalcMethod::PercentPlusFixed]) }}">
                            <x-k.field :label="translate('rule_amount')" for="amount" :error="$errors->first('amount')">
                                <span class="k-figure"><input type="number" min="0" step="any" id="amount" name="amount" value="{{ $value('amount') }}"><i>{{ $contract->currency }}</i></span>
                            </x-k.field>
                        </div>
                        <div data-methods="{{ $methodGroup([CalcMethod::PerDay]) }}">
                            <x-k.field :label="translate('rule_multiplied_by')" for="multiply_by" :error="$errors->first('multiply_by')">
                                <select class="k-select" id="multiply_by" name="multiply_by">
                                    @foreach (CostLabels::values('multiply_by') as $multiplier)
                                        <option value="{{ $multiplier }}" @selected($value('multiply_by') === $multiplier)>{{ CostLabels::of('multiply_by', $multiplier) }}</option>
                                    @endforeach
                                </select>
                            </x-k.field>
                        </div>
                        <div class="is-small" data-methods="{{ $methodGroup([CalcMethod::Percent, CalcMethod::PercentPlusFixed]) }}">
                            <x-k.field :label="translate('rule_minimum_charge')" for="min" :error="$errors->first('min')">
                                <span class="k-figure"><input type="number" min="0" step="any" id="min" name="min" value="{{ $value('min') }}"><i>{{ $contract->currency }}</i></span>
                            </x-k.field>
                        </div>
                        <div class="is-small" data-methods="{{ $methodGroup([CalcMethod::Percent, CalcMethod::PercentPlusFixed]) }}">
                            <x-k.field :label="translate('rule_maximum_charge')" for="max" :error="$errors->first('max')">
                                <span class="k-figure"><input type="number" min="0" step="any" id="max" name="max" value="{{ $value('max') }}"><i>{{ $contract->currency }}</i></span>
                            </x-k.field>
                        </div>
                    </div>

                    @foreach ([
                        ['field' => 'weight_steps', 'method' => CalcMethod::ByWeight, 'limit' => translate('rule_up_to_kg'), 'extra' => 'extra_per_kg', 'step' => 'extra_step_kg', 'unit' => translate('rule_kg')],
                        ['field' => 'volume_steps', 'method' => CalcMethod::ByVolume, 'limit' => translate('rule_up_to_m3'), 'extra' => 'extra_per_m3', 'step' => 'extra_step_m3', 'unit' => translate('rule_m3')],
                    ] as $group)
                        <div class="k-ruling__rows" data-methods="{{ $group['method']->value }}">
                            <h3>{{ translate($group['method']->labelKey()) }}</h3>
                            <div class="table-responsive"><table class="k-rungs k-rungs--2" data-repeat="{{ $group['field'] }}">
                                <thead><tr><th>{{ $group['limit'] }}</th><th>{{ translate('rule_charge') }} ({{ $contract->currency }})</th></tr></thead>
                                <tbody>
                                @foreach ($value($group['field']) as $index => $row)
                                    <tr>
                                        <td><input class="k-input" type="number" min="0" step="any" name="{{ $group['field'] }}[{{ $index }}][limit]" value="{{ $row['limit'] ?? '' }}" aria-label="{{ $group['limit'] }}"></td>
                                        <td><input class="k-input" type="number" min="0" step="any" name="{{ $group['field'] }}[{{ $index }}][amount]" value="{{ $row['amount'] ?? '' }}" aria-label="{{ translate('rule_charge') }}"></td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table></div>
                            <button class="k-btn k-btn--quiet" type="button" data-add-row="{{ $group['field'] }}"><x-k.icon name="plus" :size="15" />{{ translate('add_a_row') }}</button>
                            <div class="k-ruling__beyond">
                                <x-k.field :label="translate('rule_extra_charge_per_step') . ' (' . $contract->currency . ')'" for="{{ $group['extra'] }}" :error="$errors->first($group['extra'])">
                                    <input class="k-input" type="number" min="0" step="any" id="{{ $group['extra'] }}" name="{{ $group['extra'] }}" value="{{ $value($group['extra']) }}">
                                </x-k.field>
                                <x-k.field :label="translate('rule_extra_step_size') . ' (' . $group['unit'] . ')'" for="{{ $group['step'] }}" :error="$errors->first($group['step'])">
                                    <input class="k-input" type="number" min="0" step="any" id="{{ $group['step'] }}" name="{{ $group['step'] }}" value="{{ $value($group['step']) }}">
                                </x-k.field>
                                <p class="k-cost-help">{{ translate('rule_extra_charge_help') }}</p>
                            </div>
                        </div>
                    @endforeach

                    <div class="k-ruling__rows" data-methods="{{ CalcMethod::ByZone->value }}">
                        <h3>{{ translate(CalcMethod::ByZone->labelKey()) }}</h3>
                        <div class="table-responsive"><table class="k-rungs k-rungs--places" data-repeat="zones">
                            <thead><tr><th>{{ translate('rule_zone') }}</th><th>{{ translate('rule_cities') }}</th><th>{{ translate('rule_countries') }}</th><th>{{ translate('rule_charge') }} ({{ $contract->currency }})</th></tr></thead>
                            <tbody>
                            @foreach ($value('zones') as $index => $row)
                                <tr>
                                    <td data-k-name="{{ translate('rule_zone') }}"><input class="k-input" name="zones[{{ $index }}][name]" maxlength="120" value="{{ $row['name'] ?? '' }}" aria-label="{{ translate('rule_zone') }}"></td>
                                    <td data-k-name="{{ translate('rule_cities') }}"><input class="k-input" name="zones[{{ $index }}][cities]" value="{{ $row['cities'] ?? '' }}" aria-label="{{ translate('rule_cities') }}"></td>
                                    <td data-k-name="{{ translate('rule_countries') }}"><input class="k-input" name="zones[{{ $index }}][countries]" value="{{ $row['countries'] ?? '' }}" aria-label="{{ translate('rule_countries') }}" dir="ltr"></td>
                                    <td data-k-name="{{ translate('rule_charge') }}"><input class="k-input" type="number" min="0" step="any" name="zones[{{ $index }}][amount]" value="{{ $row['amount'] ?? '' }}" aria-label="{{ translate('rule_charge') }}"></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table></div>
                        <button class="k-btn k-btn--quiet" type="button" data-add-row="zones"><x-k.icon name="plus" :size="15" />{{ translate('add_a_row') }}</button>
                        <p class="k-cost-help">{{ translate('rule_zone_help') }}</p>
                    </div>

                    <div class="k-ruling__rows" data-methods="{{ CalcMethod::TieredQuantity->value }}">
                        <h3>{{ translate(CalcMethod::TieredQuantity->labelKey()) }}</h3>
                        <div class="table-responsive"><table class="k-rungs k-rungs--units" data-repeat="quantity_tiers">
                            <thead><tr><th>{{ translate('rule_from_units') }}</th><th>{{ translate('rule_to_units') }}</th><th>{{ translate('rule_charge') }} ({{ $contract->currency }})</th><th>{{ translate('rule_how_charged') }}</th></tr></thead>
                            <tbody>
                            @foreach ($value('quantity_tiers') as $index => $row)
                                <tr>
                                    <td data-k-name="{{ translate('rule_from_units') }}"><input class="k-input" type="number" min="0" step="any" name="quantity_tiers[{{ $index }}][from]" value="{{ $row['from'] ?? '' }}" aria-label="{{ translate('rule_from_units') }}"></td>
                                    <td data-k-name="{{ translate('rule_to_units') }}"><input class="k-input" type="number" min="0" step="any" name="quantity_tiers[{{ $index }}][to]" value="{{ $row['to'] ?? '' }}" aria-label="{{ translate('rule_to_units') }}"></td>
                                    <td data-k-name="{{ translate('rule_charge') }}"><input class="k-input" type="number" min="0" step="any" name="quantity_tiers[{{ $index }}][amount]" value="{{ $row['amount'] ?? '' }}" aria-label="{{ translate('rule_charge') }}"></td>
                                    <td data-k-name="{{ translate('rule_how_charged') }}">
                                        <select class="k-select" name="quantity_tiers[{{ $index }}][mode]" aria-label="{{ translate('rule_how_charged') }}">
                                            @foreach (CostLabels::values('tier_mode') as $mode)
                                                <option value="{{ $mode }}" @selected(($row['mode'] ?? 'flat') === $mode)>{{ CostLabels::of('tier_mode', $mode) }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table></div>
                        <button class="k-btn k-btn--quiet" type="button" data-add-row="quantity_tiers"><x-k.icon name="plus" :size="15" />{{ translate('add_a_row') }}</button>
                        <p class="k-cost-help">{{ translate('rule_tier_help') }}</p>
                    </div>

                    <div class="k-ruling__rows" data-methods="{{ CalcMethod::TieredValue->value }}">
                        <h3>{{ translate(CalcMethod::TieredValue->labelKey()) }}</h3>
                        <div class="table-responsive"><table class="k-rungs" data-repeat="value_tiers">
                            <thead><tr><th>{{ translate('rule_from_value') }}</th><th>{{ translate('rule_to_value') }}</th><th>{{ translate('rule_charge') }} ({{ $contract->currency }})</th><th>{{ translate('rule_percentage') }}</th></tr></thead>
                            <tbody>
                            @foreach ($value('value_tiers') as $index => $row)
                                <tr>
                                    <td data-k-name="{{ translate('rule_from_value') }}"><input class="k-input" type="number" min="0" step="any" name="value_tiers[{{ $index }}][from]" value="{{ $row['from'] ?? '' }}" aria-label="{{ translate('rule_from_value') }}"></td>
                                    <td data-k-name="{{ translate('rule_to_value') }}"><input class="k-input" type="number" min="0" step="any" name="value_tiers[{{ $index }}][to]" value="{{ $row['to'] ?? '' }}" aria-label="{{ translate('rule_to_value') }}"></td>
                                    <td data-k-name="{{ translate('rule_charge') }}"><input class="k-input" type="number" min="0" step="any" name="value_tiers[{{ $index }}][amount]" value="{{ $row['amount'] ?? '' }}" aria-label="{{ translate('rule_charge') }}"></td>
                                    <td data-k-name="{{ translate('rule_percentage') }}"><input class="k-input" type="number" min="0" max="100" step="any" name="value_tiers[{{ $index }}][percent]" value="{{ $row['percent'] ?? '' }}" aria-label="{{ translate('rule_percentage') }}"></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table></div>
                        <button class="k-btn k-btn--quiet" type="button" data-add-row="value_tiers"><x-k.icon name="plus" :size="15" />{{ translate('add_a_row') }}</button>
                        <p class="k-cost-help">{{ translate('rule_value_tier_help') }}</p>
                    </div>
                </section>

                <details class="k-ruling__when" @if ($isNarrowed) open @endif>
                    <summary><span><b>{{ translate('conditions') }}</b><small>{{ translate('rule_conditions_help') }}</small></span></summary>
                    <div>
                        @foreach (['countries', 'cities', 'payment_methods', 'service_levels'] as $field)
                            <x-k.field :label="CostLabels::of('condition', $field)" for="conditions-{{ $field }}" :error="$errors->first('conditions.' . $field)">
                                <input class="k-input" id="conditions-{{ $field }}" name="conditions[{{ $field }}]" value="{{ $selectedConditions[$field] ?? '' }}" data-k-condition="{{ CostLabels::of('condition', $field) }}">
                            </x-k.field>
                        @endforeach
                        @foreach (['min_weight_kg', 'max_weight_kg', 'min_value', 'max_value'] as $field)
                            <x-k.field class="is-short" :label="CostLabels::of('condition', $field)" for="conditions-{{ $field }}" :error="$errors->first('conditions.' . $field)">
                                <input class="k-input" type="number" min="0" step="any" id="conditions-{{ $field }}" name="conditions[{{ $field }}]" value="{{ $selectedConditions[$field] ?? '' }}" data-k-condition="{{ CostLabels::of('condition', $field) }}">
                            </x-k.field>
                        @endforeach
                        <fieldset data-k-channels="{{ translate('condition_sales_channels') }}">
                            <legend>{{ translate('condition_sales_channels') }}</legend>
                            <div>
                                @foreach ($channels as $channel)
                                    <label for="conditions-channel-{{ $channel->value }}"><input type="checkbox" id="conditions-channel-{{ $channel->value }}" name="conditions[sales_channels][]" value="{{ $channel->value }}" @checked(in_array($channel->value, (array) ($selectedConditions['sales_channels'] ?? []), true))><i aria-hidden="true"><x-k.icon name="check" :size="12" /></i>{{ translate($channel->labelKey()) }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                    </div>
                </details>

                <section class="k-ruling__last" aria-label="{{ translate('when_the_rule_applies') }}">
                    <x-k.field :label="translate('valid_from')" for="valid_from" :error="$errors->first('valid_from')">
                        <label class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('valid_from')])<input type="date" id="valid_from" name="valid_from" value="{{ $value('valid_from') }}"></label>
                    </x-k.field>
                    <x-k.field :label="translate('valid_to')" for="valid_to" :error="$errors->first('valid_to')">
                        <label class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('valid_to')])<input type="date" id="valid_to" name="valid_to" value="{{ $value('valid_to') }}"></label>
                    </x-k.field>
                    <x-k.field :label="translate('priority')" for="priority" :help="translate('rule_priority_help')" :error="$errors->first('priority')">
                        <input class="k-input" type="number" min="0" max="65535" step="1" id="priority" name="priority" value="{{ $value('priority') }}">
                    </x-k.field>
                    <x-k.field class="is-wide" :label="translate('label')" for="label" :error="$errors->first('label')">
                        <input class="k-input" id="label" name="label" maxlength="160" value="{{ $value('label') }}">
                    </x-k.field>
                </section>
            </div>

            <aside class="k-ruling__side">
                <article class="k-ruling__reads" data-k-reads hidden aria-live="polite">
                    <header><p><bdi>{{ $contract->party_name }}</bdi> <span>v{{ $contract->version }}</span></p><small>{{ translate('how_the_rule_will_read') }}</small></header>
                    <h2 data-k-reads-what data-nothing="{{ translate('choose_the_service') }}"></h2>
                    <p class="k-ruling__name" data-k-reads-name hidden></p>
                    <div data-k-reads-price data-nothing="{{ translate('choose_how_it_is_charged') }}"></div>
                    <ul class="k-rule-when" data-k-reads-when data-always="{{ translate('applies_to_every_service_of_this_kind') }}"></ul>
                    <p class="k-ruling__out" data-k-reads-out hidden>{{ translate('inactive') }}</p>
                </article>
                <div class="k-ruling__do">
                    <input type="hidden" name="is_active" value="0">
                    <label class="k-ruling__active" for="is_active"><span>{{ translate('rule_is_active') }}</span><span class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1" @checked((bool) $value('is_active'))></span></label>
                    <button class="k-btn k-btn--primary" type="submit">{{ $rule ? translate('save_the_price_rule') : translate('add_the_price_rule_to_the_contract') }}</button>
                    <a class="k-btn k-btn--quiet" href="{{ route('admin.operational-costs.contracts.show', $contract->id) }}">{{ translate('cancel') }}</a>
                </div>
            </aside>
        </form>
    </div>

    @include('admin-views.operational-costs.partials._add-row-script')
@endsection
