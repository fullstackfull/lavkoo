@extends('layouts.admin.app')

@section('title', dateForItsReaders($closing->period_from, 'F Y'))

@php
    $bridge = $closing->bridge;
    $shop = $bridge['shop'];
    $books = $closing->books;
@endphp

@section('content')
    <x-k.area name="matching" />
    <div class="content container-fluid">
        <x-k.page-header :title="dateForItsReaders($closing->period_from, 'F Y')" :subtitle="sideBySide([$companies[$scope->id] ?? '', translate('odoo_matching_version') . ' ' . $closing->version])" :back="route('admin.accounting.odoo.matching.months', ['scope' => $scope->id])" :backLabel="translate('odoo_matching_months')">
            <x-slot:actions><form method="post" action="{{ route('admin.accounting.odoo.matching.months.file', $closing->id) }}">@csrf<x-k.button type="submit" icon="download">{{ translate('odoo_matching_download') }}</x-k.button></form></x-slot:actions>
        </x-k.page-header>

        @unless ($isUntouched)<x-k.word tone="danger">{{ translate('the_frozen_result_is_not_what_was_frozen') }}</x-k.word>@endunless
        @if ($late > 0)<x-k.word tone="warning"><b class="k-num">{{ $late }}</b> {{ translate('odoo_matching_events_came_or_changed_after_the_approval') }}</x-k.word>@endif

        <div class="k-match-locks">
            <section class="k-pane k-night k-stage" aria-labelledby="k-shop-report">
                <x-k.icon :name="$closing->state === \App\Models\Odoo\Matching\MatchingClosing::APPROVED ? 'lock' : 'unlock'" :size="26" />
                <h2 id="k-shop-report">{{ translate('odoo_matching_the_report_of_the_shop') }}</h2>
                <strong>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'month', code: $closing->state) }}</strong>
                <p>{{ translate('odoo_matching_frozen_with_all_that_was_known_until') }} {{ dateForItsReaders($closing->cut_at, 'j M Y, g:i A') }}</p>
            </section>
            <section class="k-pane" aria-labelledby="k-books">
                <x-k.icon :name="!$closing->booksAreLocked() ? 'unlock' : 'lock'" :size="26" />
                <h2 id="k-books">{{ translate('odoo_matching_the_books_in_odoo') }}</h2>
                <strong>{{ $books['state'] !== 'read' ? \App\Services\Odoo\Matching\MatchingWords::of(group: 'books', code: $books['state']) : (!$closing->booksAreLocked() ? translate('odoo_matching_books_are_not_locked') : translate('odoo_matching_books_are_locked')) }}</strong>
                @foreach ($books['locks'] ?? [] as $lock => $day)<p>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'lock', code: $lock) }}: {{ dateForItsReaders(\Illuminate\Support\Carbon::parse($day), 'j M Y') }}</p>@endforeach
                <p>{{ translate('odoo_matching_the_two_are_closed_apart') }}</p>
            </section>
        </div>

        <div class="k-match-file">
            <div>
                <section class="k-part" aria-labelledby="k-kinds">
                    <header class="k-part__head"><h2 class="k-part__title" id="k-kinds">{{ translate('odoo_matching_what_was_compared') }}</h2></header>
                    <ul class="k-match-kinds">
                        @foreach ($closing->totals as $kind => $counted)
                            @php($share = \App\Services\Odoo\Matching\MatchingRuns::percentage($counted))
                            <li><span>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'kind', code: $kind) }}</span><b @class(['k-num' => $share !== null])>{{ $share !== null ? $share . '%' : (($counted['is_off'] ?? false) ? translate('odoo_matching_switched_off') : translate('no_percentage')) }}</b></li>
                        @endforeach
                    </ul>
                </section>

                <section class="k-part" aria-labelledby="k-bridge">
                    <header class="k-part__head"><h2 class="k-part__title" id="k-bridge">{{ translate('odoo_matching_from_one_profit_to_the_other') }}</h2><p class="k-part__lead">{{ translate('odoo_matching_from_one_profit_to_the_other_help') }}</p></header>
                    <dl class="k-match-bridge">
                        <div class="is-end"><dt>{{ translate('odoo_matching_estimated_profit_of_the_shop') }}</dt><dd>@include('admin-views.odoo.matching._amount', ['amount' => $shop['estimated'], 'currency' => $shop['currency']])</dd></div>
                        @foreach ($bridge['lines'] as $line)
                            <div><dt>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'line', code: $line['words']) }}<small>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'cause', code: $line['cause']) }}@if ($line['reference'] !== '') (<bdi>{{ $line['reference'] }}</bdi>)@endif</small></dt><dd>@include('admin-views.odoo.matching._amount', ['amount' => $line['amount'], 'currency' => $line['currency']])</dd></div>
                        @endforeach
                        <div class="is-rest"><dt>{{ translate('odoo_matching_what_nobody_has_explained') }}</dt><dd>@include('admin-views.odoo.matching._amount', ['amount' => $bridge['unexplained'], 'currency' => $bridge['currency']])</dd></div>
                        <div class="is-end"><dt>{{ translate('odoo_matching_profit_of_the_books') }}</dt><dd>@include('admin-views.odoo.matching._amount', ['amount' => $bridge['books'], 'currency' => $books['currency'] ?? $bridge['currency']])</dd></div>
                    </dl>
                    @isset($bridge['why_not'])<x-k.word>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'no_bridge', code: $bridge['why_not']) }}</x-k.word>@endisset
                    @unless ($bridge['is_complete'])<x-k.word tone="warning">{{ translate('odoo_matching_a_part_of_the_bridge_could_not_be_read') }}</x-k.word>@endunless
                </section>

                @if ($steps->isNotEmpty())
                    <section class="k-part" aria-labelledby="k-steps"><header class="k-part__head"><h2 class="k-part__title" id="k-steps">{{ translate('odoo_matching_what_happened') }}</h2></header>@include('admin-views.odoo.matching._steps')</section>
                @endif
            </div>
            <aside class="k-match-side">
                @if ($closing->blockers !== [])
                    <section class="k-pane">
                        <h2 class="k-title">{{ translate('odoo_matching_what_stands_in_the_way') }}</h2>
                        <ul class="k-match-blockers">@foreach ($closing->blockers as $blocker)<li><b class="k-num">{{ number_format($blocker['count']) }}</b> {{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'blocker', code: $blocker['what']) }}</li>@endforeach</ul>
                        <x-k.button :href="route('admin.accounting.odoo.matching.index', ['scope' => $scope->id])" block>{{ translate('odoo_matching_differences') }}</x-k.button>
                    </section>
                @elseif ($closing->state === 'frozen' && $isUntouched)
                    <section class="k-pane">
                        <h2 class="k-title">{{ translate('odoo_matching_approve_the_report') }}</h2>
                        <form method="post" action="{{ route('admin.accounting.odoo.matching.months.ask', $closing->id) }}" class="k-match-ask">
                            @csrf
                            <x-k.field :label="translate('odoo_matching_why')" for="why" required><textarea class="form-control" id="why" name="why" rows="3" minlength="5" maxlength="1000" required>{{ old('why') }}</textarea></x-k.field>
                            <x-k.button type="submit" variant="primary" block>{{ translate('odoo_matching_ask_a_second_person') }}</x-k.button>
                        </form>
                    </section>
                @endif
                @if ($proposal)@include('admin-views.odoo.matching._proposal')@endif
            </aside>
        </div>
    </div>
@endsection
