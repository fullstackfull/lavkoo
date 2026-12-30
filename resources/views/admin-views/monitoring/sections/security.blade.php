{{--
    The doors of the shop and who knocked: four doors, one for each way a request is turned away, with the number of knocks over it. A door
    nobody could count stands without a number. Below, what the hands inside did, told as the trail of the shop tells it, but without
    addresses and without the values that changed: this page never shows those.
--}}
@php
    use App\Models\AuditLog;
    use App\Services\Marketplace\TheTrailAsAStory;
    use App\Services\Monitoring\EventsInWords;
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;
    use App\Services\Monitoring\RulesInWords;
    use Illuminate\Support\Str;

    $collection = $panel['collection'];
    $refusals = $panel['refusals'];
    $sources = $panel['sources'];
    $credentials = $panel['credentials'];
    $volume = $panel['volume'];
    $activity = $panel['admin_activity'];
    $coverage = $panel['audit_coverage'];
    $signals = $panel['signals'];
    $occurrences = $panel['error_occurrences'];
    $wrong = collect($panel['installation'])->whereIn('state', ['bad', 'warning']);
    $at = fn (?string $stamp, string $format = 'j M, H:i'): string => $stamp === null ? '—' : dateForItsReaders(date: $stamp, format: $format);
    $knocks = collect($refusals['by_status'])->pluck('hits', 'status');
    $doors = [
        401 => ['knocked_without_a_key', 'nobody_was_signed_in_or_the_sign_in_had_run_out', 'lock'],
        403 => ['the_key_does_not_fit_this_door', 'known_and_still_not_allowed_in', 'eye-off'],
        419 => ['the_form_had_grown_old', 'the_page_stood_open_too_long_before_it_was_sent', 'clock'],
        429 => ['knocked_too_often', 'too_many_requests_in_a_short_time', 'bell'],
    ];
    $countOf = fn (int $status): ?int => $status === 429 ? $volume['throttled'] : $knocks->get($status);
    $saidOf = fn (int|string|null $status): string => isset($doors[$status]) ? translate($doors[$status][0]) : ($status ?? translate('it_was_not_reported'));
    $turned = $refusals['state'] === 'ok' ? (int) $refusals['total'] : null;
    $accounts = ['admin' => translate('admin'), 'seller' => translate('seller'), 'customer' => translate('customer')];
    $lineOf = fn (array $row): AuditLog => (new AuditLog())->forceFill(collect($row)->only(['action', 'actor_type', 'actor_id', 'actor_name', 'subject_type', 'subject_id'])->all() + ['created_at' => $row['occurred_at']]);
    $deeds = collect(TheTrailAsAStory::of(lines: collect($activity['rows'] ?? [])->map($lineOf)))->flatten(1);
    $fieldsOf = collect($activity['rows'] ?? [])->keyBy(fn (array $row) => $row['occurred_at'] . $row['action'] . $row['subject_id']);
    $fields = fn (AuditLog $line): array => $fieldsOf->get($line->getAttributes()['created_at'] . $line->action . $line->subject_id)['changed_fields'] ?? [];
    $namesOf = fn (AuditLog $line): string => collect($fields($line))->reject(fn ($field) => Str::endsWith((string) $field, ['updated_at', 'created_at', 'updated_by', 'created_by']))->map(fn ($field) => Str::startsWith((string) $line->action, 'monitoring.settings') ? RulesInWords::of(path: (string) $field) : TheTrailAsAStory::nameOf(field: (string) $field))->unique()->implode(translate('list_comma'));
    $sentence = fn (array $told): string => str_replace('_', ' ', implode(' ', array_filter([lcfirst((string) $told['deed']), lcfirst((string) $told['kind']), $told['kind'] && mb_strlen((string) $told['thing']) <= 40 && !preg_match('/^#[0-9a-f-]{16,}$/', (string) $told['thing']) ? $told['thing'] : null])));
    $neverWritten = array_keys(array_filter($coverage['families'] ?? [], static fn ($present) => $present === false));
@endphp
<x-k.area name="machine-watch" script />

<section class="k-gates k-pane k-night k-stage" aria-labelledby="k-gates-title">
    <header>
        <h2 id="k-gates-title">{{ match (true) { $turned === null => translate('who_knocked_could_not_be_counted'), $turned === 0 => translate('nobody_was_turned_away'), default => strtr(translate('turned_away_at_the_doors_:count'), [':count' => InWords::figure(value: $turned)]) } }}</h2>
        <p>{{ $turned && $refusals['rate_pct'] !== null ? strtr(translate(':share_of_all_requests_:lately'), [':share' => InWords::share(percent: $refusals['rate_pct']), ':lately' => lcfirst(InWords::lately(range: $range))]) : InWords::lately(range: $range) }}</p>
    </header>
    <ol>
        @foreach ($doors as $status => [$name, $meaning, $sign])
            @php $knocked = $countOf($status); @endphp
            <li data-knocked="{{ $knocked === null ? 'unknown' : ($knocked > 0 ? 'yes' : 'no') }}">
                <span class="k-gates__door" aria-hidden="true"><x-k.icon :name="$sign" :size="26" /></span>
                @if ($knocked !== null || $turned !== null)<b class="k-num">{{ $knocked === null ? '—' : InWords::figure(value: $knocked) }}</b>@endif
                <strong>{{ translate($name) }}</strong>
                <small>{{ translate($meaning) }}</small>
            </li>
        @endforeach
    </ol>
</section>

<ul class="k-warns">
    @foreach ($wrong as $point)
        <li data-loud="{{ $point['state'] === 'bad' ? 'critical' : 'warning' }}"><b>{{ $point['name'] }}</b><span>{{ $point['says'] }}@if ($point['step']) {{ $point['step'] }}@endif</span><x-mon.server-says :remedy="$point['remedy']" /></li>
    @endforeach
    @foreach ($panel['left_open'] ?? [] as $open)
        <li data-loud="{{ $open['loud'] }}"><b>{{ $open['title'] }}</b>@if ($open['text'] !== '' || $open['href'])<span>{{ $open['text'] }} @if ($open['href'])<a href="{{ $open['href'] }}">{{ $open['way'] }}</a>@endif</span>@endif<x-mon.server-says :remedy="$open['server']" /></li>
    @endforeach
    @if ($collection['state'] !== 'ok')
        <li data-loud="{{ $collection['state'] === 'failed' ? 'warning' : 'info' }}"><b>{{ translate('the_book_of_requests_does_not_answer_so_nothing_at_the_doors_is_counted') }}</b><x-mon.server-says :note="$collection['note']" :remedy="$collection['remedy'] ?? null" /></li>
    @elseif ($collection['range_exceeds_retention'])
        <li data-loud="info"><b>{{ strtr(translate('requests_are_only_kept_for_:time'), [':time' => InWords::lasting(seconds: $collection['retention_days'] * 86400)]) }}</b><x-mon.server-says :note="$collection['note']" /></li>
    @endif
    @if ($credentials['state'] === 'ok' && !empty($credentials['rows']))
        <li data-loud="warning"><b>{{ strtr(translate('wrong_passwords_written_down_:count'), [':count' => $credentials['truncated'] ? InWords::figure(value: count($credentials['rows'])) . '+' : InWords::figure(value: count($credentials['rows']))]) }}</b></li>
    @elseif ($credentials['state'] === 'failed')
        <li data-loud="info"><b>{{ translate('wrong_passwords_are_not_written_down_here') }}</b><span>{{ translate('a_request_turned_away_is_not_a_wrong_password') }}</span><x-mon.server-says :note="$credentials['note']" :remedy="$credentials['remedy'] ?? null" /></li>
    @endif
</ul>

<section aria-labelledby="k-hands-title">
    <h2 class="k-title" id="k-hands-title">{{ translate('what_the_hands_inside_did') }}</h2>
    @if ($activity['state'] === 'ok' && $deeds->isNotEmpty())
        <p class="k-mr-lead">{{ strtr(translate('deeds_:count_by_:hands_hands'), [':count' => InWords::figure(value: $activity['total']), ':hands' => InWords::figure(value: $activity['actors'])]) }}</p>
        <ol class="k-hands" data-k-named>
            @foreach ($deeds as $deed)
                @php $told = $deed['first']; $line = $told['line']; @endphp
                <li @if ($loop->index >= 10) data-k-later hidden @endif>
                    <span class="k-hands__who" aria-hidden="true"><x-k.icon :name="['admin' => 'user', 'seller' => 'store', 'customer' => 'user'][$line->actor_type] ?? 'cpu'" :size="17" /></span>
                    <p><b><bdi>{{ $told['who'] ?? translate('the_system_itself') }}</bdi></b> {{ $sentence($told) }}@if (!preg_match('/(created|added|deleted|removed)$/', (string) $line->action) && ($names = $namesOf($line)) !== '') <small>{{ strtr(translate('fields_changed_:names'), [':names' => $names]) }}</small>@endif
                        @if ($deed['more'] !== [])<small>{{ strtr(translate('and_the_same_again_:count'), [':count' => count($deed['more'])]) }}</small>@endif</p>
                    <time>{{ $at($line->getAttributes()['created_at']) }}</time>
                </li>
            @endforeach
        </ol>
        @if ($deeds->count() > 10)<button type="button" class="k-btn k-btn--ghost k-btn--sm" data-k-show-later>{{ strtr(translate('show_the_others_:count'), [':count' => $deeds->count() - 10]) }}</button>@endif
        @if ($activity['truncated'])<p class="k-mr-lead">{{ strtr(translate('only_the_newest_:count_are_told_here'), [':count' => $activity['limit']]) }}</p>@endif
    @else
        <x-mon.missing :state="$activity['state']" :title="translate('nobody_did_anything_that_is_written_down')" :note="$activity['note']" :remedy="$activity['remedy'] ?? null" />
    @endif
</section>

<div class="k-mr-folds">
    <x-mon.fold :title="translate('how_this_server_is_set_up')" :said="$wrong->isEmpty() ? translate('all_in_order') : $wrong->count()">
        <x-mon.table :columns="[translate('what_was_looked_at'), translate('what_was_found')]" :rows="collect($panel['installation'])->map(fn (array $point) => [$point['name'], $point['says']])->all()" />
        <p class="k-mr-lead">{{ translate('the_same_and_more_is_told_on_the_server_by') }} <code dir="ltr">php artisan shop:status</code></p>
    </x-mon.fold>
    <x-mon.fold :title="translate('which_addresses_were_knocked_at')" :said="$refusals['state'] === 'ok' ? count($refusals['rows']) : null">
        @if ($refusals['state'] === 'ok' && !empty($refusals['rows']))
            <x-mon.table :columns="[translate('address'), translate('why_it_stayed_shut'), translate('knocks'), translate('first_time'), translate('the_last_time')]" :rows="collect($refusals['rows'])->map(fn (array $row) => [
                ['text' => $row['path'] ?? '—', 'small' => ReadingNames::channel(channel: $row['channel'])], $saidOf($row['status']), ['text' => InWords::figure(value: $row['hits']), 'share' => $row['share_pct'] ?? 0], $at($row['first_at']), $at($row['last_at']),
            ])->all()" />
            @if ($refusals['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
            @if (!empty($refusals['by_user_type']))<x-mon.table :columns="[translate('who_was_turned_away'), translate('knocks')]" :rows="collect($refusals['by_user_type'])->map(fn (array $type) => [ReadingNames::sender(name: $type['user_type']), ['text' => InWords::figure(value: $type['hits']), 'share' => $type['share_pct'] ?? 0]])->all()" />@endif
        @else
            <x-mon.missing :state="$refusals['state']" :title="translate($refusals['state'] === 'ok' ? 'nobody_was_turned_away' : 'who_knocked_could_not_be_counted')" :note="$refusals['note']" :remedy="$refusals['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('from_where_they_knocked')" :said="$sources['state'] === 'ok' ? count($sources['rows']) : null">
        @if ($sources['state'] === 'ok' && !empty($sources['rows']))
            <x-mon.table :columns="[translate('a_mark_instead_of_the_address'), translate('knocks'), translate('at_how_many_doors'), translate('the_last_time')]" :rows="collect($sources['rows'])->map(fn (array $row) => [$row['short'], ['text' => InWords::figure(value: $row['refusals']), 'share' => $row['share_pct']], InWords::figure(value: $row['paths']), $at($row['last_at'])])->all()" />
            <p class="k-mr-lead">{{ strtr(translate('knocks_that_carry_no_mark_:count'), [':count' => InWords::figure(value: $sources['unattributed'])]) }}</p>
            @if ($sources['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$sources['state']" :title="translate('from_where_they_knocked_is_not_known')" :note="$sources['note']" :remedy="$sources['remedy'] ?? null" />
        @endif
        <p class="k-mr-lead">{{ translate('a_mark_stands_for_a_network_changes_every_night_and_cannot_be_turned_back_into_an_address') }}@if ($sources['window_crosses_midnight']) {{ translate('whoever_knocked_before_and_after_midnight_stands_here_twice') }}@endif</p>
    </x-mon.fold>
    <x-mon.fold :title="translate('where_somebody_knocked_too_often')" :said="$volume['throttled'] === null ? null : InWords::figure(value: $volume['throttled'])">
        @if ($volume['state'] === 'ok' && !empty($volume['rows']))
            <x-mon.table :columns="[translate('address'), translate('knocks'), translate('the_last_time')]" :rows="collect($volume['rows'])->map(fn (array $row) => [['text' => $row['path'] ?? '—', 'small' => ReadingNames::channel(channel: $row['channel'])], InWords::figure(value: $row['hits']), $at($row['last_at'])])->all()" />
            @if ($volume['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$volume['state']" :title="translate($volume['state'] === 'failed' ? 'who_knocked_could_not_be_counted' : 'nobody_knocked_too_often')" :note="$volume['note']" :remedy="$volume['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    @if ($credentials['state'] === 'ok' && !empty($credentials['rows']))
        <x-mon.fold :title="translate('wrong_passwords')" :said="count($credentials['rows'])">
            <x-mon.table :columns="[translate('at_what_time'), translate('who'), translate('what_happened')]" :rows="collect($credentials['rows'])->map(fn (array $row) => [$at($row['occurred_at']), $accounts[$row['subject_type'] ?? ''] ?? ($row['subject_type'] ?: '—'), translate($row['action'] === 'auth.locked_out' ? 'the_door_was_locked_for_a_while' : 'the_password_was_wrong')])->all()" />
        </x-mon.fold>
    @endif
    <x-mon.fold :title="translate('faults_that_were_a_shut_door')" :said="$occurrences['state'] === 'ok' ? count($occurrences['rows']) : null">
        @if ($occurrences['state'] === 'ok' && !empty($occurrences['rows']))
            <x-mon.table :columns="[translate('address'), translate('why_it_stayed_shut'), translate('who'), translate('at_what_time')]" :rows="collect($occurrences['rows'])->map(fn (array $row) => [['text' => $row['route'] ?? '—', 'small' => trim(($row['method'] ?? '') . ' ' . ReadingNames::channel(channel: $row['channel']))], $saidOf($row['status']), ['text' => ReadingNames::sender(name: $row['user_type']), 'small' => $row['platform'] === null ? null : ReadingNames::sender(name: $row['platform'])], $at($row['occurred_at'])])->all()" />
            @if ($occurrences['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$occurrences['state']" :title="translate('no_fault_was_a_shut_door')" :note="$occurrences['note']" :remedy="$occurrences['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('what_the_monitoring_wrote_down')" :said="$signals['state'] === 'ok' ? count($signals['rows']) : null">
        @if ($signals['state'] === 'ok' && !empty($signals['rows']))
            <x-mon.table :columns="[translate('what_happened'), translate('at_what_time')]" :rows="collect($signals['rows'])->map(fn (array $event) => [['text' => EventsInWords::said(title: $event['title'] ?? '—'), 'small' => $event['key'] === $event['title'] ? null : $event['key'], 'tone' => $event['severity'] === 'critical' ? 'bad' : null], $at($event['occurred_at'])])->all()" />
            @if ($signals['truncated'])<p class="k-mr-lead">{{ translate('only_the_newest_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$signals['state']" :title="translate('nothing_was_written_down')" :note="$signals['note']" :remedy="$signals['remedy'] ?? null" />
        @endif
        <p class="k-mr-lead">{{ translate('nobody_watches_for_a_break_in_here_so_none_would_be_written_down') }}</p>
    </x-mon.fold>
    <x-mon.fold :title="translate('what_is_written_down_and_what_is_not')">
        <x-mon.readings :metrics="$panel['headline']" />
        @if (!empty($activity['actions']))
            <x-mon.table :columns="[translate('deed'), translate('how_many_times_so_far')]" :rows="collect($activity['actions'])->map(fn (array $action) => [$action['action'], InWords::figure(value: $action['hits'])])->all()" />
            @if ($activity['actions_truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
        @endif
        @if (!empty($neverWritten))<p class="k-mr-lead">{{ strtr(translate('of_these_nothing_was_ever_written_down_:names'), [':names' => collect($neverWritten)->map(fn ($family) => translate(['authentication' => 'signing_in', 'access_control' => 'roles_and_rights', 'configuration' => 'changes_of_settings', 'monitoring' => 'the_monitoring'][$family] ?? 'other'))->implode(translate('list_comma'))]) }}</p>@endif
        <p class="k-mr-lead">{{ translate('addresses_and_the_values_that_changed_are_kept_but_never_shown_on_this_page') }}</p>
        <x-mon.server-says :note="$coverage['note'] ?? null" :remedy="$coverage['remedy'] ?? null" :source="implode(', ', array_keys($coverage['modules'] ?? []))" />
        @if ($coverage['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
