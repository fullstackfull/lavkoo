{{--
    Database: what keeps it busy. The slowest questions lie on one ruler of time; under them the seats at its table, and everything else is folded.
--}}
@php
    use App\Services\Monitoring\InWords;

    $groups = collect($panel['groups'])->keyBy('key');
    $metric = fn (string $name) => $groups['connection']['metrics'][$name] ?? null;
    $value = fn (string $name): ?float => $metric($name)?->isOk() ? (float) $metric($name)->value : null;
    $slow = $panel['slow_queries'];
    $heavy = $panel['query_heavy_routes'];
    $tables = $panel['largest_tables'];
    $digests = $panel['query_digests'];
    $seats = $value('max_connections');
    $taken = $value('threads_connected');
    $most = $value('max_used_connections');
    // A server with thousands of seats is drawn with 150, each standing for several.
    $drawn = $seats ? (int) min(150, $seats) : 0;
    $drawnTaken = $seats ? (int) ceil(($taken ?? 0) / $seats * $drawn) : 0;
    $drawnMost = $seats ? (int) ceil(($most ?? 0) / $seats * $drawn) : 0;
    $megabytes = fn ($size): ?string => $size === null ? null : InWords::weighs(bytes: $size * 1048576);
    $heavyRankings = ['by_db_time' => 'pages_that_keep_the_database_busiest', 'by_queries_per_request' => 'pages_that_ask_the_most_questions'];
@endphp

@if (($panel['server']['state'] ?? 'ok') !== 'ok')
    <x-mon.missing :state="$panel['server']['state']" :title="translate('the_database_did_not_answer')" :note="$panel['server']['note'] ?? null" :remedy="$panel['server']['remedy'] ?? null" />
@endif

@if (($slow['state'] ?? null) === 'ok' && !empty($slow['by_total_ms']))
    <section class="k-ask-stage k-pane k-night k-stage" aria-labelledby="k-ask-title">
        <h2 id="k-ask-title">{{ translate('the_questions_that_keep_it_busiest') }}</h2>
        <p>{{ translate('the_bar_is_the_usual_time_and_the_line_the_longest_once') }}</p>
        <x-mon.askings :rows="array_slice($slow['by_total_ms'], 0, 8)" :threshold="$slow['threshold_ms']" />
    </section>
@else
    <x-mon.missing :state="$slow['state'] ?? 'no_data'" :title="translate('no_slow_question_was_written_down')" :note="$slow['note'] ?? null" :remedy="$slow['remedy'] ?? null" />
@endif

@if ($seats)
    <section class="k-seats" aria-labelledby="k-seats-title">
        <div>
            <h2 class="k-title" id="k-seats-title">{{ translate('seats_at_the_table_of_the_database') }}</h2>
            <p><b class="k-num">{{ InWords::figure(value: $taken ?? 0) }}</b> <span>{{ strtr(translate('taken_of_:all'), [':all' => InWords::figure(value: $seats)]) }}</span></p>
            @if ($most !== null)<p class="k-seats__most"><i aria-hidden="true"></i>{{ strtr(translate('at_most_:count_were_taken_at_once'), [':count' => InWords::figure(value: $most)]) }}</p>@endif
            <p class="k-mr-lead">{{ translate('when_all_seats_are_taken_the_next_visitor_gets_an_error') }}</p>
        </div>
        <div class="k-seats__drawn" aria-hidden="true">@for ($seat = 1; $seat <= $drawn; $seat++)<i class="{{ $seat <= $drawnTaken ? 'is-taken' : ($seat <= $drawnMost ? 'is-once' : '') }}"></i>@endfor</div>
    </section>
@endif

<section class="k-tides">
    @foreach ($panel['charts'] as $key => $chart)<x-mon.tide :range="$range" :chart="$chart" :name="\App\Services\Monitoring\ReadingNames::of(name: $key)" />@endforeach
</section>

<div class="k-mr-folds">
    @if (($slow['state'] ?? null) === 'ok')
        @if (count($slow['by_total_ms']) > 8)<x-mon.fold :title="translate('more_questions_that_keep_it_busy')" :said="count($slow['by_total_ms']) - 8"><x-mon.askings :rows="array_slice($slow['by_total_ms'], 8)" /></x-mon.fold>@endif
        @if (!empty($slow['by_executions']))<x-mon.fold :title="translate('slow_questions_that_are_asked_most_often')" :said="count($slow['by_executions'])" :lead="translate('a_question_asked_thousands_of_times_is_often_one_page_asking_again_and_again')"><x-mon.askings :rows="$slow['by_executions']" /></x-mon.fold>@endif
    @endif

    @if (($heavy['state'] ?? null) === 'ok')
        @foreach ($heavyRankings as $ranking => $word)
            @php $longest = max(1, (float) collect($heavy[$ranking])->max($ranking === 'by_db_time' ? 'db_ms_total' : 'queries_per_request')); @endphp
            <x-mon.fold :title="translate($word)" :said="count($heavy[$ranking])" :lead="$ranking === 'by_queries_per_request' ? strtr(translate('more_than_:count_questions_for_one_page_is_usually_one_question_asked_for_every_row'), [':count' => $panel['queries_per_request_suspect']]) : null">
                <x-mon.table :columns="[translate('address'), $ranking === 'by_db_time' ? translate('time_in_the_database') : translate('questions_for_one_page'), $ranking === 'by_db_time' ? translate('questions_for_one_page') : translate('time_in_the_database'), translate('was_asked_for'), translate('waiting_for_the_database_each_time'), translate('its_share_of_the_answer')]"
                             :rows="array_map(function (array $row) use ($ranking, $longest) {
                                 $time = InWords::lasting(seconds: ($row['db_ms_total'] ?? 0) / 1000);
                                 $asks = InWords::figure(value: round($row['queries_per_request'] ?? 0, 1));
                                 $tone = $row['suspect'] ? 'warn' : null;
                                 return [
                                     ['text' => $row['method'] . ' ' . \App\Services\Monitoring\ReadingNames::address(route: $row['route']), 'small' => translate('channel_' . $row['channel'])],
                                     $ranking === 'by_db_time' ? ['text' => $time, 'share' => $row['db_ms_total'] / $longest * 100] : ['text' => $asks, 'share' => $row['queries_per_request'] / $longest * 100, 'tone' => $tone],
                                     $ranking === 'by_db_time' ? ['text' => $asks, 'tone' => $tone] : $time,
                                     InWords::figure(value: $row['hits']),
                                     InWords::took(milliseconds: $row['db_ms_per_request']),
                                     InWords::share(percent: $row['db_share_pct']),
                                 ];
                             }, $heavy[$ranking])" />
            </x-mon.fold>
        @endforeach
    @else
        <x-mon.fold :title="translate($heavyRankings['by_db_time'])" :said="InWords::missing(state: $heavy['state'] ?? null)"><x-mon.missing :state="$heavy['state'] ?? 'no_data'" :note="$heavy['note'] ?? null" :remedy="$heavy['remedy'] ?? null" /></x-mon.fold>
    @endif

    <x-mon.fold :title="translate('the_heaviest_tables')" :said="($tables['state'] ?? null) === 'ok' ? null : InWords::missing(state: $tables['state'] ?? null)">
        @if (($tables['state'] ?? null) === 'ok' && !empty($tables['rows']))
            @php $heaviest = max(1, (float) collect($tables['rows'])->max('total_mb')); @endphp
            <x-mon.table :columns="[translate('table'), translate('weight'), translate('of_it_its_index'), translate('about_how_many_rows')]"
                         :rows="array_map(fn (array $table) => [$table['table'] ?? '—', ['text' => $megabytes($table['total_mb']), 'share' => $table['total_mb'] / $heaviest * 100], $megabytes($table['index_mb']), $table['rows'] === null ? null : InWords::figure(value: $table['rows'])], $tables['rows'])" />
            <x-mon.server-says :note="$tables['note'] ?? null" :source="$tables['source'] ?? null" />
        @else
            <x-mon.missing :state="$tables['state'] ?? 'no_data'" :note="$tables['note'] ?? null" :remedy="$tables['remedy'] ?? null" />
        @endif
    </x-mon.fold>

    <x-mon.fold :title="translate('what_the_server_itself_counted')" :said="($digests['state'] ?? null) === 'ok' ? null : InWords::missing(state: $digests['state'] ?? null)">
        @if (($digests['state'] ?? null) === 'ok' && !empty($digests['rows']))
            <x-mon.table :columns="[translate('question'), translate('times_asked'), translate('usually_takes'), translate('rows_it_had_to_read')]"
                         :rows="array_map(fn (array $digest) => [$digest['statement'] === null ? translate('all_the_others') : ['text' => \Illuminate\Support\Str::limit($digest['statement'], 60), 'more' => $digest['statement']], $digest['calls'] === null ? null : InWords::figure(value: $digest['calls']), InWords::took(milliseconds: $digest['avg_ms']), $digest['rows_examined'] === null ? null : InWords::figure(value: $digest['rows_examined'])], $digests['rows'])" />
            <x-mon.server-says :source="$digests['source'] ?? null" />
        @else
            <x-mon.missing :state="$digests['state'] ?? 'no_data'" :note="$digests['note'] ?? null" :remedy="$digests['remedy'] ?? null" />
        @endif
    </x-mon.fold>

    @foreach ($panel['groups'] as $group)
        <x-mon.fold :title="translate('database_' . $group['key'])"><x-mon.readings :metrics="$group['metrics']" /></x-mon.fold>
    @endforeach
    @include('admin-views.monitoring.partials._unrendered')
</div>
