@extends('layouts.admin.app')

@use('App\Enums\OperationalCosts\CostState')
@use('App\Http\Controllers\Admin\OperationalCosts\CostFormat')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Http\Controllers\Admin\OperationalCosts\CostWorking')
@use('App\Http\Controllers\Admin\OperationalCosts\EntryActions')
@use('App\Services\OperationalCosts\Support\Money')

@section('title', translate('cost_entry') . ' #' . $entry->id)

@section('content')
    <x-k.area name="costs" script />
    @php
        $costComponent = $entry->component();
        $drill = $entry->external_order_mapping_id !== null ? ['channel_order', $entry->external_order_mapping_id] : ($entry->order_id !== null ? ['order', $entry->order_id] : null);
        $moment = static fn ($at): string => $at ? dateForItsReaders($at, 'j M Y, g:i A') : CostFormat::DASH;
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="translate('cost_entry') . ' #' . $entry->id" :subtitle="CostLabels::listed([$costComponent ? translate($costComponent->labelKey()) : $entry->cost_component, dateForItsReaders($entry->period_date, 'j M Y')])" :back="route('admin.operational-costs.entries.index')" :back-label="translate('cost_entries')">
            <x-slot:actions>
                @if ($drill)
                    <a class="k-btn" href="{{ route('admin.operational-costs.profit.order', ['type' => $drill[0], 'id' => $drill[1]]) }}"><x-k.icon name="receipt" :size="16" />{{ translate('profit_of_this_sale') }}</a>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.operational-costs.partials._module-state')

        @unless ($entry->is_effective)
            <p class="k-cost-word" role="note"><x-k.icon name="repeat" :size="17" /><span>{{ translate('this_entry_was_replaced_by') }}
                @if ($entry->superseded_by_id)<a href="{{ route('admin.operational-costs.entries.show', $entry->superseded_by_id) }}">#{{ $entry->superseded_by_id }}</a>@endif.
                {{ translate('replaced_entries_stay_in_the_history_and_count_for_nothing') }}</span></p>
        @endunless

        <div class="k-voucher-desk">
            <section @class(['k-voucher', 'is-replaced' => ! $entry->is_effective]) aria-label="{{ translate('the_cost') }}">
                <header>
                    <p>{{ $costComponent ? translate($costComponent->labelKey()) : $entry->cost_component }}<small>{{ $costComponent ? translate($costComponent->costClass()->labelKey()) : $entry->cost_class }}</small></p>
                    <span class="k-voucher__stamp is-{{ $entry->state->value }}">{{ translate($entry->state->labelKey()) }}</span>
                </header>
                <div class="k-voucher__sum">
                    @include('admin-views.operational-costs.partials._entry-amount', ['entry' => $entry])
                    @if ($entry->quantity !== null)<small>{{ translate('quantity') }}: <span class="k-num">{{ CostFormat::figure($entry->quantity) }}</span>@if ($entry->unit_amount !== null) × <span class="k-num">{{ CostFormat::amount($entry->unit_amount, $entry->currency) }}</span>@endif</small>@endif
                    @if ($entry->base_amount !== null)<small>{{ translate('base_amount') }}: <span class="k-num">{{ CostFormat::amount($entry->base_amount, $entry->base_currency) }}</span>@if ($entry->fx_rate) <span>{{ translate('rate') }}: <span class="k-num">{{ CostFormat::figure($entry->fx_rate) }}</span></span>@endif</small>@endif
                </div>
                <div class="k-voucher__facts">
                    <dl>
                        <div><dt>{{ translate('subject') }}</dt><dd>{{ CostLabels::of('entry_subject', $entry->subject_type) }} #{{ $entry->subject_id }}</dd></div>
                        @if ($entry->external_reference)<div><dt>{{ translate('reference') }}</dt><dd><bdi>{{ $entry->external_reference }}</bdi></dd></div>@endif
                        @if ($entry->sales_channel)<div><dt>{{ translate('sales_channel') }}</dt><dd>{{ CostLabels::channel($entry->sales_channel) }}@if ($account)<small><bdi>{{ $account }}</bdi></small>@endif</dd></div>@endif
                        <div><dt>{{ translate('books_of') }}</dt><dd>@include('admin-views.operational-costs.partials._seller', ['seller' => $entry->seller_id])</dd></div>
                        @if ($entry->occurred_at)<div><dt>{{ translate('occurred') }}</dt><dd>{{ $moment($entry->occurred_at) }}</dd></div>@endif
                        <div><dt>{{ translate('recorded') }}</dt><dd>{{ $moment($entry->created_at) }}</dd></div>
                        <div><dt>{{ translate('approved') }}</dt><dd>{{ $entry->approved_at ? $moment($entry->approved_at) : translate('not_yet') }}@if ($entry->approved_at)<small><bdi>{{ $approver ?? '#' . $entry->approved_by }}</bdi></small>@endif</dd></div>
                        <div><dt>{{ translate('allocation') }}</dt><dd>{{ CostLabels::of('allocation_status', $entry->allocation_status) }}</dd></div>
                        @if ($entry->missing_reason)<div><dt>{{ translate('missing_reason') }}</dt><dd>{{ CostLabels::of('missing_reason', $entry->missing_reason) }}</dd></div>@endif
                        @if ($entry->note)<div class="is-wide"><dt>{{ translate('note') }}</dt><dd><bdi>{{ CostLabels::noteSaid($entry->note) }}</bdi></dd></div>@endif
                    </dl>
                </div>
                <details class="k-voucher__identity"><summary>{{ translate('identity') }}<x-k.icon name="chevron-down" :size="15" /></summary><code dir="ltr">{{ $entry->dedupe_key }}</code></details>
            </section>

            <div class="k-voucher-side">
                <x-k.pane class="k-sheeted k-came" :title="translate('cost_came_from')">
                    <ol>
                        <li @class(['is-none' => ! $entry->provider])><x-k.icon name="truck" :size="17" /><div><small>{{ translate('provider') }}</small><b>{{ $entry->provider ? CostLabels::provider($entry->provider) : translate('no_company_is_named') }}</b></div></li>
                        <li @class(['is-none' => ! $contract])><x-k.icon name="file-text" :size="17" /><div><small>{{ translate('contract') }}</small>
                            @if ($contract)
                                <a href="{{ route('admin.operational-costs.contracts.show', $contract->id) }}"><bdi>{{ $contract->party_name }} v{{ $entry->contract_version }}</bdi></a>
                                @if ($entry->rule_id)<span>{{ translate('rule') }} #{{ $entry->rule_id }}</span>@endif
                            @else
                                <b>{{ translate('not_from_a_contract') }}</b>
                            @endif
                        </div></li>
                        @if ($invoiceId)
                            <li><x-k.icon name="receipt" :size="17" /><div><small>{{ translate('invoice') }}</small><a href="{{ route('admin.operational-costs.invoices.show', $invoiceId) }}">#{{ $invoiceId }}</a></div></li>
                        @endif
                        <li class="is-here"><x-k.icon name="bookmark" :size="17" /><div><small>{{ translate('source') }}</small><b>{{ CostLabels::of('entry_source', $entry->source) }}</b></div></li>
                    </ol>
                </x-k.pane>

                <x-k.pane class="k-sheeted k-entry-acts" :title="translate('what_can_be_done')">
                    @if ($entry->approved_at || $entry->state === CostState::Reconciled)
                        <p class="k-cost-help" role="note">{{ translate('an_approved_entry_is_never_edited_note') }}</p>
                    @endif
                    @if ($actions === [])
                        <p class="k-cost-help">{{ translate('no_action_is_available_for_this_entry') }}</p>
                    @endif

                    @if (in_array(EntryActions::APPROVE, $actions, true))
                        <form method="POST" action="{{ route('admin.operational-costs.entries.approve', $entry->id) }}" class="k-entry-acts__first">@csrf
                            <x-k.field :label="translate('note_optional')" for="approve-note">
                                <input class="k-input" id="approve-note" name="note" maxlength="500">
                            </x-k.field>
                            <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="check" :size="16" />{{ translate('approve_this_charge') }}</button>
                        </form>
                    @endif

                    @if (in_array(EntryActions::RESOLVE, $actions, true))
                        <form method="POST" action="{{ route('admin.operational-costs.entries.resolve', $entry->id) }}" class="k-entry-acts__first">@csrf
                            <div class="k-verdicts" role="radiogroup" aria-label="{{ translate('resolve_the_dispute') }}">
                                <label for="outcome-stands"><input class="form-check-input" type="radio" name="outcome" id="outcome-stands" value="stands" @checked(old('outcome') === 'stands') required>{{ translate('the_charge_stands') }}</label>
                                <label for="outcome-does-not-stand"><input class="form-check-input" type="radio" name="outcome" id="outcome-does-not-stand" value="does_not_stand" @checked(old('outcome') === 'does_not_stand') required>{{ translate('the_charge_does_not_stand') }}</label>
                            </div>
                            <x-k.field :label="translate('how_was_it_settled')" for="resolve-reason" :error="$errors->first('reason') ?: $errors->first('outcome')">
                                <input class="k-input" id="resolve-reason" name="reason" value="{{ old('reason') }}" required maxlength="500">
                            </x-k.field>
                            <button class="k-btn k-btn--primary" type="submit">{{ translate('resolve_the_dispute') }}</button>
                        </form>
                    @endif

                    @if (in_array(EntryActions::DISPUTE, $actions, true))
                        <details>
                            <summary><x-k.icon name="flag" :size="16" />{{ translate('dispute_this_charge') }}</summary>
                            <form method="POST" action="{{ route('admin.operational-costs.entries.dispute', $entry->id) }}">@csrf
                                <x-k.field :label="translate('why_do_you_contest_this_charge')" for="dispute-reason">
                                    <input class="k-input" id="dispute-reason" name="reason" required maxlength="500">
                                </x-k.field>
                                <button class="k-btn" type="submit">{{ translate('dispute_this_charge') }}</button>
                            </form>
                        </details>
                    @endif

                    @if (in_array(EntryActions::REVERSE, $actions, true))
                        <details>
                            <summary><x-k.icon name="undo" :size="16" />{{ translate('reverse_this_cost') }}</summary>
                            <form method="POST" action="{{ route('admin.operational-costs.entries.reverse', $entry->id) }}">@csrf
                                <x-k.field :label="translate('why_is_this_cost_being_reversed')" for="reverse-reason" :hint="translate('reversing_adds_an_opposite_entry_help')">
                                    <input class="k-input" id="reverse-reason" name="reason" required maxlength="500">
                                </x-k.field>
                                <button class="k-btn k-btn--danger" type="submit">{{ translate('reverse_this_cost') }}</button>
                            </form>
                        </details>
                    @endif
                </x-k.pane>
            </div>
        </div>

        <div class="k-entry-below">
            <section @class(['k-squared', 'is-blank' => empty($entry->calc_inputs)]) aria-label="{{ translate('how_it_was_calculated') }}">
                <h2>{{ translate('how_it_was_calculated') }}</h2>
                @if (!empty($entry->calc_inputs))
                    @include('admin-views.operational-costs.partials._working', ['lines' => CostWorking::of($entry->calc_inputs, $entry->currency)])
                @else
                    <p>{{ translate('no_calculation_inputs_were_recorded') }}</p>
                @endif
            </section>

            <x-k.pane class="k-sheeted k-past" :title="translate('history_of_this_cost')">
                <ol>
                    @foreach ($chain as $link)
                        <li @class(['is-over' => !$link->is_effective, 'is-here' => $link->id === $entry->id])>
                            <span class="k-past__head">@if ($link->id === $entry->id)<b>#{{ $link->id }}</b>@else<a href="{{ route('admin.operational-costs.entries.show', $link->id) }}">#{{ $link->id }}</a>@endif
                                @include('admin-views.operational-costs.partials._cost-state', ['state' => $link->state])</span>
                            <span class="k-past__sum">@include('admin-views.operational-costs.partials._entry-amount', ['entry' => $link])</span>
                            <small><span>{{ CostLabels::of('entry_source', $link->source) }}</span> <time datetime="{{ $link->created_at?->toIso8601String() }}">{{ $moment($link->created_at) }}</time> <span>{{ $link->is_effective ? translate('counts') : translate('replaced') }}</span></small>
                        </li>
                    @endforeach
                </ol>
            </x-k.pane>
        </div>

        @if ($entry->allocations->isNotEmpty())
            <x-k.pane class="k-sheeted k-split" :title="translate('allocations')">
                <div class="k-split__bar" aria-hidden="true">@foreach ($entry->allocations as $allocation)<i style="--k-wide:{{ Money::of($allocation->share)->times(100)->toDisplay() }}"></i>@endforeach</div>
                <div class="k-table-wrap table-responsive">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('target') }}</th><th>{{ translate('product') }}</th><th>{{ translate('basis') }}</th><th class="k-table__num">{{ translate('share_of_the_cost') }}</th><th class="k-table__num">{{ translate('amount') }}</th></tr></thead>
                        <tbody>
                        @foreach ($entry->allocations as $allocation)
                            <tr>
                                <td class="k-cell--key">{{ CostLabels::of('allocation_target', $allocation->target_type) }} #{{ $allocation->target_id }}</td>
                                <td>@if ($allocation->product_id)<bdi>{{ $products[$allocation->product_id] ?? '' }}</bdi> <span class="k-num">#{{ $allocation->product_id }}</span>@else—@endif</td>
                                <td>{{ CostLabels::of('allocation_basis', $allocation->basis) }}: <span class="k-num">{{ CostFormat::figure($allocation->basis_value) }}</span></td>
                                <td class="k-table__num k-num">{{ CostFormat::percent(Money::of($allocation->share)->times(100)) }}</td>
                                <td class="k-table__num k-num">{{ CostFormat::amount($allocation->amount, $allocation->currency) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-k.pane>
        @endif

        @if ($related->isNotEmpty())
            <x-k.pane class="k-sheeted" :title="translate('other_entries_for_the_same_subject_and_component')">
                <div class="k-table-wrap table-responsive">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>#</th><th>{{ translate('state') }}</th><th class="k-table__num">{{ translate('amount') }}</th><th>{{ translate('source') }}</th><th>{{ translate('note') }}</th></tr></thead>
                        <tbody>
                        @foreach ($related as $other)
                            <tr @class(['text-muted' => !$other->is_effective])>
                                <td class="k-cell--key"><a href="{{ route('admin.operational-costs.entries.show', $other->id) }}">#{{ $other->id }}</a></td>
                                <td>@include('admin-views.operational-costs.partials._cost-state', ['state' => $other->state])</td>
                                <td class="k-table__num">@include('admin-views.operational-costs.partials._entry-amount', ['entry' => $other])</td>
                                <td>{{ CostLabels::of('entry_source', $other->source) }}</td>
                                <td><bdi>{{ $other->note ? CostLabels::noteSaid($other->note) : '—' }}</bdi></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-k.pane>
        @endif
    </div>
@endsection
