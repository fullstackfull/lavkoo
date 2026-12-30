{{--
    Queues: who stands in line, how long the first one has waited, and whether anybody serves. Three jobs that wait an hour are an outage, three
    thousand that move are a busy evening: so the first in line is lit, not the length of the line.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\MonitoringPermissionService;
    use App\Services\Monitoring\ReadingNames;

    $queues = $panel['queues'];
    $workers = $panel['workers'];
    $failures = $panel['failures'];
    $throughput = $panel['throughput'];
    $totals = $throughput['totals'];
    $mayRetry = $permissions->can(MonitoringPermissionService::SETTINGS);
    $figure = fn (int|float|null $value): ?string => $value === null ? null : InWords::figure(value: $value);
    $waited = fn (?int $seconds): ?string => $seconds === null ? null : InWords::lasting(seconds: $seconds);
    $isServed = $workers['verdict'] === 'consuming';
    $isAnybodyThere = collect($queues['rows'])->sum('pending') > 0;
    $rate = fn (float $value): string => $value > 0 && $value < .01 ? strtr(translate('less_than_:time'), [':time' => '0.01']) : InWords::figure(value: $value);
    // Columns that are empty for one reason say it once between them.
    $gaps = collect($queues['columns'])->map(fn (array $gap, string $column) => $gap + ['name' => ReadingNames::of(name: $column)])->groupBy(fn (array $gap) => $gap['state'] . ($gap['note'] ?? ''));
@endphp

@if (($panel['backend']['state'] ?? 'ok') !== 'ok')
    <x-mon.missing :state="$panel['backend']['state']" :title="translate('the_queue_cannot_be_read')" :note="$panel['backend']['note'] ?? null" :remedy="$panel['backend']['remedy'] ?? null" />
@endif

@if ($afterAnOrder = $panel['after_an_order'] ?? null)
    @if ($afterAnOrder['does'] === 'while_the_customer_waits')
        <x-mon.missing state="not_configured" :title="translate('who_orders_waits_until_the_letters_and_the_parcel_of_the_order_are_sent')" :remedy="translate('start_the_clock_of_the_shop_or_a_worker_so_that_nobody_waits')">
            <p><a href="{{ route('admin.monitoring.section', 'scheduler') }}">{{ translate('to_the_clock_of_the_shop') }}</a></p>
        </x-mon.missing>
    @else
        <p class="k-first__calm"><x-k.icon name="check" />{{ $afterAnOrder['does'] === 'by_the_clock'
            ? translate('the_letters_and_the_parcel_of_an_order_are_sent_by_the_clock_of_the_shop_within_a_minute')
            : translate('the_letters_and_the_parcel_of_an_order_are_sent_once_the_customer_has_the_answer') }}</p>
    @endif
    @if ($afterAnOrder['waiting'] > 0)
        <p class="k-mr-lead">{{ strtr(translate('orders_whose_letters_wait_for_the_clock_:count_the_first_for_:time'), [':count' => $figure($afterAnOrder['waiting']), ':time' => $waited($afterAnOrder['oldest_seconds']) ?? '—']) }}</p>
    @endif
@endif

<section class="k-queueing k-pane k-night k-stage" aria-labelledby="k-queueing-title">
    <header>
        <div>
            <h2 id="k-queueing-title">{{ match ($workers['verdict']) {
                'consuming' => translate('somebody_serves_the_queue'),
                'stalled' => translate('nobody_serves_the_queue'),
                'not_processing' => translate('no_worker_is_set_up_for_the_queue'),
                default => translate('whether_somebody_serves_the_queue_is_not_known'),
            } }}</h2>
            <p>{{ translate('letters_messages_and_the_work_after_an_order_stand_in_this_line') }}</p>
            @if ($workers['verdict'] === 'stalled' && $workers['process_count'])<p>{{ translate('workers_run_here_but_none_of_them_takes_from_this_line') }}</p>@endif
            <x-mon.server-says :note="$workers['note'] ?? null" :remedy="$workers['remedy'] ?? null" :source="$workers['source'] ?? null" />
        </div>
        @if ($throughput['state'] === 'ok')
            <p class="k-queueing__done"><b class="k-num">{{ $figure($totals['processed']) }}</b><span>{{ translate('done_in_this_time') }}</span>
                @if ($totals['failed'])<span>{{ strtr(translate(':count_of_them_failed'), [':count' => $figure($totals['failed'])]) }}</span>@endif</p>
        @endif
    </header>
    @foreach (array_slice($queues['rows'], 0, 8) as $row)
        @php
            $people = min(26, (int) $row['pending']);
            $more = (int) $row['pending'] - $people;
            $tone = match ($row['lag_state']) { 'critical' => 'bad', 'degraded' => 'warn', default => null };
        @endphp
        <article class="k-queue-line {{ $isServed && $row['paused'] !== true ? 'is-served' : '' }}" @if ($tone) data-tone="{{ $tone }}" @endif>
            <div class="k-queue-line__desk">
                <span aria-hidden="true"><x-k.icon :name="$row['paused'] === true ? 'pause' : ($isServed ? 'user' : 'moon')" :size="24" />@for ($person = 0; $person < min(4, (int) $row['reserved']); $person++)<svg viewBox="0 0 20 34"><use href="#k-person" /></svg>@endfor</span>
                <b><bdi>{{ $row['queue'] }}</bdi></b>
                <small>
                    @if ($row['paused'] === true)
                        {{ translate('paused') }}
                    @elseif ($row['reserved'] !== null)
                        {{ strtr(translate('being_served_:count'), [':count' => $figure($row['reserved'])]) }}
                    @endif
                    @if (($row['stuck_reserved'] ?? 0) > 0)<em>{{ strtr(translate('of_them_stuck_:count'), [':count' => $figure($row['stuck_reserved'])]) }}</em>@endif
                </small>
            </div>
            @if ($row['pending'] === null)
                <p class="k-queue-line__calm">{{ $row['in_backend'] ? InWords::missing(state: $queues['columns']['pending']['state'] ?? null) : translate('it_worked_in_this_time_and_is_not_in_the_list_now') }}</p>
            @elseif ($people === 0)
                <p class="k-queue-line__calm">{{ translate('nobody_waits') }}</p>
            @else
                <div class="k-queue-line__people">
                    @if ($row['oldest_wait_seconds'] !== null)<p class="k-queue-line__first"><b>{{ $waited($row['oldest_wait_seconds']) }}</b> <span>{{ translate('the_first_has_waited') }}</span></p>@endif
                    <div aria-hidden="true">@for ($person = 0; $person < $people; $person++)<svg viewBox="0 0 20 34"><use href="#k-person" /></svg>@endfor</div>
                    <p>{{ strtr(translate('in_line_:count'), [':count' => $figure($row['pending'])]) }}@if ($more > 0)<span>{{ strtr(translate('not_drawn_:count'), [':count' => $figure($more)]) }}</span>@endif
                        @if (($row['delayed'] ?? 0) > 0)<span>{{ strtr(translate('come_back_later_:count'), [':count' => $figure($row['delayed'])]) }}</span>@endif</p>
                </div>
            @endif
        </article>
    @endforeach
    @if (empty($queues['rows']))
        <x-mon.missing :state="$queues['state'] === 'ok' ? 'no_data' : $queues['state']" :title="translate('no_line_can_be_seen')" :note="$queues['note'] ?? null" :remedy="$queues['remedy'] ?? null" />
    @endif
    <svg class="k-queueing__shape" aria-hidden="true"><symbol id="k-person" viewBox="0 0 20 34"><circle cx="10" cy="6.4" r="5.6" /><path d="M1 32.5V22.4a9 9 0 0 1 18 0v10.1a1.5 1.5 0 0 1-1.5 1.5h-15A1.5 1.5 0 0 1 1 32.5Z" /></symbol></svg>
</section>

<section class="k-fallen" aria-labelledby="k-fallen-title">
    <header>
        <h2 class="k-title" id="k-fallen-title">{{ translate('left_the_line_without_being_done') }}</h2>
        <p>{{ translate('nobody_tries_them_again_until_you_say_so') }}</p>
    </header>
    @if ($failures['state'] === 'ok' && !empty($failures['rows']))
        <ol>
            @foreach ($failures['rows'] as $failure)
                @php $job = \Illuminate\Support\Str::headline(class_basename($failure['job'])); @endphp
                <li>
                    <svg viewBox="0 0 20 34" aria-hidden="true"><use href="#k-person" /></svg>
                    <div>
                        <b dir="auto">{{ $job }}</b>
                        <small>@if ($failure['failed_at'])<time>{{ dateForItsReaders(date: $failure['failed_at'], format: 'j M, H:i') }}</time>@endif<bdi>{{ $failure['queue'] }}</bdi></small>
                        @if (trim((string) $failure['exception'], " .") !== $job)<q dir="ltr" lang="en">{{ $failure['exception'] }}</q>@endif
                    </div>
                    @if ($mayRetry && !empty($failure['uuid']))
                        <div class="k-fallen__do">
                            <form method="POST" action="{{ route('admin.monitoring.failed-job', ['action' => 'retry', 'uuid' => $failure['uuid']]) }}">
                                @csrf
                                <button type="submit" class="k-btn k-btn--secondary k-btn--sm"><x-k.icon name="refresh" :size="14" />{{ translate('back_into_the_line') }}</button>
                            </form>
                            <details class="k-mr-sure">
                                <summary class="k-btn k-btn--ghost k-btn--sm">{{ translate('let_it_go') }}</summary>
                                <form method="POST" action="{{ route('admin.monitoring.failed-job', ['action' => 'discard', 'uuid' => $failure['uuid']]) }}">
                                    @csrf
                                    <p>{{ translate('it_is_deleted_and_never_done') }}</p>
                                    <button type="submit" class="k-btn k-btn--danger k-btn--sm">{{ translate('Yes_Delete') }}</button>
                                </form>
                            </details>
                        </div>
                    @endif
                </li>
            @endforeach
        </ol>
    @elseif ($failures['state'] === 'ok' || $failures['state'] === 'no_data')
        <p class="k-first__calm"><x-k.icon name="check" />{{ translate('no_work_was_left_undone') }}</p>
    @else
        <x-mon.missing :state="$failures['state']" :note="$failures['note'] ?? null" :remedy="$failures['remedy'] ?? null" />
    @endif
</section>

<section aria-labelledby="k-served-title">
    <h2 class="k-title" id="k-served-title">{{ translate('what_was_served_over_time') }}</h2>
    @if ($throughput['state'] === 'ok')
        <p class="k-mr-lead">{{ strtr(translate(':count_in_a_minute_and_each_took_:time'), [':count' => $rate((float) $totals['per_minute']), ':time' => InWords::took(milliseconds: $totals['avg_runtime_ms']) ?? '—']) }}</p>
    @endif
    @if (($panel['timeline']['points'] ?? []) !== [])
        <x-mon.sky :range="$range" :points="$panel['timeline']['points']" :name="translate('done')" back="errors" :back-name="translate('that_failed')" />
        @if (!empty($panel['timeline']['truncated']))<p class="k-mr-lead">{{ translate('this_time_holds_more_than_the_drawing_reads_so_it_ends_early') }}</p>@endif
    @else
        <x-mon.missing :state="($throughput['state'] === 'ok' ? null : $throughput['state']) ?? $panel['timeline']['state']" :title="translate('no_work_was_finished_in_this_time')" :note="$throughput['note'] ?? $panel['timeline']['note'] ?? null" :remedy="$throughput['remedy'] ?? null" />
    @endif
</section>

<div class="k-mr-folds">
    @if (!empty($queues['rows']))
        @php $longest = max(1, (int) collect($queues['rows'])->max('oldest_wait_seconds')); @endphp
        <x-mon.fold :title="translate('every_line_in_figures')" :said="count($queues['rows'])"
                    :lead="strtr(translate('a_wait_of_more_than_:warning_worries_and_more_than_:critical_needs_you'), [':warning' => $waited($panel['thresholds']['lag_warning_seconds']), ':critical' => $waited($panel['thresholds']['lag_critical_seconds'])])">
            <x-mon.table :columns="[translate('queue'), translate('the_first_has_waited'), translate('in_line'), translate('being_served'), translate('done_in_this_time'), translate('each_took'), translate('failed_in_one_day')]"
                         :rows="array_map(fn (array $row) => [
                             ['text' => $row['queue'], 'small' => $row['in_backend'] ? null : translate('it_worked_in_this_time_and_is_not_in_the_list_now')],
                             ['text' => $waited($row['oldest_wait_seconds']) ?? '—', 'share' => ($row['oldest_wait_seconds'] ?? 0) / $longest * 100],
                             ['text' => $figure($row['pending']), 'small' => ($row['delayed'] ?? 0) > 0 ? strtr(translate('come_back_later_:count'), [':count' => $figure($row['delayed'])]) : null],
                             ['text' => $figure($row['reserved']), 'small' => ($row['stuck_reserved'] ?? 0) > 0 ? strtr(translate('of_them_stuck_:count'), [':count' => $figure($row['stuck_reserved'])]) : null],
                             ['text' => $figure($row['processed']), 'small' => $row['processed'] ? strtr(translate(':count_in_a_minute'), [':count' => $rate((float) $row['per_minute'])]) . ($row['failed_in_window'] ? ' ' . strtr(translate(':count_of_them_failed'), [':count' => $figure($row['failed_in_window'])]) : '') : null],
                             InWords::took(milliseconds: $row['avg_runtime_ms']),
                             ['text' => $figure($row['failed_24h']), 'small' => $row['failed_total'] === null ? null : strtr(translate('in_all_:count'), [':count' => $figure($row['failed_total'])]), 'tone' => ($row['failed_24h'] ?? 0) > 0 ? 'bad' : null],
                         ], $queues['rows'])" />
            @foreach ($gaps as $sharing)
                <x-mon.missing :state="$sharing[0]['state']" :title="$sharing->pluck('name')->implode(translate('list_comma'))" :note="$sharing[0]['note'] ?? null" :remedy="$sharing[0]['remedy'] ?? null" />
            @endforeach
            @if (!empty($throughput['truncated']))<p class="k-mr-lead">{{ translate('there_are_more_lines_than_this_page_reads_so_the_sums_are_a_part') }}</p>@endif
        </x-mon.fold>
    @endif
    <x-mon.fold :title="translate('who_serves')" :said="$workers['process_count_known'] ? strtr(translate('running_on_this_server_:count'), [':count' => $figure($workers['process_count'])]) : InWords::missing(state: $workers['processes']?->state)"
                :lead="match (true) { !$workers['process_count_known'] => translate('the_programs_of_the_server_could_not_be_counted_so_there_may_be_workers'), $workers['process_count'] === 0 => translate('the_programs_were_counted_and_no_worker_is_among_them'), $workers['verdict'] === 'stalled' => translate('workers_run_here_but_none_of_them_takes_from_this_line'), default => translate('only_the_workers_of_this_server_are_counted') }">
        <x-mon.readings :metrics="array_filter(['workers_consuming' => $workers['consuming'], 'worker_processes' => $workers['processes']])" />
    </x-mon.fold>
    @if (!empty($panel['headline']))
        <x-mon.fold :title="translate('all_lines_together')"><x-mon.readings :metrics="$panel['headline']" />
            <x-mon.server-says :note="'connection: ' . ($panel['backend']['connection'] ?? '-') . ', driver: ' . ($panel['backend']['driver'] ?? '-')" :source="implode(', ', array_filter([$queues['source'] ?? null, $failures['source'] ?? null, $throughput['source'] ?? null]))" />
        </x-mon.fold>
    @endif
    @include('admin-views.monitoring.partials._unrendered')
</div>
