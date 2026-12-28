{{--
    Logs: what did the shop write in its diary? The diary is read as one: a day under its date, a line at its minute, the same line written many times
    only once. How loud a line is stands in the margin. What belongs to a line (its trace) unfolds under it.
--}}
@php
    use App\Services\Monitoring\InWords;

    ['channel' => $channel, 'files' => $files, 'file' => $file, 'scan' => $scan, 'filters' => $filters, 'entries' => $entries, 'counts' => $counts] = $panel;
    $carried = array_filter(['section' => 'logs', 'range' => $range, 'level' => $filters['level'], 'q' => $filters['q'], 'date' => $filters['date'], 'file' => $filters['file']], fn ($value) => $value !== null && $value !== '');
    $linkTo = fn (array $extra = []): string => route('admin.monitoring.section', array_filter(array_merge($carried, $extra), fn ($value) => $value !== null));
    $clearUrl = route('admin.monitoring.section', ['section' => 'logs', 'range' => $range]);
    $nameOf = fn (string $level): string => match ($level) {
        'emergency' => translate('log_emergency'), 'alert' => translate('log_alert'), 'critical' => translate('log_critical'), 'error' => translate('log_error'),
        'warning' => translate('log_warning'), 'notice' => translate('log_notice'), 'info' => translate('log_info'), 'debug' => translate('log_debug'), default => $level,
    };
    // A level somebody asked for stays, also when nothing of it was found: else it could not be taken back.
    $levels = array_values(array_filter($panel['levels'], fn (string $level) => ($counts[$level] ?? 0) > 0 || $filters['level'] === $level));
    $isFiltered = $filters['level'] !== null || $filters['q'] || $filters['date'];
    // Lines that say the same one after the other are one line, written so many times.
    $lines = [];
    foreach ($entries['items'] ?? [] as $entry) {
        $last = array_key_last($lines);
        if ($last !== null && $lines[$last]['message'] === $entry['message'] && $lines[$last]['level'] === $entry['level'] && $lines[$last]['date'] === $entry['date']) {
            $lines[$last]['times'][] = $entry['time'];
            continue;
        }
        $lines[] = $entry + ['times' => [$entry['time']]];
    }
    $days = collect($lines)->groupBy(fn (array $entry) => $entry['date'] ?? '', preserveKeys: true);
@endphp

<div class="k-diary-page">
    <form method="get" class="k-diary-ask" role="search">
        <input type="hidden" name="range" value="{{ $range }}">
        @if ($filters['level'])<input type="hidden" name="level" value="{{ $filters['level'] }}">@endif
        <label class="k-search"><x-k.icon name="search" :size="17" /><input type="search" name="q" class="k-input" value="{{ $filters['q'] }}" placeholder="{{ translate('a_word_of_the_line') }}" aria-label="{{ translate('a_word_of_the_line') }}"></label>
        <input type="date" name="date" class="k-input" value="{{ $filters['date'] }}" aria-label="{{ translate('the_day') }}">
        @if (count($files['items'] ?? []) > 1 || $filters['file'])
            <select name="file" class="k-select" aria-label="{{ translate('which_diary') }}">
                <option value="">{{ translate('the_newest_diary') }}</option>
                @foreach ($files['items'] as $item)<option value="{{ $item['name'] }}" @selected($filters['file'] === $item['name'])>{{ $item['name'] }}</option>@endforeach
            </select>
        @endif
        <button type="submit" class="k-btn k-btn--primary">{{ translate('search') }}</button>
        @if ($isFiltered || $filters['file'])<a class="k-btn k-btn--ghost" href="{{ $clearUrl }}">{{ translate('show_everything') }}</a>@endif
    </form>

    @if ($levels)
        <nav class="k-diary-levels" aria-label="{{ translate('how_loud') }}">
            <a href="{{ $linkTo(['level' => null]) }}" @if ($filters['level'] === null) aria-current="true" @endif>{{ translate('every_line') }}</a>
            @foreach ($levels as $level)<a href="{{ $linkTo(['level' => $level]) }}" data-level="{{ $level }}" @if ($filters['level'] === $level) aria-current="true" @endif><i aria-hidden="true"></i>{{ $nameOf($level) }} <span class="k-num">{{ InWords::figure(value: $counts[$level] ?? 0) }}</span></a>@endforeach
        </nav>
    @endif
    @if ($filters['file_rejected'])<p class="k-mr-warns" data-tone="warn">{{ translate('this_diary_is_not_here_so_the_newest_one_is_read') }}</p>@endif

    @if ($entries['state'] === 'ok' && $lines)
        <article class="k-diary k-pane">
            @foreach ($days as $day => $ofDay)
                <section>
                    <h2>{{ $day ? dateForItsReaders(date: $day, format: 'l j F') : translate('without_a_date') }}</h2>
                    <ol>
                        @foreach ($ofDay as $entry)
                            <li data-level="{{ $entry['level'] }}" data-tone="{{ ['critical' => 'bad', 'warning' => 'warn'][$entry['tone']] ?? 'calm' }}">
                                <time dir="ltr">{{ $entry['time'] ? substr($entry['time'], 0, 5) : '' }}</time>
                                <div>
                                    <p dir="ltr" lang="en">{{ $entry['message'] ?? translate('this_line_is_empty') }}</p>
                                    <small>
                                        <b>{{ $nameOf($entry['level']) }}</b>
                                        @if (count($entry['times']) > 1)<span data-k-tip="{{ implode('  ', array_slice($entry['times'], 0, 12)) }}">{{ strtr(translate('written_:times'), [':times' => InWords::counted(of: 'time', count: count($entry['times']))]) }}</span>@endif
                                        @if ($entry['correlation_id'])<span>{{ translate('belongs_to_request') }} <code dir="ltr">{{ $entry['correlation_id'] }}</code></span>@endif
                                        @if ($entry['request_id'] && $entry['request_id'] !== $entry['correlation_id'])<code dir="ltr">{{ $entry['request_id'] }}</code>@endif
                                    </small>
                                    @if ($entry['detail'])<details class="k-mr-says"><summary>{{ $entry['has_trace'] ? translate('the_way_that_led_there') : translate('what_belongs_to_it') }}</summary><pre class="k-mr-raw" dir="ltr">{{ $entry['detail'] }}</pre></details>@endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endforeach
            <footer>
                @if ($entries['capped'])<p>{{ strtr(translate('the_newest_:count_lines_are_shown_choose_a_day_for_older_ones'), [':count' => InWords::figure(value: $scan['cap_entries'])]) }}</p>
                @elseif ($entries['scan_capped'])<p>{{ strtr(translate('the_search_ended_after_:count_lines_choose_a_day_for_older_ones'), [':count' => InWords::figure(value: $entries['examined'])]) }}</p>
                @elseif (!($scan['reached_start'] ?? true))<p>{{ strtr(translate('only_the_last_:part_of_:whole_was_read'), [':part' => InWords::weighs(bytes: $scan['bytes_read']), ':whole' => InWords::weighs(bytes: $scan['bytes_total'])]) }}</p>@endif
                <p>{{ translate('passwords_and_names_are_covered_before_a_line_stands_here') }}</p>
            </footer>
        </article>
    @elseif ($entries['state'] === 'unrecognised')
        <x-mon.missing state="not_supported" :title="translate('this_file_is_not_a_diary_of_the_shop')" />
    @elseif (in_array($entries['state'], ['permission_denied', 'not_supported', 'failed'], true))
        <x-mon.missing :state="$entries['state']" :title="translate('the_diary_cannot_be_read')" :note="$channel['note'] ?? $file['note'] ?? $files['note'] ?? $entries['reason'] ?? null" :remedy="$channel['remedy'] ?? $file['remedy'] ?? $files['remedy'] ?? null" />
    @elseif (($entries['reason'] ?? null) === 'filtered_out')
        <x-k.empty icon="search" :title="translate('no_line_says_that')" :text="translate('the_diary_has_lines_but_none_like_this')"><x-slot:action><a class="k-btn k-btn--secondary" href="{{ $clearUrl }}">{{ translate('show_everything') }}</a></x-slot:action></x-k.empty>
    @else
        <x-k.empty icon="check" :title="translate('the_diary_is_empty')" :text="translate('nothing_happened_that_the_shop_writes_down')" />
    @endif

    <div class="k-mr-folds">
        <x-mon.fold :title="translate('all_diaries')" :said="InWords::figure(value: $files['total'] ?? null)" :lead="translate('a_diary_that_is_never_closed_fills_the_disk')">
            @if ($files['state'] === 'ok' && !empty($files['items']))
                <x-mon.table :columns="[translate('file'), translate('how_large'), translate('last_written'), translate('can_be_read')]"
                             :rows="array_map(fn (array $item) => [
                                 ['text' => $item['name'], 'href' => $item['readable'] ? $linkTo(['file' => $item['name']]) : null, 'small' => ($file['name'] ?? null) === $item['name'] ? translate('is_open_now') : null],
                                 InWords::weighs(bytes: $item['bytes']),
                                 $item['modified_at'] ? dateForItsReaders(date: $item['modified_at'], format: 'j M, H:i') : null,
                                 $item['readable'] ? translate('yes') : ['text' => translate('no'), 'tone' => 'warn'],
                             ], $files['items'])" />
            @else
                <x-mon.missing :state="$files['state'] === 'ok' ? 'no_data' : $files['state']" :note="$files['note'] ?? null" :remedy="$files['remedy'] ?? null" />
            @endif
        </x-mon.fold>
        <x-mon.fold :title="translate('what_the_shop_writes_down')" :said="$channel['state'] === 'ok' ? strtr(translate('from_:level_on'), [':level' => $nameOf($channel['level'])]) : null" :tone="empty($channel['never_written']) ? null : 'warn'">
            <dl class="k-mr-facts">
                @if (($file['state'] ?? null) === 'ok')<div><dt>{{ translate('last_written') }}</dt><dd>{{ InWords::ago(seconds: (int) round($file['age_minutes'] * 60)) }}</dd></div>@endif
                @if ($channel['state'] === 'ok')
                    <div><dt>{{ translate('kept_for') }}</dt><dd>{{ empty($channel['retention_days']) ? translate('ever') : InWords::counted(of: 'day', count: (int) $channel['retention_days']) }}</dd></div>
                    <div><dt>{{ translate('channel') }}</dt><dd><bdi>{{ $channel['name'] }}</bdi></dd></div>
                @endif
            </dl>
            @if (!empty($channel['never_written']))<p class="k-mr-lead">{{ translate('never_written_down') }} {{ implode(translate('list_comma'), array_map($nameOf, $channel['never_written'])) }}</p>@endif
            <x-mon.server-says :note="$channel['note'] ?? null" :remedy="$channel['remedy'] ?? (empty($channel['never_written']) ? null : 'LOG_LEVEL=debug')" :source="$channel['source'] ?? null" />
        </x-mon.fold>
    </div>
</div>
