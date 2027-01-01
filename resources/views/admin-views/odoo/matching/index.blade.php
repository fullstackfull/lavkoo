@extends('layouts.admin.app')

@section('title', translate('documents_and_matching'))

@section('content')
    <x-k.area name="matching" />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('documents_and_matching')" :subtitle="$scope === null ? null : $companies[$scope->id] ?? null">
            @if ($scope !== null && $isOn)
                <x-slot:actions>
                    <x-k.button variant="secondary" icon="download" data-bs-toggle="modal" data-bs-target="#matching-file">{{ translate('odoo_matching_take_a_file') }}</x-k.button>
                    <x-k.button variant="primary" icon="refresh" data-bs-toggle="modal" data-bs-target="#matching-compare">{{ translate('odoo_matching_compare_now') }}</x-k.button>
                </x-slot:actions>
            @endif
        </x-k.page-header>
        @include('admin-views.odoo.matching._way')

        @if ($scope === null)
            @include('admin-views.odoo.matching._nobody')
        @else
            @unless ($isOn)
                <x-k.word tone="warning">{{ translate('matching_is_off_for_this_company') }} <a href="{{ route('admin.accounting.odoo.matching.rules', ['scope' => $scope->id]) }}">{{ translate('odoo_matching_rules') }}</a></x-k.word>
            @endunless

            @if ($inDoubt > 0)
                <x-k.word tone="danger"><b class="k-num">{{ number_format($inDoubt) }}</b> {{ translate('odoo_matching_blocker_writes_whose_end_is_unknown') }} <a href="{{ route('admin.accounting.odoo.shops.waiting.index', ['kind' => 'unknown', 'stream' => $scope->id]) }}">{{ translate('odoo_matching_decide_what_became_of_them') }}</a></x-k.word>
            @endif

            @php($isWhole = $run?->state === 'whole' && $inDoubt === 0)
            <section class="k-pane k-night k-stage k-match-stage" aria-labelledby="k-match-name">
                <x-k.scene :name="$isWhole && $counts['open'] === 0 ? 'rings' : 'rings_apart'" :height="112" />
                <div>
                    <h2 id="k-match-name">
                        @if ($run === null){{ translate('nothing_was_compared_yet') }}
                        @elseif ($counts['open'] > 0)<b class="k-num">{{ number_format($counts['open']) }}</b> {{ translate('odoo_matching_differences_wait_for_an_answer') }}
                        @elseif ($isWhole){{ translate('everything_that_was_compared_agrees') }}
                        @else{{ translate('no_difference_was_found_but_not_everything_was_read') }}@endif
                    </h2>
                    @if ($run)
                        <p>{{ translate('odoo_matching_last_compared') }}: {{ dateForItsReaders($run->finished_at, 'j M Y, g:i A') }}</p>
                        <p>{{ translate('from') }} {{ dateForItsReaders($run->period_from, 'j M Y') }} {{ translate('to') }} {{ dateForItsReaders($run->period_until, 'j M Y') }}</p>
                    @endif
                </div>
                @if ($sums !== [])
                    <ul class="k-match-sums">
                        @foreach ($sums as $sum)
                            <li>
                                <b class="k-num">{{ amountWithCode(amount: $sum['apart'], currencyCode: $sum['currency']) }}</b><span>{{ translate('odoo_matching_all_differences_together_without_their_signs') }}</span>
                                <small>{{ translate('odoo_matching_set_against_each_other') }}: <bdi class="k-num">{{ amountWithCode(amount: $sum['together'], currencyCode: $sum['currency']) }}</bdi></small>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>

            @if ($run)
                <section class="k-match-reads" aria-label="{{ translate('odoo_matching_what_was_read') }}">
                    @foreach ($run->totals as $kind => $counted)
                        @php($share = \App\Services\Odoo\Matching\MatchingRuns::percentage($counted))
                        <article>
                            <h3>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'kind', code: $kind) }}</h3>
                            <p>@if ($counted['is_off'] ?? false)<small>{{ translate('odoo_matching_switched_off') }}</small>@elseif ($share === null)<b class="is-unsaid">{{ translate('no_percentage') }}</b><small>{{ translate('because_not_everything_was_read_or_there_is_nothing') }}</small>@else<b class="k-num" dir="ltr">{{ $share }}%</b><small>{{ translate('odoo_matching_of_the_events_agree') }}</small>@endif</p>
                            <ul>
                                @foreach ($run->reads->where('kind', $kind) as $read)
                                    <li class="is-{{ $read->state->value }}" @if ($read->read_until) data-k-tip="{{ dateForItsReaders($read->read_until, 'j M Y') }}" @endif><i aria-hidden="true"></i>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'side', code: $read->side) }}: {{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'read', code: $read->state->value) }} <span class="k-num">({{ number_format($read->rows_read) }})</span></li>
                                @endforeach
                            </ul>
                        </article>
                    @endforeach
                </section>
            @endif

            @php($address = fn (array $change): string => route('admin.accounting.odoo.matching.index', array_filter(['scope' => $scope->id, 'shown' => $asked['shown'], 'kind' => $asked['kind'], 'order' => $asked['order'], 'mine' => $asked['person'] ? 1 : null, ...$change])))
            <x-k.tabs :items="array_map(fn (string $shown): array => ['label' => \App\Services\Odoo\Matching\MatchingWords::of(group: 'shown', code: $shown), 'href' => $address(['shown' => $shown]), 'count' => $counts[$shown], 'active' => $asked['shown'] === $shown], array_keys($counts))" />
            <form method="get" action="{{ route('admin.accounting.odoo.matching.index') }}" class="k-match-narrow">
                <input type="hidden" name="scope" value="{{ $scope->id }}"><input type="hidden" name="shown" value="{{ $asked['shown'] }}">
                <x-k.field :label="translate('odoo_matching_kind')" for="matching-kind">
                    <select class="form-control" id="matching-kind" name="kind" onchange="this.form.submit()"><option value="">{{ translate('all') }}</option>@foreach ($kinds as $kind)<option value="{{ $kind }}" @selected($asked['kind'] === $kind)>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'kind', code: $kind) }}</option>@endforeach</select>
                </x-k.field>
                <x-k.field :label="translate('odoo_matching_first')" for="matching-order">
                    <select class="form-control" id="matching-order" name="order" onchange="this.form.submit()">@foreach (\App\Services\Odoo\Matching\MatchingBoard::ORDERS as $order)<option value="{{ $order }}" @selected($asked['order'] === $order)>{{ \App\Services\Odoo\Matching\MatchingWords::of(group: 'order', code: $order) }}</option>@endforeach</select>
                </x-k.field>
                <label class="k-match-mine"><input type="checkbox" name="mine" value="1" onchange="this.form.submit()" @checked($asked['person'])> {{ translate('odoo_matching_only_mine') }}</label>
                <noscript><button class="k-btn k-btn--secondary" type="submit">{{ translate('Filter') }}</button></noscript>
            </form>

            @if ($items->isEmpty())
                <x-k.empty :scene="$asked['shown'] === 'open' && $isWhole ? 'rings' : 'search_none'" :title="translate('odoo_matching_nothing_is_in_this_list')" />
            @else
                @include('admin-views.odoo.matching._rows')
                <div class="k-pager">{!! $items->links() !!}</div>
            @endif

            <x-k.dialog id="matching-compare" :title="translate('odoo_matching_compare_now')" :lead="translate('odoo_matching_compare_now_help')" size="narrow">
                <form method="post" action="{{ route('admin.accounting.odoo.matching.compare', $scope->id) }}" class="k-match-ask">
                    @csrf
                    <div class="k-fields">
                        <x-k.field :label="translate('from')" for="compare-from" required><input class="form-control" type="date" id="compare-from" name="from" required value="{{ $today->startOfMonth()->toDateString() }}"></x-k.field>
                        <x-k.field :label="translate('to')" for="compare-until" required><input class="form-control" type="date" id="compare-until" name="until" required value="{{ $today->toDateString() }}"></x-k.field>
                    </div>
                    <x-k.button type="submit" variant="primary" block>{{ translate('odoo_matching_compare_now') }}</x-k.button>
                </form>
            </x-k.dialog>
            <x-k.dialog id="matching-file" :title="translate('odoo_matching_take_a_file')" :lead="translate('odoo_matching_take_a_file_help')" size="narrow">
                <form method="post" action="{{ route('admin.accounting.odoo.matching.file') }}" class="k-match-ask">
                    @csrf
                    <input type="hidden" name="scope" value="{{ $scope->id }}">
                    <div class="k-fields">
                        <x-k.field :label="translate('from')" for="file-from" required><input class="form-control" type="date" id="file-from" name="from" required value="{{ $today->toDateString() }}"></x-k.field>
                        <x-k.field :label="translate('to')" for="file-until" required><input class="form-control" type="date" id="file-until" name="until" required value="{{ $today->toDateString() }}"></x-k.field>
                    </div>
                    <x-k.button type="submit" variant="primary" block>{{ translate('odoo_matching_download') }}</x-k.button>
                </form>
            </x-k.dialog>
        @endif
        <p class="k-match-note">{{ translate('odoo_matching_changes_nothing_in_odoo_or_in_a_ledger') }} <a href="{{ route('admin.accounting.odoo.reconciliation.index') }}">{{ translate('Odoo_Three_Way_Reconciliation') }}</a></p>
    </div>
@endsection
