@extends('layouts.admin.app')

@use('App\Enums\OperationalCosts\ContractStatus')
@use('App\Enums\OperationalCosts\CostComponent')
@use('App\Http\Controllers\Admin\OperationalCosts\CostLabels')
@use('App\Http\Controllers\Admin\OperationalCosts\TermsOfAContract')

@section('title', $contract->party_name . ' v' . $contract->version)

@section('content')
    <x-k.area name="costs" script />
    @php
        $isDraft = $contract->status === ContractStatus::Draft;
        $canStartNewVersion = $contract->status === ContractStatus::Active && $isLatest;
        $expected = (array) ($contract->settings['expected_components'] ?? []);
        $priced = $rules->where('is_active', true)->pluck('service_type')->all();
        $place = $line->place($contract);
    @endphp
    <div class="content container-fluid k-costs k-overview">
        <x-k.page-header :title="$contract->party_name" :subtitle="translate('cost_contracts')" :back="route('admin.operational-costs.contracts.index')" :back-label="translate('back')">
            <x-slot:actions>
                @if ($isDraft)
                    <a class="k-btn" href="{{ route('admin.operational-costs.contracts.edit', $contract->id) }}"><x-k.icon name="edit" :size="16" />{{ translate('edit_contract_draft') }}</a>
                    <a class="k-btn k-btn--primary" href="{{ route('admin.operational-costs.contracts.rules.create', $contract->id) }}"><x-k.icon name="plus" :size="16" />{{ translate('add_a_price_rule') }}</a>
                @endif
            </x-slot:actions>
        </x-k.page-header>

        @include('admin-views.operational-costs.partials._module-state')

        @if ($errors->any())
            <div class="k-cost-word is-warning" role="alert"><x-k.icon name="alert" :size="18" /><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif

        <div class="k-deed-desk">
            <article class="k-deed is-{{ $contract->status->value }}">
                <header class="k-deed__with">
                    <div>
                        <p>{{ CostLabels::of('party_type', $contract->party_type) }}</p>
                        <h2><bdi>{{ $contract->party_name }}</bdi></h2>
                    </div>
                    <b class="k-deed__stamp">{{ translate($contract->status->labelKey()) }}</b>
                </header>

                <dl class="k-deed__facts">
                    <div><dt>{{ translate('version') }}</dt><dd>v{{ $contract->version }}</dd></div>
                    @if ($contract->reference)<div><dt>{{ translate('contract_reference') }}</dt><dd><bdi>{{ $contract->reference }}</bdi></dd></div>@endif
                    <div><dt>{{ translate('company_code') }}</dt><dd dir="ltr">{{ $contract->provider_code }}</dd></div>
                    <div><dt>{{ translate('Currency') }}</dt><dd>{{ $contract->currency }}</dd></div>
                    <div><dt>{{ translate('books_of') }}</dt><dd>@include('admin-views.operational-costs.partials._seller', ['seller' => $contract->seller_id])</dd></div>
                    @foreach (TermsOfAContract::inWords(contract: $contract) as [$term, $said])<div><dt>{{ $term }}</dt><dd>{{ $said }}</dd></div>@endforeach
                </dl>

                <div class="k-deed__term" style="--k-today:{{ $line->today() }}">
                    <span>{{ translate('Validity') }}</span>
                    @include('admin-views.operational-costs.partials._from-to', ['from' => $contract->effective_from, 'to' => $contract->effective_to])
                    <i @class(['k-terms__bar', 'runs-on' => $place['runs_on']]) style="--k-at:{{ $place['at'] }};--k-wide:{{ $place['wide'] }}" aria-hidden="true"></i>
                </div>

                <h3>{{ translate('price_rules') }}</h3>
                @if ($rules->isEmpty())
                    <x-k.empty scene="receipt" :title="translate('this_contract_prices_nothing_yet')" :text="translate('this_contract_prices_nothing_yet_help')">
                        @if ($isDraft)
                            <x-slot:action><a class="k-btn k-btn--primary" href="{{ route('admin.operational-costs.contracts.rules.create', $contract->id) }}">{{ translate('add_a_price_rule') }}</a></x-slot:action>
                        @endif
                    </x-k.empty>
                @else
                    <ol class="k-deed__rules">
                        @foreach ($rules as $rule)
                            <li @class(['is-out' => !$rule->is_active])>
                                <div class="k-deed__what">
                                    <h4>{{ $rule->component() ? translate($rule->component()->labelKey()) : $rule->service_type }}</h4>
                                    @if ($rule->label)<p><bdi>{{ $rule->label }}</bdi></p>@endif
                                    @unless ($rule->is_active)<p class="k-deed__out">{{ translate('inactive') }}</p>@endunless
                                </div>
                                <div class="k-deed__says">
                                    @include('admin-views.operational-costs.partials._rule-price', ['rule' => $rule, 'currency' => $contract->currency])
                                    <div class="k-deed__when">
                                        @include('admin-views.operational-costs.partials._rule-conditions', ['rule' => $rule])
                                        <span>{{ translate('priority') }}: {{ $rule->priority }}</span>
                                        @if ($rule->valid_from || $rule->valid_to)
                                            @include('admin-views.operational-costs.partials._from-to', ['from' => $rule->valid_from, 'to' => $rule->valid_to, 'open' => '…'])
                                        @else
                                            <span>{{ translate('whole_contract_period') }}</span>
                                        @endif
                                    </div>
                                </div>
                                @if ($isDraft)
                                    <div class="k-deed__acts">
                                        <a class="k-round" href="{{ route('admin.operational-costs.contracts.rules.edit', [$contract->id, $rule->id]) }}" aria-label="{{ translate('edit') }}" data-k-tip="{{ translate('edit') }}"><x-k.icon name="edit" :size="17" /></a>
                                        <form method="POST" action="{{ route('admin.operational-costs.contracts.rules.destroy', [$contract->id, $rule->id]) }}" onsubmit="return confirm(@js(asked(translate('are_you_sure'))))">@csrf
                                            <button class="k-round" type="submit" aria-label="{{ translate('remove') }}" data-k-tip="{{ translate('remove') }}"><x-k.icon name="trash" :size="17" /></button></form>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif

                @if ($contract->notes)
                    <div class="k-deed__notes"><h3>{{ translate('notes') }}</h3><p dir="auto">{{ $contract->notes }}</p></div>
                @endif

                @if ($isDraft)
                    <form method="POST" action="{{ route('admin.operational-costs.contracts.activate', $contract->id) }}" class="k-deed__sign">@csrf
                        <label for="activate-reason">{{ translate('reason_for_activating') }}</label>
                        <input id="activate-reason" name="reason" required maxlength="500" value="{{ old('reason') }}" autocomplete="off">
                        <button class="k-btn k-btn--primary" type="submit"><x-k.icon name="check" :size="16" />{{ translate('activate_contract') }}</button>
                        <p>{{ translate('activating_freezes_the_contract_help') }}</p>
                    </form>
                @else
                    <p class="k-deed__sealed"><x-k.icon name="lock" :size="17" />{{ translate('this_contract_is_not_a_draft_its_rules_never_change_note') }}</p>
                @endif
            </article>

            <aside class="k-voucher-side">
                <x-k.pane class="k-sheeted k-entry-acts" :title="translate('what_can_be_done_with_this_contract')">
                    @if ($isDraft)
                        <p class="k-cost-help">{{ translate('a_contract_starts_as_a_draft_with_no_price_in_it_note') }}</p>
                        <details>
                            <summary><x-k.icon name="archive" :size="17" />{{ translate('archive_draft') }}</summary>
                            <form method="POST" action="{{ route('admin.operational-costs.contracts.archive', $contract->id) }}">@csrf
                                <x-k.field :label="translate('reason_for_archiving')" for="archive-reason" required>
                                    <input class="k-input" id="archive-reason" name="reason" required maxlength="500" autocomplete="off">
                                </x-k.field>
                                <button class="k-btn k-btn--danger" type="submit">{{ translate('archive_draft') }}</button>
                            </form>
                        </details>
                    @elseif ($canStartNewVersion)
                        <p class="k-cost-help">{{ translate('a_new_version_takes_over_from_its_start_date_help') }}</p>
                        <form method="POST" action="{{ route('admin.operational-costs.contracts.new-version', $contract->id) }}">@csrf
                            <x-k.field :label="translate('new_version_starts_on')" for="new-version-from" required>
                                <label class="k-day k-cost-day">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('new_version_starts_on')])<input type="date" id="new-version-from" name="effective_from" value="{{ old('effective_from') }}" required></label>
                            </x-k.field>
                            <x-k.field :label="translate('reason_for_the_new_version')" for="new-version-reason" required>
                                <input class="k-input" id="new-version-reason" name="reason" required maxlength="500" autocomplete="off">
                            </x-k.field>
                            <button class="k-btn k-btn--primary" type="submit">{{ translate('start_a_new_version') }}</button>
                        </form>
                    @else
                        <p class="k-cost-help">{{ translate('nothing_to_change_here_see_the_latest_version') }}</p>
                    @endif
                </x-k.pane>

                <x-k.pane class="k-sheeted k-expected" :title="translate('expected_services')">
                    @if ($expected)
                        <ul>
                            @foreach ($expected as $costComponent)
                                @php $isPriced = in_array($costComponent, $priced, true); @endphp
                                <li @class(['is-priced' => $isPriced])>
                                    <i aria-hidden="true">@if ($isPriced)<x-k.icon name="check" :size="13" />@endif</i>
                                    <b>{{ CostComponent::tryFrom($costComponent) ? translate(CostComponent::from($costComponent)->labelKey()) : $costComponent }}</b>
                                    <small>{{ $isPriced ? translate('a_rule_prices_it') : translate('no_rule_prices_it_yet') }}</small>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="k-cost-none">{{ translate('no_expected_service_is_named') }}</p>
                    @endif
                    <p class="k-cost-help">{{ translate('expected_services_explained') }}</p>
                    <p class="k-expected__tolerance"><span>{{ translate('reconciliation_tolerance_percent') }}</span>
                        <b class="k-num">{{ isset($contract->settings['tolerance_percent']) ? percentInFigures(figure: $contract->settings['tolerance_percent']) : percentInFigures(figure: config('operational_costs.reconciliation.tolerance_percent')) }}</b>
                        @unless (isset($contract->settings['tolerance_percent']))<small>{{ translate('system_default') }}</small>@endunless</p>
                </x-k.pane>

                <x-k.pane class="k-sheeted" :title="translate('versions_of_this_contract')">
                <ol class="k-versions" style="--k-today:{{ $line->today() }}">
                    @foreach ($versions->reverse() as $version)
                        @php $place = $line->place($version); @endphp
                        <li class="is-{{ $version->status->value }}" @if ($version->id === $contract->id) aria-current="true" @endif>
                            <p class="k-terms__said"><a href="{{ route('admin.operational-costs.contracts.show', $version->id) }}">v{{ $version->version }}</a>
                                <strong>{{ translate($version->status->labelKey()) }}</strong>
                                @include('admin-views.operational-costs.partials._from-to', ['from' => $version->effective_from, 'to' => $version->effective_to])</p>
                            <i @class(['k-terms__bar', 'runs-on' => $place['runs_on']]) style="--k-at:{{ $place['at'] }};--k-wide:{{ $place['wide'] }}" aria-hidden="true"></i>
                        </li>
                    @endforeach
                </ol>
                <form method="GET" action="{{ route('admin.operational-costs.contracts.show', $contract->id) }}" class="k-versions__ask">
                    <span>{{ translate('which_version_was_in_force_on') }}</span>
                    <label class="k-day k-cost-day" for="in-force-on">@include('admin-views.operational-costs.partials._day-said', ['label' => translate('which_version_was_in_force_on')])<input type="date" id="in-force-on" name="on" value="{{ $checkedOn?->toDateString() }}" required></label>
                    <button class="k-btn" type="submit">{{ translate('check') }}</button>
                </form>
                @if ($checkedOn)
                    <p class="k-versions__answer" role="status">
                        @if ($inForce)
                            <time datetime="{{ $checkedOn->toDateString() }}">{{ dateForItsReaders($checkedOn, 'j M Y') }}</time>: <a href="{{ route('admin.operational-costs.contracts.show', $inForce->id) }}">v{{ $inForce->version }}</a>
                            <small>@include('admin-views.operational-costs.partials._from-to', ['from' => $inForce->effective_from, 'to' => $inForce->effective_to])</small>
                        @else
                            <time datetime="{{ $checkedOn->toDateString() }}">{{ dateForItsReaders($checkedOn, 'j M Y') }}</time>: {{ translate('no_version_of_this_contract_was_in_force_on_that_day') }}
                        @endif
                    </p>
                @endif
                </x-k.pane>

                @if (count($revisions) > 0)
                <section class="k-deed-past">
                    <h2 class="k-title">{{ translate('revision_history') }}</h2>
                <ol class="k-steps-taken">
                    @foreach ($revisions as $revision)
                        <li>
                            <b>{{ CostLabels::of('contract_revision', $revision->action) }}</b>
                            @if ($revision->reason)<q><bdi>{{ $revision->reason }}</bdi></q>@endif
                            <small>
                                @if ($revision->created_at)<time datetime="{{ $revision->created_at->toIso8601String() }}">{{ dateForItsReaders($revision->created_at, 'j M Y, g:i A') }}</time>@endif
                                <span><bdi>{{ $revision->actor_type === 'admin' ? ($actors[$revision->actor_id] ?? '#' . $revision->actor_id) : translate('system') }}</bdi></span>
                            </small>
                        </li>
                    @endforeach
                </ol>
                </section>
                @endif
            </aside>
        </div>
    </div>
@endsection
