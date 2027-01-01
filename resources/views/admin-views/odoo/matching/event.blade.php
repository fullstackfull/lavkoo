@extends('layouts.admin.app')

@section('title', $item->name())

@section('content')
    <x-k.area name="matching" />
    <div class="content container-fluid">
        <x-k.page-header :title="$item->name()" :subtitle="sideBySide([\App\Services\Odoo\Matching\MatchingWords::of(group: 'kind', code: $item->kind), dateForItsReaders($item->happened_on, 'j M Y')])" :back="route('admin.accounting.odoo.matching.index', ['scope' => $scope->id])" :backLabel="translate('odoo_matching_differences')">
            @if ($isOn)
                <x-slot:actions>
                    <form method="post" action="{{ route('admin.accounting.odoo.matching.again', $item->id) }}">@csrf<x-k.button type="submit" icon="refresh">{{ translate('odoo_matching_read_it_again') }}</x-k.button></form>
                </x-slot:actions>
            @endif
        </x-k.page-header>

        <section class="k-pane k-night k-stage k-match-two" aria-label="{{ translate('odoo_matching_column_difference') }}">
            <div><span>{{ translate('odoo_matching_here') }}</span><b>@include('admin-views.odoo.matching._amount', ['amount' => $item->amount, 'currency' => $item->currency])</b></div>
            <x-k.scene :name="in_array($item->state->value, ['matched', 'matched_within_rounding'], true) ? 'rings' : 'rings_apart'" :height="96" />
            <div><span>{{ translate('odoo_matching_there') }}</span><b>@include('admin-views.odoo.matching._amount', ['amount' => $item->other_amount, 'currency' => $item->currency])</b></div>
            <p>
                @include('admin-views.odoo.matching._state', ['state' => $item->state])
                <strong>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'reason', code: $item->reason) }}</strong>
                @if ($item->difference !== null)<span>{{ translate('odoo_matching_column_difference') }}: @include('admin-views.odoo.matching._amount', ['amount' => $item->difference, 'currency' => $item->currency])@if ($item->company_currency !== $item->currency && $item->company_difference !== null) ({{ translate('odoo_matching_in_the_money_of_the_company') }}: @include('admin-views.odoo.matching._amount', ['amount' => $item->company_difference, 'currency' => $item->company_currency]))@endif</span>@endif
            </p>
        </section>

        <ul class="k-match-aspects">
            @foreach (\App\Enums\Odoo\Matching\Aspect::cases() as $aspect)
                @php($said = $item->aspects[$aspect->value] ?? ['state' => 'not_applicable', 'reason' => 'nothing_to_compare_with'])
                <li>
                    <h2>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'column', code: $aspect->value) }}</h2>
                    @include('admin-views.odoo.matching._state', ['state' => $said['state']])
                    <p>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'reason', code: $said['reason']) }}</p>
                    @isset($said['difference'])<small>{{ translate('odoo_matching_column_difference') }}: @if ($aspect->value === 'stock')<bdi class="k-num">{{ rtrim(rtrim($said['difference'], '0'), '.') ?: '0' }}</bdi>@else @include('admin-views.odoo.matching._amount', ['amount' => $said['difference'], 'currency' => $said['currency'] ?? $item->currency]) @endif</small>@endisset
                </li>
            @endforeach
        </ul>

        <div class="k-match-file">
            <div>
                <section class="k-part" aria-labelledby="k-records">
                    <header class="k-part__head"><h2 class="k-part__title" id="k-records">{{ translate('odoo_matching_records') }}</h2><p class="k-part__lead">{{ translate('odoo_matching_records_help') }}</p></header>
                    <ul class="k-match-papers">
                        @foreach ($records as $number => $record)
                            <li>
                                <div><small>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'side', code: $record['side']) }}@unless ($record['final']) ({{ translate('odoo_matching_not_final') }})@endunless</small><b><bdi>{{ $record['reference'] }}</bdi></b><small>{{ dateForItsReaders(\Illuminate\Support\Carbon::parse($record['on']), 'j M Y') }}</small></div>
                                <strong>
                                    @include('admin-views.odoo.matching._amount', ['amount' => $record['amount'], 'currency' => $record['currency']])
                                    @foreach (array_intersect_key($record['figures'] ?? [], array_flip([...\App\Services\Odoo\Matching\EventComparison::MONEY_PARTS, ...\App\Services\Odoo\Matching\EventComparison::TAXES])) as $figure => $value)
                                        <small>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'figure', code: $figure) }}: @include('admin-views.odoo.matching._amount', ['amount' => $value, 'currency' => $record['currency']])</small>
                                    @endforeach
                                    @foreach (array_intersect_key($record['figures'] ?? [], array_flip(\App\Services\Odoo\Matching\EventComparison::QUANTITIES)) as $figure => $value)
                                        <small>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'figure', code: $figure) }}: <bdi class="k-num">{{ rtrim(rtrim(\App\Services\OperationalCosts\Support\Money::of($value)->toStorage(), '0'), '.') }}</bdi></small>
                                    @endforeach
                                </strong>
                                <nav>
                                    @if ($record['here'])<a href="{{ $record['here'] }}">{{ translate('odoo_matching_open_here') }}</a>@endif
                                    @if ($record['there'])<a href="{{ $record['there'] }}" target="_blank" rel="noopener">{{ translate('odoo_matching_open_in_odoo') }} <x-k.icon name="external" :size="13" /></a>@endif
                                </nav>
                                @if ($isOn && $isOpen && $record['final'] && !isset($record['figures']['tied_by']))
                                    <details class="k-match-tie">
                                        <summary>{{ translate('odoo_matching_it_belongs_to_another_event') }}</summary>
                                        <form method="post" action="{{ route('admin.accounting.odoo.matching.tie', $item->id) }}" class="k-match-ask">
                                            @csrf
                                            <input type="hidden" name="record" value="{{ $number }}">
                                            <x-k.field :label="translate('odoo_matching_event_it_belongs_to')" :for="'tie-to-' . $number" :hint="translate('odoo_matching_event_it_belongs_to_help')" required><input class="form-control" dir="ltr" id="tie-to-{{ $number }}" name="to" maxlength="160" required placeholder="order:1024"></x-k.field>
                                            <x-k.field :label="translate('amount')" :for="'tie-amount-' . $number" required><input class="form-control" dir="ltr" inputmode="decimal" id="tie-amount-{{ $number }}" name="amount" required value="{{ \App\Services\OperationalCosts\Support\Money::of($record['amount'])->toStorage() }}"></x-k.field>
                                            <x-k.field :label="translate('odoo_matching_what_shows_it')" :for="'tie-why-' . $number" :hint="translate('odoo_matching_an_equal_amount_is_no_proof')" required><textarea class="form-control" id="tie-why-{{ $number }}" name="why" rows="2" minlength="5" maxlength="1000" required></textarea></x-k.field>
                                            <x-k.button type="submit" variant="primary">{{ translate('odoo_matching_ask_a_second_person') }}</x-k.button>
                                        </form>
                                    </details>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>

                @if ($steps->isNotEmpty())
                    <section class="k-part" aria-labelledby="k-steps">
                        <header class="k-part__head"><h2 class="k-part__title" id="k-steps">{{ translate('odoo_matching_what_happened') }}</h2></header>
                        @include('admin-views.odoo.matching._steps')
                    </section>
                @endif
            </div>

            @if ($case)
                <aside class="k-match-side">
                    <section class="k-pane">
                        <h2 class="k-title">{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'case', code: $case->state->value) }}</h2>
                        <p class="k-note">{{ translate('odoo_matching_open_since') }}: {{ dateForItsReaders($case->opened_on, 'j M Y') }}@if ($isOpen) ({{ countOf(of: 'day', count: (int) max(0, $case->opened_on->diffInDays($today))) }})@endif</p>
                        <form method="post" action="{{ route('admin.accounting.odoo.matching.describe', $item->id) }}" class="k-match-ask">
                            @csrf
                            <x-k.field :label="translate('odoo_matching_who_looks_after_it')" for="assigned_to"><select class="form-control" id="assigned_to" name="assigned_to"><option value="">{{ translate('nobody_yet') }}</option>@foreach ($people as $person)<option value="{{ $person->id }}" @selected((int) old('assigned_to', $case->assigned_to) === (int) $person->id)>{{ $person->name }}</option>@endforeach</select></x-k.field>
                            <x-k.field :label="translate('reason')" for="reason"><select class="form-control" id="reason" name="reason"><option value="">{{ translate('not_known_yet') }}</option>@foreach (\App\Services\Odoo\Matching\CaseBook::REASONS as $reason)<option value="{{ $reason }}" @selected(old('reason', $case->reason) === $reason)>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'why', code: $reason) }}</option>@endforeach</select></x-k.field>
                            <x-k.field :label="translate('odoo_matching_answer_until')" for="due_on"><input class="form-control" type="date" id="due_on" name="due_on" value="{{ old('due_on', $case->due_on?->toDateString()) }}"></x-k.field>
                            <x-k.field :label="translate('note')" for="note"><textarea class="form-control" id="note" name="note" rows="2" maxlength="1000">{{ old('note', $case->note) }}</textarea></x-k.field>
                            <x-k.button type="submit" block>{{ translate('save') }}</x-k.button>
                        </form>
                    </section>

                    @if ($isOn && $isOpen)
                        <section class="k-pane">
                            <h2 class="k-title">{{ translate('odoo_matching_ask_a_second_person') }}</h2>
                            <form method="post" action="{{ route('admin.accounting.odoo.matching.ask', $item->id) }}" class="k-match-ask">
                                @csrf
                                <fieldset class="k-match-choice">
                                    <legend class="visually-hidden">{{ translate('odoo_matching_what_should_happen') }}</legend>
                                    <label><input type="radio" name="what" value="correction" required @checked(old('what', 'correction') === 'correction')> <span><b>{{ translate('odoo_matching_correct_the_document') }}</b><small>{{ translate('odoo_matching_correct_the_document_help') }}</small></span></label>
                                    @if ($case->weight < 3)<label><input type="radio" name="what" value="accept" @checked(old('what') === 'accept')> <span><b>{{ translate('odoo_matching_leave_it_as_it_is') }}</b><small>{{ translate('odoo_matching_leave_it_as_it_is_help') }}</small></span></label>@endif
                                </fieldset>
                                <x-k.field :label="translate('odoo_matching_why')" for="why" required><textarea class="form-control" id="why" name="why" rows="3" minlength="5" maxlength="1000" required>{{ old('why') }}</textarea></x-k.field>
                                <x-k.button type="submit" variant="primary" block>{{ translate('odoo_matching_ask_a_second_person') }}</x-k.button>
                            </form>
                        </section>
                    @endif
                    @foreach ($proposals as $proposal)
                        @include('admin-views.odoo.matching._proposal')
                    @endforeach
                </aside>
            @endif
        </div>
    </div>
@endsection
