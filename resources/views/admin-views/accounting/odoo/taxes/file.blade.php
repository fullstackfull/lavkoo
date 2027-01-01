@extends('layouts.admin.app')

@use('App\Services\Odoo\Taxes\TaxWords')

@use('App\Http\Controllers\Admin\Accounting\OdooTaxFigures')

@section('title', translate('tax_file'))

@php $of = ['entity' => $entity->id]; @endphp

@section('content')
    <x-k.area name="odoo-taxes" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('tax_file')" :subtitle="$entity->legal_name . ' (' . $entity->country . ')'" />
        @include('admin-views.accounting.odoo.taxes._menu')

        <section class="k-pane k-night k-stage k-tax k-tax--file" aria-labelledby="k-tax-name">
            <div>
                <h2 id="k-tax-name">{{ translate('tax_is_every_line_known') }}</h2>
                <div class="k-tax__figure"><b class="k-num">{{ $waiting->sum('documents_waiting') }}</b><span>{{ translate('tax_documents_that_wait') }}</span></div>
                <p>{{ translate('tax_changes_no_price') }}</p>
            </div>
            @if ($rules->isNotEmpty())
                <div>
                    <ol class="k-tax-years" aria-label="{{ translate('tax_rules_through_the_years') }}" style="--k-at:{{ OdooTaxFigures::placeOf(now(), $firstYear) }}">
                        <li class="k-tax-years__scale" aria-hidden="true">@foreach ([$firstYear, $firstYear + 1, $firstYear + 2] as $year)<i>{{ $year }}</i>@endforeach</li>
                        @foreach ($drawn as $rule)
                            <li class="is-{{ OdooTaxFigures::standing($rule) }}" style="--k-from:{{ $lanes[$rule->id]['from'] }};--k-long:{{ $lanes[$rule->id]['long'] }}"><a href="{{ route('admin.accounting.odoo.taxes.rule', $rule->id) }}"><bdi>{{ $rule->title }}</bdi></a><i aria-hidden="true"></i></li>
                        @endforeach
                        <li class="k-tax-years__today" aria-hidden="true"></li>
                    </ol>
                    <ul class="k-tax-years__key"><li class="is-on"><i aria-hidden="true"></i>{{ translate('tax_rule_decides') }}</li><li class="is-off"><i aria-hidden="true"></i>{{ translate('tax_rule_approved_and_off') }}</li><li class="is-proposed"><i aria-hidden="true"></i>{{ translate('tax_state_proposed') }}</li></ul>
                </div>
            @endif
        </section>

        @if ($waiting->isNotEmpty() || $watch->isNotEmpty())
            <section class="k-tax-part" aria-labelledby="k-tax-waits">
                <header><h2 id="k-tax-waits">{{ translate('tax_waits_for_a_person') }}</h2></header>
                <x-k.facts lines>
                    @foreach ($waiting as $row)
                        <div><dt>{{ TaxWords::say('tax_gap_' . \Illuminate\Support\Str::before($row->missing, ':')) }}@if (str_contains($row->missing, ':')) <code dir="ltr">{{ \Illuminate\Support\Str::after($row->missing, ':') }}</code>@endif</dt><dd>{{ translate('tax_documents') }}: <span class="k-num">{{ $row->documents_waiting }}</span></dd></div>
                    @endforeach
                    @foreach ($watch as $seen)
                        <div><dt>{{ TaxWords::say($seen['about']) }}</dt><dd><a href="{{ route('admin.accounting.odoo.taxes.rule', $seen['rule']->id) }}"><bdi>{{ $seen['rule']->title }}</bdi></a></dd></div>
                    @endforeach
                </x-k.facts>
            </section>
        @endif

        <section class="k-tax-part" aria-labelledby="k-tax-rules">
            <header><h2 id="k-tax-rules">{{ translate('tax_rules') }}</h2><a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.accounting.odoo.taxes.sources', $of) }}">{{ translate('tax_take_from_the_sources') }}</a></header>
            @if ($rules->isEmpty())
                <x-k.empty :title="translate('tax_no_rules_yet')" :text="translate('tax_no_rules_yet_help')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('tax_rule') }}</th><th>{{ translate('tax_kind') }}</th><th>{{ translate('tax_direction') }}</th><th>{{ translate('tax_treatment') }}</th><th class="k-table__num">{{ translate('tax_rate') }}</th><th>{{ translate('tax_days') }}</th><th>{{ translate('tax_state') }}</th></tr></thead>
                        <tbody>
                            @foreach ($rules as $rule)
                                <tr>
                                    <td data-k-name="{{ translate('tax_rule') }}"><a href="{{ route('admin.accounting.odoo.taxes.rule', $rule->id) }}"><bdi>{{ $rule->title }}</bdi></a><small>{{ translate('tax_version') }} <span class="k-num">{{ $rule->version }}</span></small></td>
                                    <td data-k-name="{{ translate('tax_kind') }}">{{ TaxWords::say('tax_kind_' . $rule->tax_kind->value) }}</td>
                                    <td data-k-name="{{ translate('tax_direction') }}">{{ TaxWords::say('tax_direction_' . $rule->direction->value) }}</td>
                                    <td data-k-name="{{ translate('tax_treatment') }}">{{ TaxWords::say('tax_treatment_' . $rule->treatment->value) }}</td>
                                    <td data-k-name="{{ translate('tax_rate') }}" class="k-table__num" dir="ltr">{{ OdooTaxFigures::rate($rule->rate, $rule->method->value, $rule->rate_currency) }}</td>
                                    <td data-k-name="{{ translate('tax_days') }}"><span dir="ltr">{{ OdooTaxFigures::days($rule) }}</span></td>
                                    <td data-k-name="{{ translate('tax_state') }}"><x-k.badge :tone="$rule->decides() ? 'success' : ($rule->approved_at ? 'info' : 'warning')">{{ TaxWords::say($rule->decides() ? 'tax_rule_decides' : ($rule->approved_at ? 'tax_rule_approved_and_off' : 'tax_state_' . $rule->state->value)) }}</x-k.badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="k-tax-sheet">
            <x-k.contents of="tax-sheet" />
            <div class="k-pane k-sheet" id="tax-sheet">
                <x-k.part :title="translate('tax_what_is_on')" :lead="translate('tax_what_is_on_help')">
                    @foreach ($switches as $ability => $isOn)
                        <x-k.line :label="TaxWords::say('tax_switch_' . $ability)" :hint="TaxWords::say('tax_switch_' . $ability . '_help')">
                            <form method="POST" action="{{ route('admin.accounting.odoo.taxes.switch', $of) }}">
                                @csrf
                                <input type="hidden" name="ability" value="{{ $ability }}">
                                <input type="hidden" name="is_on" value="{{ $isOn ? 0 : 1 }}">
                                <x-k.badge :tone="$isOn ? 'success' : 'neutral'">{{ translate($isOn ? 'tax_is_on' : 'off') }}</x-k.badge>
                                <x-k.step-up :id="'tax-' . $ability" />
                                <button class="k-btn k-btn--secondary k-btn--sm" type="submit">{{ translate($isOn ? 'tax_turn_off' : 'tax_turn_on') }}</button>
                            </form>
                        </x-k.line>
                    @endforeach
                </x-k.part>
                <form method="POST" action="{{ route('admin.accounting.odoo.taxes.answers', $of) }}">
                    @csrf
                    <x-k.part :title="translate('tax_answers')" :lead="translate('tax_answers_help')">
                        <x-k.line :label="translate('tax_answer_day')" for="day" :hint="translate('tax_answer_day_help')">
                            <select class="form-select" id="day" name="day">
                                <option value="">{{ translate('tax_not_answered') }}</option>
                                @foreach (\App\Services\Odoo\Taxes\TaxPolicies::DAYS as $day)<option value="{{ $day }}" @selected(($answers['day'] ?? null) === $day)>{{ TaxWords::say('tax_day_' . $day) }}</option>@endforeach
                            </select>
                        </x-k.line>
                        <x-k.line :label="translate('tax_answer_side')" for="side" :hint="translate('tax_answer_side_help')">
                            <select class="form-select" id="side" name="side">
                                <option value="">{{ translate('tax_not_answered') }}</option>
                                @foreach (\App\Services\Odoo\Taxes\TaxPolicies::SIDES as $side)<option value="{{ $side }}" @selected(($answers['side'] ?? null) === $side)>{{ TaxWords::say('tax_side_' . $side) }}</option>@endforeach
                            </select>
                        </x-k.line>
                        @foreach ($channels as $channel)
                            <x-k.line :label="translate('tax_answer_collector') . ': ' . ucfirst($channel)" :for="'collector-' . $channel">
                                <select class="form-select" id="collector-{{ $channel }}" name="collector[{{ $channel }}]">
                                    <option value="">{{ translate('tax_not_answered') }}</option>
                                    @foreach (\App\Services\Odoo\Taxes\TaxPolicies::COLLECTORS as $who)<option value="{{ $who }}" @selected(($answers['collector:' . $channel] ?? null) === $who)>{{ TaxWords::say('tax_collector_' . $who) }}</option>@endforeach
                                </select>
                            </x-k.line>
                        @endforeach
                    </x-k.part>
                    <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                </form>
                <x-k.part :title="translate('tax_registrations')">
                    <x-k.facts lines>
                        @foreach ($registrations as $registration)
                            <div><dt>{{ TaxWords::say('tax_kind_' . $registration->tax_kind->value) }}: {{ TaxWords::say('tax_registration_' . $registration->state->value) }}</dt><dd><span dir="ltr">{{ OdooTaxFigures::days($registration) }}</span></dd></div>
                        @endforeach
                    </x-k.facts>
                    <form method="POST" action="{{ route('admin.accounting.odoo.taxes.registration', $of) }}">
                        @csrf
                        <div class="k-fields">
                            <x-k.field :label="translate('tax_kind')" for="reg-kind" required><select class="form-select" id="reg-kind" name="tax_kind">@foreach (\App\Enums\Odoo\TaxKind::cases() as $kind)<option value="{{ $kind->value }}">{{ TaxWords::say('tax_kind_' . $kind->value) }}</option>@endforeach</select></x-k.field>
                            <x-k.field :label="translate('tax_state')" for="reg-state" required><select class="form-select" id="reg-state" name="state">@foreach (\App\Enums\Odoo\TaxRegistrationState::cases() as $state)<option value="{{ $state->value }}">{{ TaxWords::say('tax_registration_' . $state->value) }}</option>@endforeach</select></x-k.field>
                            <x-k.field :label="translate('tax_registration_number')" for="reg-number" :hint="translate('tax_registration_number_help')"><input class="form-control" id="reg-number" name="number" dir="ltr" autocomplete="off" maxlength="64"></x-k.field>
                            <x-k.field :label="translate('tax_first_day')" for="reg-begins" required><input class="form-control" type="date" id="reg-begins" name="begins_on" required></x-k.field>
                            <x-k.field :label="translate('tax_return_period')" for="reg-period"><select class="form-select" id="reg-period" name="return_period"><option value="">{{ translate('tax_not_answered') }}</option>@foreach (['month', 'quarter', 'year'] as $period)<option value="{{ $period }}">{{ TaxWords::say('tax_period_' . $period) }}</option>@endforeach</select></x-k.field>
                            <x-k.field :label="translate('tax_evidence')" for="reg-evidence"><input class="form-control" id="reg-evidence" name="evidence" maxlength="500"></x-k.field>
                        </div>
                        <button class="k-btn k-btn--primary" type="submit">{{ translate('tax_add_registration') }}</button>
                    </form>
                </x-k.part>
                <x-k.part :title="translate('tax_goods_classes')" :lead="translate('tax_goods_classes_help')">
                    <x-k.facts lines>
                        @foreach ($classes as $class)<div><dt>{{ TaxWords::say('tax_goods_' . $class->subject) }} <span class="k-num">{{ $class->subject_id }}</span></dt><dd><code dir="ltr">{{ $class->goods_class }}</code></dd></div>@endforeach
                    </x-k.facts>
                    <form method="POST" action="{{ route('admin.accounting.odoo.taxes.goods', $of) }}">
                        @csrf
                        <div class="k-fields">
                            <x-k.field :label="translate('tax_goods_of')" for="goods-subject" required><select class="form-select" id="goods-subject" name="goods_kind">@foreach (['product', 'category'] as $subject)<option value="{{ $subject }}">{{ TaxWords::say('tax_goods_' . $subject) }}</option>@endforeach</select></x-k.field>
                            <x-k.field :label="translate('tax_goods_number')" for="goods-id" required><input class="form-control" type="number" min="1" id="goods-id" name="subject_id" required></x-k.field>
                            <x-k.field :label="translate('tax_goods_class')" for="goods-class" required><input class="form-control" id="goods-class" name="goods_class" dir="ltr" pattern="[a-z0-9_]+" maxlength="64" required></x-k.field>
                            <x-k.field :label="translate('tax_evidence')" for="goods-evidence"><input class="form-control" id="goods-evidence" name="evidence" maxlength="500"></x-k.field>
                        </div>
                        <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                    </form>
                </x-k.part>
                <x-k.part :title="translate('tax_sending')" :lead="translate('tax_sending_help')">
                    <form method="POST" action="{{ route('admin.accounting.odoo.taxes.sending', $of) }}">
                        @csrf
                        <div class="k-fields">
                            <x-k.field :label="translate('tax_sending_by')" for="sent-by" required><select class="form-select" id="sent-by" name="sent_by">@foreach (\App\Services\Odoo\Taxes\SendingRehearsal::SENDERS as $sender)<option value="{{ $sender }}" @selected($sending?->sent_by === $sender)>{{ TaxWords::say('tax_sending_by_' . $sender) }}</option>@endforeach</select></x-k.field>
                            <x-k.field :label="translate('tax_sending_duty_begins')" for="duty"><input class="form-control" type="date" id="duty" name="duty_begins_on" value="{{ $sending?->duty_begins_on?->format('Y-m-d') }}"></x-k.field>
                            <x-k.field :label="translate('tax_source_address')" for="duty-source"><input class="form-control" type="url" dir="ltr" id="duty-source" name="source_url" value="{{ $sending?->source_url }}"></x-k.field>
                            <x-k.field :label="translate('tax_document_language')" for="duty-language"><input class="form-control" dir="ltr" id="duty-language" name="document_language" maxlength="2" value="{{ $sending?->document_language }}"></x-k.field>
                            <x-k.field :label="translate('tax_document_currency')" for="duty-currency"><input class="form-control" dir="ltr" id="duty-currency" name="document_currency" maxlength="3" value="{{ $sending?->document_currency }}"></x-k.field>
                        </div>
                        <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
                    </form>
                    <form method="POST" action="{{ route('admin.accounting.odoo.taxes.sending.rehearse', $of) }}">
                        @csrf
                        <button class="k-btn k-btn--secondary" type="submit" @disabled(!$switches['rehearse'])>{{ translate('tax_sending_try') }}</button>
                    </form>
                    @if ($sending?->last_trial)
                        <ul>@foreach ($sending->last_trial['missing'] as $missing)<li>{{ TaxWords::say($missing) }}</li>@endforeach</ul>
                        <p>{{ translate('tax_sending_nothing_was_sent') }} <span dir="ltr">{{ $sending->tried_at?->format('Y-m-d H:i') }}</span></p>
                    @endif
                </x-k.part>
            </div>
        </div>
    </div>
@endsection
