@extends('layouts.admin.app')

@section('title', translate('tax_file'))

@php $of = ['entity' => $entity->id]; @endphp

@section('content')
    <x-k.area name="connections" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('tax_file')" :subtitle="$entity->legal_name . ' (' . $entity->country . ')'" />
        @include('admin-views.accounting.odoo.taxes._menu')
        <p class="k-books__note">{{ translate('tax_changes_no_price') }}</p>

        @if ($waiting->isNotEmpty() || $watch->isNotEmpty())
            <x-k.card :title="translate('tax_waits_for_a_person')">
                <x-k.facts lines>
                    @foreach ($waiting as $row)
                        <div><dt>{{ translate('tax_gap_' . \Illuminate\Support\Str::before($row->missing, ':')) }}@if (str_contains($row->missing, ':')) <code dir="ltr">{{ \Illuminate\Support\Str::after($row->missing, ':') }}</code>@endif</dt><dd>{{ translate('tax_documents') }}: <span class="k-num">{{ $row->documents_waiting }}</span></dd></div>
                    @endforeach
                    @foreach ($watch as $seen)
                        <div><dt>{{ translate($seen['about']) }}</dt><dd><a href="{{ route('admin.accounting.odoo.taxes.rule', $seen['rule']->id) }}"><bdi>{{ $seen['rule']->title }}</bdi></a></dd></div>
                    @endforeach
                </x-k.facts>
            </x-k.card>
        @endif

        <div class="k-sheet">
            <x-k.part :title="translate('tax_what_is_on')" :lead="translate('tax_what_is_on_help')">
                @foreach ($switches as $ability => $isOn)
                    <x-k.line :label="translate('tax_switch_' . $ability)" :hint="translate('tax_switch_' . $ability . '_help')">
                        <form method="POST" action="{{ route('admin.accounting.odoo.taxes.switch', $of) }}">
                            @csrf
                            <input type="hidden" name="ability" value="{{ $ability }}">
                            <input type="hidden" name="is_on" value="{{ $isOn ? 0 : 1 }}">
                            <x-k.badge :tone="$isOn ? 'success' : 'neutral'">{{ translate($isOn ? 'on' : 'off') }}</x-k.badge>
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
                            @foreach (\App\Services\Odoo\Taxes\TaxPolicies::DAYS as $day)<option value="{{ $day }}" @selected(($answers['day'] ?? null) === $day)>{{ translate('tax_day_' . $day) }}</option>@endforeach
                        </select>
                    </x-k.line>
                    <x-k.line :label="translate('tax_answer_side')" for="side" :hint="translate('tax_answer_side_help')">
                        <select class="form-select" id="side" name="side">
                            <option value="">{{ translate('tax_not_answered') }}</option>
                            @foreach (\App\Services\Odoo\Taxes\TaxPolicies::SIDES as $side)<option value="{{ $side }}" @selected(($answers['side'] ?? null) === $side)>{{ translate('tax_side_' . $side) }}</option>@endforeach
                        </select>
                    </x-k.line>
                    @foreach ($channels as $channel)
                        <x-k.line :label="translate('tax_answer_collector') . ': ' . ucfirst($channel)" :for="'collector-' . $channel">
                            <select class="form-select" id="collector-{{ $channel }}" name="collector[{{ $channel }}]">
                                <option value="">{{ translate('tax_not_answered') }}</option>
                                @foreach (\App\Services\Odoo\Taxes\TaxPolicies::COLLECTORS as $who)<option value="{{ $who }}" @selected(($answers['collector:' . $channel] ?? null) === $who)>{{ translate('tax_collector_' . $who) }}</option>@endforeach
                            </select>
                        </x-k.line>
                    @endforeach
                </x-k.part>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
            </form>
        </div>

        <x-k.card :title="translate('tax_rules')" :padded="false">
            <x-slot:actions><a class="k-btn k-btn--secondary k-btn--sm" href="{{ route('admin.accounting.odoo.taxes.sources', $of) }}">{{ translate('tax_take_from_the_sources') }}</a></x-slot:actions>
            @if ($rules->isEmpty())
                <x-k.empty :title="translate('tax_no_rules_yet')" :text="translate('tax_no_rules_yet_help')" />
            @else
                <div class="k-table-wrap">
                    <table class="k-table k-table--folds">
                        <thead><tr><th>{{ translate('tax_rule') }}</th><th>{{ translate('tax_kind') }}</th><th>{{ translate('tax_direction') }}</th><th>{{ translate('tax_treatment') }}</th><th class="k-table__num">{{ translate('tax_rate') }}</th><th>{{ translate('tax_days') }}</th><th>{{ translate('tax_state') }}</th></tr></thead>
                        <tbody>
                            @foreach ($rules as $rule)
                                <tr>
                                    <td data-label="{{ translate('tax_rule') }}"><a href="{{ route('admin.accounting.odoo.taxes.rule', $rule->id) }}"><bdi>{{ $rule->title }}</bdi></a> <small>{{ translate('tax_version') }} <span class="k-num">{{ $rule->version }}</span></small></td>
                                    <td data-label="{{ translate('tax_kind') }}">{{ translate('tax_kind_' . $rule->tax_kind->value) }}</td>
                                    <td data-label="{{ translate('tax_direction') }}">{{ translate('tax_direction_' . $rule->direction->value) }}</td>
                                    <td data-label="{{ translate('tax_treatment') }}">{{ translate('tax_treatment_' . $rule->treatment->value) }}</td>
                                    <td data-label="{{ translate('tax_rate') }}" class="k-table__num" dir="ltr">{{ \App\Http\Controllers\Admin\Accounting\OdooTaxFigures::rate($rule->rate, $rule->method->value, $rule->rate_currency) }}</td>
                                    <td data-label="{{ translate('tax_days') }}"><span dir="ltr">{{ $rule->begins_on?->format('Y-m-d') ?? '?' }} – {{ $rule->ends_on?->format('Y-m-d') }}</span></td>
                                    <td data-label="{{ translate('tax_state') }}"><x-k.badge :tone="$rule->decides() ? 'success' : ($rule->approved_at ? 'info' : 'warning')">{{ translate($rule->decides() ? 'tax_rule_decides' : ($rule->approved_at ? 'tax_rule_approved_and_off' : 'tax_state_' . $rule->state->value)) }}</x-k.badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-k.card>

        <x-k.card :title="translate('tax_registrations')">
            <x-k.facts lines>
                @foreach ($registrations as $registration)
                    <div><dt>{{ translate('tax_kind_' . $registration->tax_kind->value) }}: {{ translate('tax_registration_' . $registration->state->value) }}</dt><dd><span dir="ltr">{{ $registration->begins_on->format('Y-m-d') }} – {{ $registration->ends_on?->format('Y-m-d') }}</span></dd></div>
                @endforeach
            </x-k.facts>
            <form method="POST" action="{{ route('admin.accounting.odoo.taxes.registration', $of) }}">
                @csrf
                <div class="k-fields">
                    <x-k.field :label="translate('tax_kind')" for="reg-kind" required><select class="form-select" id="reg-kind" name="tax_kind">@foreach (\App\Enums\Odoo\TaxKind::cases() as $kind)<option value="{{ $kind->value }}">{{ translate('tax_kind_' . $kind->value) }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('tax_state')" for="reg-state" required><select class="form-select" id="reg-state" name="state">@foreach (\App\Enums\Odoo\TaxRegistrationState::cases() as $state)<option value="{{ $state->value }}">{{ translate('tax_registration_' . $state->value) }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('tax_registration_number')" for="reg-number" :hint="translate('tax_registration_number_help')"><input class="form-control" id="reg-number" name="number" dir="ltr" autocomplete="off" maxlength="64"></x-k.field>
                    <x-k.field :label="translate('tax_first_day')" for="reg-begins" required><input class="form-control" type="date" id="reg-begins" name="begins_on" required></x-k.field>
                    <x-k.field :label="translate('tax_return_period')" for="reg-period"><select class="form-select" id="reg-period" name="return_period"><option value="">{{ translate('tax_not_answered') }}</option>@foreach (['month', 'quarter', 'year'] as $period)<option value="{{ $period }}">{{ translate('tax_period_' . $period) }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('tax_evidence')" for="reg-evidence"><input class="form-control" id="reg-evidence" name="evidence" maxlength="500"></x-k.field>
                </div>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('tax_add_registration') }}</button>
            </form>
        </x-k.card>

        <x-k.card :title="translate('tax_goods_classes')">
            <p>{{ translate('tax_goods_classes_help') }}</p>
            <x-k.facts lines>
                @foreach ($classes as $class)<div><dt>{{ translate('tax_goods_' . $class->subject) }} <span class="k-num">{{ $class->subject_id }}</span></dt><dd><code dir="ltr">{{ $class->goods_class }}</code></dd></div>@endforeach
            </x-k.facts>
            <form method="POST" action="{{ route('admin.accounting.odoo.taxes.goods', $of) }}">
                @csrf
                <div class="k-fields">
                    <x-k.field :label="translate('tax_goods_of')" for="goods-subject" required><select class="form-select" id="goods-subject" name="subject">@foreach (['product', 'category'] as $subject)<option value="{{ $subject }}">{{ translate('tax_goods_' . $subject) }}</option>@endforeach</select></x-k.field>
                    <x-k.field :label="translate('tax_goods_number')" for="goods-id" required><input class="form-control" type="number" min="1" id="goods-id" name="subject_id" required></x-k.field>
                    <x-k.field :label="translate('tax_goods_class')" for="goods-class" required><input class="form-control" id="goods-class" name="goods_class" dir="ltr" pattern="[a-z0-9_]+" maxlength="64" required></x-k.field>
                    <x-k.field :label="translate('tax_evidence')" for="goods-evidence"><input class="form-control" id="goods-evidence" name="evidence" maxlength="500"></x-k.field>
                </div>
                <button class="k-btn k-btn--primary" type="submit">{{ translate('save') }}</button>
            </form>
        </x-k.card>

        <x-k.card :title="translate('tax_sending')">
            <p>{{ translate('tax_sending_help') }}</p>
            <form method="POST" action="{{ route('admin.accounting.odoo.taxes.sending', $of) }}">
                @csrf
                <div class="k-fields">
                    <x-k.field :label="translate('tax_sending_by')" for="sent-by" required><select class="form-select" id="sent-by" name="sent_by">@foreach (\App\Services\Odoo\Taxes\SendingRehearsal::SENDERS as $sender)<option value="{{ $sender }}" @selected($sending?->sent_by === $sender)>{{ translate('tax_sending_by_' . $sender) }}</option>@endforeach</select></x-k.field>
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
                <ul>@foreach ($sending->last_trial['missing'] as $missing)<li>{{ translate($missing) }}</li>@endforeach</ul>
                <p>{{ translate('tax_sending_nothing_was_sent') }} <span dir="ltr">{{ $sending->tried_at?->format('Y-m-d H:i') }}</span></p>
            @endif
        </x-k.card>
    </div>
@endsection
