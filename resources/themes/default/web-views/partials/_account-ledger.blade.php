{{-- What came in and what went out, day by day: `$rows` (at, says, about, amount, in), `$pages` the paginator, `$address` the page, `$sources` the kinds one can ask for, `$chosen`/`$filterBy`/`$range`/`$filterCount` what is asked
     for now, `$emptyScene` and `$emptyText` for the day nothing has moved yet. --}}
@php
    $kept = array_filter(['types' => $chosen, 'transaction_range' => $range]);
    $direction = in_array($filterBy, ['credit', 'debit']) ? $filterBy : 'all';
    $days = \App\Services\Wallet\DaysOfALedger::between($range);
    $byDay = collect($rows)->groupBy(fn (array $row): string => \Carbon\Carbon::parse($row['at'])->toDateString());
@endphp
<section class="lk-ledger" id="movements">
    <header class="lk-ledger__head">
        <h2>{{ $title }}</h2>
        @if ($pages->total() > 0 || $filterCount > 0)
            <x-lk.button kind="line" small icon="sliders" data-lk-open="ledger-filter" id="transactionFilterBtn">{{ translate('filter') }}@if (count($kept))<span class="lk-ledger__many">{{ count($chosen) + (int) !empty($range) }}</span>@endif</x-lk.button>
        @endif
    </header>
    @if ($pages->total() > 0 || $filterCount > 0)
        <x-lk.tabs :label="translate('filter_by')" class="lk-ledger__ways">
            @foreach (['all' => 'all', 'credit' => 'what_came_in', 'debit' => 'what_went_out'] as $way => $word)
                <a href="{{ $address . '?' . http_build_query(['filter_by' => $way] + $kept) }}#movements" @if ($direction === $way) aria-current="true" @endif>{{ translate($word) }}</a>
            @endforeach
        </x-lk.tabs>
    @endif
    @forelse ($byDay as $day => $rowsOfTheDay)
        @php($date = \Carbon\Carbon::parse($day))
        <h3 class="lk-ledger__day"><bdi>{{ $date->isToday() ? translate('today') : ($date->isYesterday() ? translate('yesterday') : dateForItsReaders(date: $day, format: $date->isCurrentYear() ? 'l d F' : 'l d F Y')) }}</bdi></h3>
        <ul class="lk-ledger__rows lk-pane">
            @foreach ($rowsOfTheDay as $row)
                <li @class(['is-in' => $row['in']])>
                    <x-lk.icon :name="$row['icon']" />
                    <span><strong>{{ $row['says'] }}</strong>@if ($row['about'])<small>{{ $row['about'] }}</small>@endif<small><bdi>{{ dateForItsReaders(date: $row['at'], format: 'h:i A') }}</bdi></small></span>
                    <b><span class="sr-only">{{ translate($row['in'] ? 'what_came_in' : 'what_went_out') }}</span><bdi dir="ltr">{{ $row['in'] ? '+' : '−' }}&#8202;{{ $row['amount'] }}</bdi></b>
                </li>
            @endforeach
        </ul>
    @empty
        @if ($filterCount > 0)
            <x-lk.empty scene="search_none" :level="3" :title="translate('nothing_matches_what_you_chose')" class="lk-pane"><x-lk.button kind="line" :href="$address . '#movements'">{{ translate('show_all') }}</x-lk.button></x-lk.empty>
        @else
            <x-lk.empty :scene="$emptyScene" :level="3" :title="translate('nothing_has_moved_here_yet')" :text="$emptyText" class="lk-pane"><x-lk.button kind="line" :href="route('products')">{{ translate('continue_shopping') }}</x-lk.button></x-lk.empty>
        @endif
    @endforelse
    <x-lk.pager :pages="$pages" class="mt-4" />
</section>

<x-lk.window id="ledger-filter" kind="drawer" :title="translate('filter')">
    <form action="{{ $address }}#movements" method="get" id="ledger-filter-form" class="lk-ledger__ask">
        <fieldset>
            <legend>{{ translate('filter_by') }}</legend>
            <div class="lk-chips">
                @foreach (['all' => 'all', 'credit' => 'what_came_in', 'debit' => 'what_went_out'] as $way => $word)
                    <x-lk.chip><x-slot:input><input type="radio" name="filter_by" value="{{ $way }}" @checked($direction === $way)></x-slot:input>{{ translate($word) }}</x-lk.chip>
                @endforeach
            </div>
        </fieldset>
        <fieldset data-lk-days>
            <legend>{{ translate('date_range') }}</legend>
            <div class="lk-chips">
                <x-lk.chip data-days="{{ now()->subDays(29)->toDateString() }}/{{ now()->toDateString() }}">{{ translate('last_30_days') }}</x-lk.chip>
                <x-lk.chip data-days="{{ now()->startOfYear()->toDateString() }}/{{ now()->toDateString() }}">{{ translate('this_year') }}</x-lk.chip>
            </div>
            <div class="lk-ledger__days">
                <x-lk.field :label="translate('from')" for="ledger-from"><span class="lk-ledger__day-of"><input type="date" data-none="{{ translate('choose_a_day') }}" id="ledger-from" class="form-control" max="{{ now()->toDateString() }}" value="{{ $days ? $days[0]->toDateString() : '' }}"><span aria-hidden="true"></span><x-lk.icon name="calendar" /></span></x-lk.field>
                <x-lk.field :label="translate('until')" for="ledger-until"><span class="lk-ledger__day-of"><input type="date" data-none="{{ translate('choose_a_day') }}" id="ledger-until" class="form-control" max="{{ now()->toDateString() }}" value="{{ $days ? $days[1]->toDateString() : '' }}"><span aria-hidden="true"></span><x-lk.icon name="calendar" /></span></x-lk.field>
            </div>
            <input type="hidden" name="transaction_range" value="{{ $days ? $range : '' }}">
        </fieldset>
        <fieldset>
            <legend>{{ translate('source') }}</legend>
            @foreach ($sources as $kind => $word)
                <x-lk.choice plain many :title="$word"><x-slot:input><input type="checkbox" name="types[]" value="{{ $kind }}" @checked(in_array($kind, $chosen))></x-slot:input></x-lk.choice>
            @endforeach
        </fieldset>
    </form>
    <x-slot:foot>
        <x-lk.button kind="main" type="submit" form="ledger-filter-form">{{ translate('show') }}</x-lk.button>
        @if ($filterCount > 0)<x-lk.button kind="text" :href="$address . '#movements'">{{ translate('clear_filter') }}</x-lk.button>@endif
    </x-slot:foot>
</x-lk.window>
