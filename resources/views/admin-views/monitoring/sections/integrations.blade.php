{{--
    The houses this shop calls: a wall of ivory plates as they hang beside a front door, one for every house the code can call. A lamp says
    whether the shop has it switched on, the line under the name what it last answered. A house whose calls nobody writes down says so.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;
    use Illuminate\Support\Carbon;

    $recorder = $panel['recorder'];
    $services = $panel['services'];
    $operations = $panel['operations'];
    $catalogue = $panel['catalogue'];
    $probes = $panel['probes'];
    $webhooks = $panel['seller_webhooks'];
    $filters = $panel['filters'];
    $signs = ['payments' => 'card', 'shipping' => 'truck', 'messaging' => 'message', 'auth' => 'key', 'maps' => 'pin', 'ai' => 'sparkles', 'platform' => 'plug'];
    $called = collect($services['rows'] ?? [])->keyBy('service');
    $since = fn (?string $stamp): ?string => $stamp === null ? null : InWords::ago(seconds: abs(Carbon::parse($stamp)->diffInSeconds(now())));
    $goodAt = fn (array $row): ?string => $row['last_success_at'] ?? $row['last_ok_bucket_at'];
    $badAt = fn (array $row): ?string => $row['last_failure_at'] ?? $row['last_bad_bucket_at'];
    $answerOf = function (iterable $rows) use ($goodAt, $badAt, $since): array {
        $good = collect($rows)->map($goodAt)->filter()->max();
        $bad = collect($rows)->map($badAt)->filter()->max();

        return match (true) {
            $good === null && $bad === null => ['silent', translate('called_and_never_answered')],
            $bad !== null && ($good === null || $bad > $good) => ['bad', strtr(translate('last_call_did_not_succeed_:ago'), [':ago' => $since($bad)])],
            default => ['good', strtr(translate('last_answer_good_:ago'), [':ago' => $since($good)])],
        };
    };
    $plates = collect($catalogue['rows'])->map(function (array $house) use ($called, $answerOf): array {
        $rows = $called->only($house['recorded_as'])->values();
        [$state, $answer] = $rows->isEmpty() ? ['unwatched', translate('nobody_writes_its_answers_down')] : $answerOf($rows);

        return $house + ['state' => $state, 'answer' => $answer, 'calls' => $rows->sum('calls'), 'failures' => $rows->sum('failures')];
    });
    $strangers = $called->except($plates->flatMap(fn (array $plate) => $plate['recorded_as'])->all());
    $plates = $plates->sortBy(fn (array $plate) => [['bad' => 0, 'silent' => 1, 'good' => 2, 'unwatched' => 3][$plate['state']], $plate['enabled'] === true ? 0 : ($plate['enabled'] === null ? 1 : 2)])->values();
    $refusing = $plates->where('state', 'bad')->count() + $strangers->filter(fn (array $row) => $answerOf([$row])[0] === 'bad')->count();
    // Where nobody writes the answers down there is nothing to tell but whether it is switched on: said once for all of them, and never as a good answer.
    $quiet = $plates->where('state', 'unwatched')->groupBy(fn (array $plate) => $plate['enabled'] === null ? -1 : (int) $plate['enabled']);
    $plates = $plates->where('state', '!==', 'unwatched');
    $lamps = [1 => 'switched_on', 0 => 'switched_off', -1 => 'nobody_knows_whether_it_is_on'];
@endphp
<x-k.area name="machine-watch" script />

<section class="k-houses" aria-labelledby="k-houses-title">
    <header>
        <h2 id="k-houses-title">{{ match (true) { $refusing > 0 => strtr(translate('houses_our_last_call_did_not_reach_:count'), [':count' => $refusing]), $called->isEmpty() => translate('no_call_to_another_house_was_written_down'), default => translate('every_house_we_heard_of_answered_well') } }}</h2>
        <p>{{ strtr(translate('houses_this_shop_can_call_:all_heard_of_:heard'), [':all' => $catalogue['totals']['dependencies'], ':heard' => $catalogue['totals']['instrumented']]) }}</p>
    </header>
    @if ($plates->isNotEmpty() || $strangers->isNotEmpty())
    <ol>
        @foreach ($plates as $plate)
            @php $lamp = $plate['enabled'] === null ? -1 : (int) $plate['enabled']; @endphp
            <li data-answer="{{ $plate['state'] }}">
                <details>
                    <summary>
                        <span class="k-houses__sign" aria-hidden="true"><x-k.icon :name="$signs[$plate['category']] ?? 'link'" :size="22" /></span>
                        <b>{{ translate('house_' . $plate['key']) }}</b>
                        <span class="k-houses__answer">{{ $plate['answer'] }}</span>
                        <span class="k-houses__lamp" data-lamp="{{ $lamp }}">{{ translate($lamps[$lamp]) }}</span>
                    </summary>
                    <div>
                        <p>{{ translate('what_for_' . $plate['key']) }}</p>
                        @if ($plate['recorded'])<p>{{ strtr(translate('calls_:calls_not_through_:failed'), [':calls' => InWords::figure(value: $plate['calls']), ':failed' => InWords::figure(value: $plate['failures'])]) }}</p>@endif
                        <x-mon.server-says :note="implode(' ', array_filter([$plate['name'] . '.', $plate['detail'], $plate['enabled_detail'], $plate['client']]))" :remedy="$plate['recorded'] ? null : $plate['recorder']" :source="implode(', ', array_filter([$plate['seam'], $plate['enabled_source'], implode(', ', $plate['recorded_as'])]))" />
                    </div>
                </details>
            </li>
        @endforeach
        @foreach ($strangers as $row)
            @php [$state, $answer] = $answerOf([$row]); @endphp
            <li data-answer="{{ $state }}">
                <div>
                    <span class="k-houses__sign" aria-hidden="true"><x-k.icon name="link" :size="22" /></span>
                    <b><bdi dir="ltr">{{ $row['service'] }}</bdi></b>
                    <span class="k-houses__answer">{{ $answer }}</span>
                    <span class="k-houses__lamp" data-lamp="-1">{{ translate('a_house_not_on_the_list') }}</span>
                </div>
            </li>
        @endforeach
    </ol>
    @endif
    @if ($quiet->isNotEmpty())
        <div class="k-houses__quiet">
            <h3 class="k-title">{{ translate('services_whose_answers_nobody_writes_down') }}</h3>
            <p class="k-mr-lead">{{ translate('whether_they_answer_is_not_known_here_only_whether_they_are_switched_on') }}</p>
            <div>
                @foreach ([1, -1, 0] as $lamp)
                    @continue (!$quiet->has($lamp))
                    <section>
                        <h4 class="k-houses__lamp" data-lamp="{{ $lamp }}">{{ translate($lamps[$lamp]) }} <b class="k-num">{{ $quiet[$lamp]->count() }}</b></h4>
                        <ul>
                            @foreach ($quiet[$lamp] as $plate)
                                <li>
                                    <details>
                                        <summary><span class="k-houses__sign" aria-hidden="true"><x-k.icon :name="$signs[$plate['category']] ?? 'link'" :size="18" /></span><b>{{ translate('house_' . $plate['key']) }}</b><x-k.icon name="chevron-down" :size="16" /></summary>
                                        <div>
                                            <p>{{ translate('what_for_' . $plate['key']) }}</p>
                                            @if ($plate['recorded'])<p>{{ strtr(translate('calls_:calls_not_through_:failed'), [':calls' => InWords::figure(value: $plate['calls']), ':failed' => InWords::figure(value: $plate['failures'])]) }}</p>@endif
                                            <x-mon.server-says :note="implode(' ', array_filter([$plate['name'] . '.', $plate['detail'], $plate['enabled_detail'], $plate['client']]))" :remedy="$plate['recorded'] ? null : $plate['recorder']" :source="implode(', ', array_filter([$plate['seam'], $plate['enabled_source'], implode(', ', $plate['recorded_as'])]))" />
                                        </div>
                                    </details>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endforeach
            </div>
        </div>
    @endif
</section>

<ul class="k-warns">
    @foreach ($services['silent'] ?? [] as $silent)
        <li data-loud="warning"><b>{{ strtr(translate(':house_was_called_before_and_is_not_called_any_more'), [':house' => $silent['service']]) }}</b><span>{{ strtr(translate('calls_in_the_time_before_:count'), [':count' => InWords::figure(value: $silent['calls_previous'])]) }}</span></li>
    @endforeach
    @if ($recorder['state'] !== 'ok')
        <li data-loud="{{ in_array($recorder['state'], ['failed', 'collector_offline'], true) ? 'warning' : 'info' }}"><b>{{ translate($recorder['ever_recorded'] === false ? 'no_call_to_another_house_was_ever_written_down' : 'the_book_of_calls_is_not_being_written_at_the_moment') }}</b>
            @if ($recorder['newest_bucket_at'])<span>{{ strtr(translate('last_line_written_:ago'), [':ago' => $since($recorder['newest_bucket_at'])]) }}</span>@endif
            <x-mon.server-says :note="trim(($recorder['note'] ?? '') . ' ' . ($recorder['pipeline']['note'] ?? ''))" :remedy="$recorder['remedy'] ?? null" :source="$recorder['writer']" /></li>
    @endif
    @if ($catalogue['totals']['enabled_and_unmeasured'] > 0)
        <li data-loud="info"><b>{{ strtr(translate('houses_switched_on_and_not_watched_:count'), [':count' => $catalogue['totals']['enabled_and_unmeasured']]) }}</b><span>{{ translate('if_one_of_them_stopped_answering_this_page_would_not_know') }}</span><x-mon.server-says :note="$catalogue['matching']" :remedy="$catalogue['remedy'] ?? null" /></li>
    @endif
    @if (($catalogue['settings']['state'] ?? 'ok') !== 'ok')
        <li data-loud="warning"><b>{{ translate('the_settings_could_not_be_read_so_no_lamp_is_certain') }}</b><x-mon.server-says :note="$catalogue['settings']['note'] ?? null" /></li>
    @endif
</ul>

<div class="k-mr-folds">
    <x-mon.fold :title="translate('the_calls_themselves')" :said="$services['state'] === 'ok' ? InWords::figure(value: $services['totals']['calls']) : null" :open="$filters['narrowed']">
        @if ($services['state'] === 'ok' && !empty($services['rows']))
            @if ($panel['timeline']['state'] === 'ok')<x-mon.tide :range="$range" :chart="['points' => collect($panel['timeline']['points'])->map(fn (array $point) => ['t' => $point['t'], 'v' => $point['hits']] + $point)->all(), 'state' => 'ok', 'unit' => null]" :name="translate('calls_to_other_houses')" />@endif
            <x-mon.table :columns="[translate('house'), translate('calls'), translate('not_through'), translate('usual_answer_time'), translate('almost_always_within'), translate('slowest'), translate('last_good_answer'), translate('the_time_before')]" :rows="collect($services['rows'])->map(fn (array $row) => [
                $row['service'], InWords::figure(value: $row['calls']),
                ['text' => $row['failure_rate'] === null ? '—' : InWords::share(percent: $row['failure_rate']), 'tone' => $row['failures'] > 0 ? 'bad' : null, 'small' => implode(translate('list_comma'), array_filter([$row['timeouts'] ? strtr(translate('no_answer_in_time_:count'), [':count' => $row['timeouts']]) : null, $row['rate_limited'] ? strtr(translate('asked_too_often_:count'), [':count' => $row['rate_limited']]) : null, $row['server_errors'] ? strtr(translate('their_fault_:count'), [':count' => $row['server_errors']]) : null, $row['client_errors'] ? strtr(translate('our_fault_:count'), [':count' => $row['client_errors']]) : null]))],
                InWords::took(milliseconds: $row['avg_ms']), InWords::took(milliseconds: $row['p95_ms']), InWords::took(milliseconds: $row['max_ms']), $since($goodAt($row)) ?? translate('none_in_this_time'), InWords::figure(value: $row['calls_previous']),
            ])->all()" />
            @if ($services['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$services['state']" :title="translate('no_call_to_another_house_was_written_down')" :note="$services['note']" :remedy="$services['remedy'] ?? null" />
        @endif
        @if ($filters['available'] !== [])
            <form method="get" action="{{ route('admin.monitoring.section', ['section' => 'integrations']) }}" class="k-mr-sift">
                <input type="hidden" name="range" value="{{ $range }}">
                <label for="k-house">{{ translate('what_was_asked_of') }}</label>
                <select id="k-house" name="service" class="k-select">
                    <option value="all" @selected($filters['service'] === 'all')>{{ translate('every_house') }}</option>
                    @foreach ($filters['available'] as $available)<option value="{{ $available }}" @selected($filters['service'] === $available)>{{ $available }}</option>@endforeach
                </select>
                <button class="k-btn k-btn--secondary">{{ translate('filter') }}</button>
                @if ($filters['narrowed'])<a class="k-btn k-btn--ghost" href="{{ route('admin.monitoring.section', ['section' => 'integrations', 'range' => $range]) }}">{{ translate('every_house') }}</a>@endif
            </form>
        @endif
        @if ($operations['state'] === 'ok' && !empty($operations['rows']))
            <x-mon.table :columns="[translate('what_was_asked'), translate('calls'), translate('not_through'), translate('usual_answer_time'), translate('slowest')]" :rows="collect($operations['rows'])->map(fn (array $row) => [
                ['text' => $row['folded'] ? translate('everything_else_asked_of_it') : ($row['operation'] ?? '—'), 'small' => $row['service']], InWords::figure(value: $row['calls']), ['text' => $row['failure_rate'] === null ? '—' : InWords::share(percent: $row['failure_rate']), 'tone' => $row['failures'] > 0 ? 'bad' : null], InWords::took(milliseconds: $row['avg_ms']), InWords::took(milliseconds: $row['max_ms']),
            ])->all()" />
            @if ($operations['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
        @elseif ($services['state'] === 'ok' && !empty($services['rows']))
            <x-mon.missing :state="$operations['state']" :title="translate('nothing_was_asked_of_this_house')" :note="$operations['note']" :remedy="$operations['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('news_sent_to_the_programs_of_the_shops')" :said="$webhooks['state'] === 'ok' ? InWords::figure(value: $webhooks['endpoints']) : null">
        @if ($webhooks['state'] === 'ok')
            <dl class="k-alarm__facts">
                @foreach (['endpoints' => 'addresses_given_by_shops', 'active' => 'switched_on', 'auto_disabled' => 'switched_off_after_many_failures', 'waiting_to_retry' => 'waiting_for_another_try', 'failed' => 'given_up', 'sellers_affected' => 'shops_concerned'] as $key => $name)
                    <div><dt>{{ translate($name) }}</dt><dd class="k-num">{{ InWords::figure(value: $webhooks[$key]) }}</dd></div>
                @endforeach
            </dl>
            <p class="k-mr-lead">{{ translate('counted_as_it_stands_now_and_not_over_the_time_chosen_above') }}</p>
            <x-mon.server-says :note="$webhooks['note'] . ' ' . $webhooks['retry_sweep']" :source="$webhooks['source']" />
        @else
            <x-mon.missing :state="$webhooks['state']" :title="translate('the_shops_programs_could_not_be_read')" :note="$webhooks['note'] ?? null" :remedy="$webhooks['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('the_calls_the_watch_itself_makes')" :said="$probes['state'] === 'ok' ? count($probes['rows']) : null">
        @if ($probes['state'] === 'ok' && !empty($probes['rows']))
            <x-mon.table :columns="[translate('visit'), translate('how_many_times_so_far'), translate('went_well'), translate('usual_answer_time'), translate('the_last_time')]" :rows="collect($probes['rows'])->map(fn (array $probe) => [['text' => $probe['check_key'], 'small' => $probe['kind']], InWords::figure(value: $probe['runs']), ['text' => InWords::share(percent: $probe['success_rate']), 'share' => $probe['success_rate'] ?? 0, 'tone' => $probe['failing_runs'] > 0 ? 'bad' : null], InWords::took(milliseconds: $probe['avg_ms']), $since($probe['last_checked_at'])])->all()" />
            @if ($probes['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
        @else
            <x-mon.missing :state="$probes['state']" :title="translate('the_watch_visited_nobody_in_this_time')" :note="$probes['note']" :remedy="$probes['remedy'] ?? null" />
        @endif
    </x-mon.fold>
    <x-mon.fold :title="translate('what_is_measured_and_what_is_not')">
        <x-mon.readings :metrics="$panel['headline'] + $panel['unmeasured']['fields']" />
        <p class="k-mr-lead">{{ translate('no_key_and_no_password_of_a_house_is_ever_shown_on_this_page') }}</p>
        <x-mon.server-says :note="$panel['unmeasured']['note']" :source="$panel['unmeasured']['source']" />
        @foreach ($services['columns'] ?? [] as $column)<x-mon.server-says :note="$column['note']" :remedy="$column['remedy']" />@break @endforeach
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
