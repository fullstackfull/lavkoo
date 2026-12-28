{{--
    Errors: what broke, how often, and since when? Every kind of error is one sentence with the time it lived drawn beside it: from when it was first
    seen until it was last seen. The kind somebody opens stands above the others with its way through the code.
--}}
@php
    use App\Services\Monitoring\FaultInWords;
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;

    ['window' => $window, 'filters' => $filters, 'options' => $options, 'summary' => $summary, 'groups' => $groups, 'capture' => $capture] = $panel;
    $selected = $panel['selected'] ?? null;
    $pagination = $groups['pagination'] ?? null;
    $carried = array_filter(['range' => $range] + array_intersect_key($filters, array_flip(['q', 'status', 'severity', 'channel', 'release', 'route'])), fn ($value) => $value !== null && $value !== '');
    $linkTo = fn (array $extra = []): string => route('admin.monitoring.section', array_filter(array_merge(['section' => 'errors'], $carried, $extra), fn ($value) => $value !== null));
    $clearUrl = route('admin.monitoring.section', ['section' => 'errors', 'range' => $range]);
    $moment = fn (?array $at): ?string => $at === null ? null : InWords::ago(seconds: (int) $at['age_seconds']);
    $clock = fn (?array $at): ?string => $at === null ? null : dateForItsReaders(date: $at['at'], format: 'j M, H:i');
    $statuses = ['open' => translate('not_solved_yet'), 'resolved' => translate('solved'), 'ignored' => translate('left_as_it_is'), 'all' => translate('all_of_them')];
    $severityOf = fn (string $severity): string => match ($severity) { 'critical' => translate('log_critical'), 'error' => translate('log_error'), 'warning' => translate('log_warning'), 'info' => translate('log_info'), default => $severity };
    // A choice that came in the address stays a choice, also when this time holds none of it.
    $withCurrent = fn (array $values, ?string $current): array => $current === null || in_array($current, $values, true) ? $values : [...$values, $current];
    $choices = array_filter([
        'severity' => [translate('how_bad'), array_combine($values = $withCurrent($options['severities'] ?? [], $filters['severity']), array_map($severityOf, $values))],
        'channel' => [translate('in_which_part'), array_combine($values = $withCurrent($options['channels'] ?? [], $filters['channel']), array_map(fn (string $value) => ReadingNames::channel(channel: $value), $values))],
        'release' => [translate('in_which_release'), array_combine($values = $withCurrent($options['releases'] ?? [], $filters['release']), $values)],
    ], fn (array $choice) => count($choice[1]) > 0);
    $isOff = ($capture['collection_enabled'] ?? true) === false;
    $whole = max(1, (int) $window['minutes']) * 60;
    $place = fn (?array $at): float => $at === null ? 0 : max(0, min(100, 100 - $at['age_seconds'] / $whole * 100));
    $rows = collect($groups['rows'] ?? []);
    $most = max(1, (int) $rows->max(fn (array $row) => $row['occurrences_in_window'] ?? $row['occurrences_all_time']));
    $people = $summary['affected_users'] ?? null;
@endphp

@if ($isOff)<x-mon.missing state="collector_offline" :title="translate('errors_are_not_being_written_down_right_now')" remedy="MONITORING_ENABLED=true" />@endif

@if ($summary['state'] === 'ok' && $summary['groups'] > 0)
    <p class="k-broke">
        {{ strtr(translate('in_this_time_:kinds_kinds_of_errors_happened_:times'), [':kinds' => InWords::figure(value: $summary['groups']), ':times' => ($summary['occurrences']['state'] ?? '') === 'ok' ? InWords::counted(of: 'time', count: (int) $summary['occurrences']['value']) : '?']) }}
        <span>{{ strtr(translate('new_among_them_:count'), [':count' => InWords::figure(value: $summary['new_groups'])]) }}</span>
        @if (($people['state'] ?? '') === 'ok')<span>{{ strtr(translate('signed_in_people_who_met_one_:count'), [':count' => InWords::figure(value: $people['value'])]) }}</span>@endif
    </p>
@elseif ($summary['state'] !== 'ok')
    <x-mon.missing :state="$summary['state'] === 'unavailable' ? 'failed' : $summary['state']" :note="$summary['message'] ?? null" />
@endif

@if ($selected !== null)
    <section class="k-fault k-pane" id="mon-error-group" aria-labelledby="k-fault-title">
        <a class="k-btn k-btn--ghost k-btn--icon" href="{{ $linkTo() }}" aria-label="{{ translate('close') }}"><x-k.icon name="close" :size="18" /></a>
        @if ($selected['state'] !== 'ok')
            <x-mon.missing :state="$selected['state'] === 'unavailable' ? 'failed' : 'no_data'" :title="translate('this_error_is_not_kept_any_more')" :note="$selected['message'] ?? null" :remedy="$selected['remedy'] ?? null" />
        @else
            @php ['group' => $group, 'occurrences' => $occurrences] = $selected; $trace = $occurrences['stack_trace'] ?? null; @endphp
            <h2 id="k-fault-title">{{ FaultInWords::of(exception: $group['exception_class']) }}</h2>
            <p class="k-fault__message" dir="ltr" lang="en">{{ $group['message'] }}</p>
            <x-k.story>
                <x-k.moment icon="flag" :name="translate('seen_for_the_first_time')" :when="$clock($group['first_seen'])"><span>{{ $moment($group['first_seen']) }}</span>@if ($group['release'])<span>{{ translate('release') }} <bdi>{{ $group['release'] }}</bdi></span>@endif</x-k.moment>
                <x-k.moment icon="repeat" :name="strtr(translate('since_then_:times'), [':times' => InWords::counted(of: 'time', count: (int) $group['occurrences_all_time'])])">@if ($group['occurrences_in_window'] !== null)<span>{{ strtr(translate('in_this_time_:count'), [':count' => InWords::figure(value: $group['occurrences_in_window'])]) }}</span>@endif<span>{{ strtr(translate('signed_in_people_who_met_it_:count'), [':count' => InWords::figure(value: $group['affected_users_all_time'])]) }}</span></x-k.moment>
                <x-k.moment icon="clock" :state="$group['status'] === 'open' ? 'bad' : null" :name="translate('seen_for_the_last_time')" :when="$clock($group['last_seen'])"><span>{{ $moment($group['last_seen']) }}</span>@if ($group['last_release'] && $group['last_release'] !== $group['release'])<span>{{ translate('release') }} <bdi>{{ $group['last_release'] }}</bdi></span>@endif</x-k.moment>
            </x-k.story>
            <dl class="k-fault__where">
                <div><dt>{{ translate('state') }}</dt><dd>{{ $statuses[$group['status']] ?? $group['status'] }}</dd></div>
                <div><dt>{{ translate('how_bad') }}</dt><dd>{{ $severityOf($group['severity']) }}</dd></div>
                <div><dt>{{ translate('address') }}</dt><dd>@if ($group['route'])<bdi dir="ltr">{{ $group['route'] }}</bdi>@else{{ translate('outside_of_any_page') }}@endif <small>{{ ReadingNames::channel(channel: $group['channel']) }}</small></dd></div>
                @if ($group['file'])<div><dt>{{ translate('in_the_code') }}</dt><dd><bdi dir="ltr">{{ $group['file'] }}{{ $group['line'] ? ':' . $group['line'] : '' }}</bdi></dd></div>@endif
            </dl>
            <div class="k-mr-folds">
                <x-mon.fold :title="translate('the_way_that_led_there')" :open="$trace !== null">
                    @if ($trace !== null)
                        <pre class="k-mr-raw" dir="ltr">{{ $trace['text'] }}</pre>
                        <p class="k-mr-lead">{{ $trace['truncated'] ? translate('it_was_longer_and_is_cut_here') : '' }} {{ translate('passwords_and_names_are_covered_before_a_line_stands_here') }}</p>
                    @else
                        <x-mon.missing :state="($occurrences['state'] ?? '') === 'unavailable' ? 'failed' : 'no_data'" :title="translate('no_way_was_kept_for_this_time')" :note="$occurrences['message'] ?? null" />
                    @endif
                </x-mon.fold>
                <x-mon.fold :title="translate('each_time_it_happened')" :said="count($occurrences['rows'] ?? []) . (!empty($occurrences['limited']) ? '+' : '')">
                    @if (($occurrences['state'] ?? '') === 'ok')
                        <x-mon.table :columns="[translate('when'), translate('address'), translate('answer'), translate('with_what_people_come'), translate('the_flight_of_it'), translate('request')]"
                                     :rows="array_map(fn (array $row) => [
                                         $clock($row['at']),
                                         empty($row['route']) ? translate('outside_of_any_page') : ['text' => $row['route'], 'href' => route('admin.developer.lookup', array_filter(['path' => $row['route'], 'method' => $row['method'] ?? null])), 'small' => $row['method'] ?? null],
                                         $row['status'] ?? null,
                                         ['text' => ReadingNames::sender(name: $row['platform'] ?? null), 'small' => $row['app_version'] ?? null],
                                         empty($row['trace_id']) ? null : ['text' => substr($row['trace_id'], 0, 8), 'href' => route('admin.monitoring.section', ['section' => 'traces', 'trace' => $row['trace_id'], 'range' => $range]) . '#mon-trace'],
                                         $row['request_id'] ?? null,
                                     ], $occurrences['rows'])" />
                    @else
                        <x-mon.missing :state="($occurrences['state'] ?? '') === 'unavailable' ? 'failed' : 'no_data'" :note="$occurrences['message'] ?? null" :remedy="$occurrences['remedy'] ?? null" />
                    @endif
                </x-mon.fold>
            </div>
        @endif
    </section>
@endif

@if (($options['groups_in_window'] ?? 0) > 0 || $rows->isNotEmpty() || ($groups['reason'] ?? null) === 'filtered_out')
    <div class="k-diary-page">
        <form method="get" class="k-diary-ask" role="search">
            @foreach (array_filter(['range' => $range, 'status' => $filters['status'], 'route' => $filters['route']]) as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
            <label class="k-search"><x-k.icon name="search" :size="17" /><input type="search" name="q" class="k-input" value="{{ $filters['q'] }}" placeholder="{{ translate('a_word_of_the_error_or_an_address') }}" aria-label="{{ translate('a_word_of_the_error_or_an_address') }}"></label>
            @foreach ($choices as $name => [$title, $values])
                <select name="{{ $name }}" class="k-select" aria-label="{{ $title }}"><option value="">{{ $title }}</option>@foreach ($values as $value => $said)<option value="{{ $value }}" @selected($filters[$name] === (string) $value)>{{ $said }}</option>@endforeach</select>
            @endforeach
            <button type="submit" class="k-btn k-btn--primary">{{ translate('search') }}</button>
            @if (array_diff_key($carried, ['range' => 1]) !== ['status' => 'open'])<a class="k-btn k-btn--ghost" href="{{ $clearUrl }}">{{ translate('show_everything') }}</a>@endif
        </form>
        <nav class="k-diary-levels" aria-label="{{ translate('state') }}">
            @foreach ($statuses as $status => $said)<a href="{{ $linkTo(['status' => $status]) }}" @if ($filters['status'] === $status) aria-current="true" @endif>{{ $said }}@isset ($options['statuses'][$status]) <span class="k-num">{{ InWords::figure(value: $options['statuses'][$status]) }}</span>@endisset</a>@endforeach
        </nav>
        @if ($filters['route'])<p class="k-mr-lead">{{ translate('only_on_the_address') }} <bdi dir="ltr">{{ $filters['route'] }}</bdi> <a href="{{ $linkTo(['route' => null]) }}">{{ translate('all_addresses') }}</a></p>@endif
    </div>
@endif
@if (($options['state'] ?? 'ok') !== 'ok')<x-mon.missing state="failed" :title="translate('the_choices_could_not_be_read')" :note="$options['message'] ?? null" />@endif

@if ($groups['state'] === 'unavailable')
    <x-mon.missing state="failed" :title="translate('the_errors_could_not_be_read')" :note="$groups['message'] ?? null" :remedy="$groups['remedy'] ?? null" />
@elseif ($rows->isNotEmpty())
    <ol class="k-broken" aria-label="{{ translate('errors') }}">
        @foreach ($rows as $row)
            @php $times = $row['occurrences_in_window'] ?? $row['occurrences_all_time']; $isOlder = $row['first_seen'] !== null && $row['first_seen']['age_seconds'] > $whole; @endphp
            <li @if ($row['is_selected']) aria-current="true" @endif data-status="{{ $row['status'] }}">
                <span class="k-broken__times" style="--k-loud: {{ round(sqrt($times / $most), 2) }}"><b class="k-num">{{ InWords::figure(value: $times) }}</b><small>{{ countedWord(of: 'time', count: $times) }}</small></span>
                <div>
                    <h3><a href="{{ $linkTo(['group' => $row['id']]) }}#mon-error-group">{{ FaultInWords::of(exception: $row['exception_class']) }}</a>@if ($row['is_new'])<em>{{ translate('new') }}</em>@endif</h3>
                    <q dir="ltr" lang="en">{{ \Illuminate\Support\Str::limit($row['message'], 150) }}</q>
                    <p>
                        <span>{{ strtr(translate('began_:time'), [':time' => $moment($row['first_seen']) ?? translate('not_known')]) }}</span>
                        <span>{{ strtr(translate('last_seen_:time'), [':time' => $moment($row['last_seen']) ?? translate('not_known')]) }}</span>
                        @if ($row['route'])<bdi dir="ltr">{{ $row['route'] }}</bdi>@endif
                        @if ($row['affected_users_all_time'])<span>{{ strtr(translate('signed_in_people_who_met_it_:count'), [':count' => InWords::figure(value: $row['affected_users_all_time'])]) }}</span>@endif
                        @if ($row['status'] !== 'open')<span>{{ $statuses[$row['status']] ?? $row['status'] }}</span>@endif
                    </p>
                </div>
                <span class="k-broken__life" aria-hidden="true"><i class="{{ $isOlder ? 'is-older' : '' }}" style="--k-from: {{ round($place($row['first_seen']), 1) }}%; --k-to: {{ round(100 - $place($row['last_seen']), 1) }}%"></i></span>
            </li>
        @endforeach
    </ol>
    <div class="k-broken__scale" aria-hidden="true"><span>{{ InWords::ago(seconds: $whole) }}</span><span>{{ translate('right_now') }}</span></div>
    @if ($pagination && $pagination['pages'] > 1)
        <nav class="k-pager" aria-label="{{ translate('pages') }}">
            <span class="k-pager__info">{{ strtr(translate(':from_to_:to_of_:all'), [':from' => InWords::figure(value: $pagination['from']), ':to' => InWords::figure(value: $pagination['to']), ':all' => InWords::figure(value: $pagination['total'])]) }}</span>
            <div class="k-pager__controls">
                @if ($pagination['has_previous'])<a class="k-btn k-btn--secondary" href="{{ $linkTo(['page' => $pagination['page'] - 1]) }}">{{ translate('previous') }}</a>@endif
                @if ($pagination['has_next'])<a class="k-btn k-btn--secondary" href="{{ $linkTo(['page' => $pagination['page'] + 1]) }}">{{ translate('next') }}</a>@endif
            </div>
        </nav>
        @if (!empty($pagination['capped']) && $pagination['page'] >= $pagination['max_page'])<p class="k-mr-lead">{{ translate('older_ones_are_found_with_the_search') }}</p>@endif
    @endif
@elseif (!$isOff)
    @switch ($groups['reason'] ?? 'quiet_window')
        @case ('filtered_out')<x-k.empty icon="search" :title="translate('no_error_is_like_this')" :text="translate('there_are_others_in_this_time')"><x-slot:action><a class="k-btn k-btn--secondary" href="{{ $clearUrl }}">{{ translate('show_everything') }}</a></x-slot:action></x-k.empty>@break
        @case ('unreadable')<x-mon.missing state="failed" :title="translate('the_errors_could_not_be_read')" />@break
        @default
            <section class="k-whole k-pane k-night k-stage">
                <svg viewBox="0 0 120 60" aria-hidden="true"><path d="M4 56V36a56 32 0 0 1 112 0v20" /><path d="M22 56V38a38 23 0 0 1 76 0v18" /></svg>
                <div>
                    <h2>{{ ($groups['reason'] ?? null) === 'never_recorded' ? translate('no_error_was_ever_written_down') : translate('nothing_broke_in_this_time') }}</h2>
                    <p>{{ ($groups['reason'] ?? null) === 'never_recorded' ? translate('if_the_shop_has_been_open_for_long_look_whether_errors_reach_this_page') : InWords::range(range: $range) }}</p>
                    @if (($groups['reason'] ?? null) === 'never_recorded')<x-mon.server-says :remedy="$capture['remedy'] ?? null" />@endif
                </div>
            </section>
    @endswitch
@endif
@if (!empty($options['truncated']))<p class="k-mr-lead">{{ translate('this_time_holds_more_choices_than_the_lists_show') }}</p>@endif
<p class="k-mr-lead">{{ strtr(translate('an_error_is_kept_for_:time'), [':time' => InWords::counted(of: 'day', count: (int) $capture['retention_days'])]) }} <a href="{{ route('admin.monitoring.section', ['section' => 'logs']) }}">{{ translate('the_diary_of_the_shop') }}</a></p>
