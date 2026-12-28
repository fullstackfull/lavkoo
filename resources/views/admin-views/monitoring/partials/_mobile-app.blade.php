{{--
    One of the two apps, on its own telephone: the screen shows the version most people carry, and how many starts went without a crash.
    Beside it every version as a bar of its requests. What the shop counts itself and what the app tells about itself are kept apart.
    $panel: AndroidPanel or IosPanel. $phone: android or ios.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;

    $traffic = $panel['traffic'];
    $stability = $panel['stability'];
    $versions = $panel['versions'];
    $identification = $panel['identification'];
    $rows = collect($versions['rows'] ?? []);
    $carried = $rows->sortByDesc(fn (array $row) => [$row['requests'] ?? 0, $row['sessions'] ?? 0])->first();
    $most = max(1, (int) $rows->max('requests'));
    $asked = (int) ($traffic['totals']['requests'] ?? 0);
    $starts = (int) ($stability['totals']['sessions'] ?? 0);
    $fell = (int) ($stability['totals']['crashes'] ?? 0);
    $froze = (int) ($stability['totals']['anrs'] ?? 0);
    $whole = $starts === 0 ? null : max(0, 100 - $fell / $starts * 100);
    // A share is never rounded up to a whole hundred while an app fell down.
    $said = fn (?float $share): string => $share === null ? '—' : InWords::share(percent: floor($share * 10) / 10);
    $toneOf = fn (?float $share): ?string => $share === null ? null : ($share < 98 ? 'bad' : ($share < 99.5 ? 'warn' : null));
    $name = translate($phone === 'ios' ? 'the_app_for_iphone' : 'the_app_for_android');
    // A column nobody filled is left out: a row of dashes tells less than nothing.
    $told = fn (string $field): bool => $rows->contains(fn (array $row) => ($row[$field] ?? null) !== null);
    $columns = array_values(array_filter([
        ['version', fn (array $row) => $row['version']],
        $told('requests') ? ['requests', fn (array $row) => $row['requests'] === null ? '—' : ['text' => InWords::figure(value: $row['requests']), 'share' => $row['requests'] / $most * 100]] : null,
        $told('mean_ms') ? ['usual_answer_time', fn (array $row) => InWords::took(milliseconds: $row['mean_ms']) ?? '—'] : null,
        $told('error_rate') ? ['faults_of_the_shop', fn (array $row) => ['text' => InWords::share(percent: $row['error_rate']) ?? '—', 'tone' => ($row['error_rate'] ?? 0) > 0 ? 'bad' : null]] : null,
        $told('sessions') ? ['openings_of_the_app', fn (array $row) => InWords::figure(value: $row['sessions']) ?? '—'] : null,
        $told('crashes') ? ['fell_down', fn (array $row) => InWords::figure(value: $row['crashes']) ?? '—'] : null,
        $told('crash_free') ? ['without_falling_down', fn (array $row) => ['text' => $said($row['crash_free']), 'tone' => $toneOf($row['crash_free'])]] : null,
    ]));
    $line = fn (string $of): array => ['points' => collect($panel['timeline']['points'] ?? [])->map(fn (array $point) => ['t' => $point['t'], 'v' => $point[$of]])->all(), 'unit' => $of === 'avg_ms' ? 'ms' : null] + $panel['timeline'];
@endphp
<x-k.area name="machine-watch" script />

<section class="k-handset k-pane k-night k-stage" aria-labelledby="k-handset-title">
    <div class="k-handset__body" data-phone="{{ $phone }}" data-alive="{{ $carried === null ? 'no' : 'yes' }}">
        <i aria-hidden="true"></i>
        <div>
            @if ($carried !== null)
                <small>{{ translate('version') }}</small><b dir="ltr">{{ $carried['version'] }}</b><span>{{ translate('the_one_most_people_carry') }}</span>
            @else
                <x-k.icon name="phone" :size="30" /><span>{{ translate('no_version_was_heard_of') }}</span>
            @endif
        </div>
    </div>
    <div class="k-handset__told">
        <h2 id="k-handset-title">{{ match (true) { $traffic['state'] === 'failed' && $starts === 0 => strtr(translate('what_:app_asked_for_could_not_be_read'), [':app' => lcfirst($name)]), $asked === 0 && $starts === 0 => strtr(translate(':app_was_not_heard_of_in_this_time'), [':app' => lcfirst($name)]), $whole === null => strtr(translate(':app_does_not_say_whether_it_falls_down'), [':app' => $name]), $fell === 0 => strtr(translate(':app_did_not_fall_down_once'), [':app' => $name]), default => strtr(translate(':app_fell_down_:count'), [':app' => $name, ':count' => InWords::figure(value: $fell)]) } }}</h2>
        <p>{{ InWords::lately(range: $range) }}</p>
        @if ($starts > 0 || $asked > 0)
            <dl>
                @if ($starts > 0)
                    <div><dt>{{ translate('openings_of_the_app') }}</dt><dd class="k-num">{{ InWords::figure(value: $starts) }}</dd></div>
                    <div data-tone="{{ $toneOf($whole) }}"><dt>{{ translate('without_falling_down') }}</dt><dd class="k-num">{{ $said($whole) }}</dd></div>
                    <div data-tone="{{ $froze > 0 ? 'warn' : '' }}"><dt>{{ translate('froze') }}</dt><dd class="k-num">{{ InWords::figure(value: $froze) }}</dd></div>
                @endif
                @if ($traffic['state'] === 'ok')<div><dt>{{ translate('requests_to_the_shop') }}</dt><dd class="k-num">{{ InWords::figure(value: $asked) }}</dd></div>@endif
            </dl>
            @if ($stability['state'] !== 'ok')<x-mon.missing :state="$stability['state']" :title="translate('the_app_has_not_told_how_it_is')" :note="$stability['note']" :remedy="$stability['remedy']" />@endif
            @if ($traffic['state'] !== 'ok')<x-mon.missing :state="$traffic['state']" :title="translate('no_request_of_this_app_arrived')" :note="$traffic['note']" :remedy="$traffic['remedy']" />@endif
        @else
            <x-mon.missing :state="$traffic['state'] === 'ok' ? $stability['state'] : $traffic['state']" :title="translate('no_request_arrived_and_the_app_told_nothing_of_itself')" :note="implode(' ', array_filter([$traffic['note'], $stability['note']]))" :remedy="$traffic['remedy'] ?? $stability['remedy']" />
        @endif
    </div>
</section>

@if ($rows->isNotEmpty())
    <section aria-labelledby="k-versions-title">
        <h2 class="k-title" id="k-versions-title">{{ translate('the_versions_people_carry') }}</h2>
        <x-mon.table :columns="array_map(fn (array $column): string => translate($column[0]), $columns)" :rows="$rows->map(fn (array $row) => array_map(fn (array $column) => $column[1]($row), $columns))->all()" />
        @if ($versions['truncated'])<p class="k-mr-lead">{{ translate('only_the_first_stand_here') }}</p>@endif
        @if ($versions['folded_requests'] > 0)<p class="k-mr-lead">{{ strtr(translate('requests_of_rarer_versions_:count'), [':count' => InWords::figure(value: $versions['folded_requests'])]) }}</p>@endif
        <p class="k-mr-lead">{{ translate('a_version_with_starts_and_no_requests_fell_down_before_it_reached_the_shop_or_does_not_say_who_it_is') }}</p>
    </section>
@endif

@if ($panel['timeline']['state'] === 'ok')
    <div class="k-tides"><x-mon.tide :range="$range" :chart="$line('hits')" :name="translate('requests')" /><x-mon.tide :range="$range" :chart="$line('avg_ms')" :name="translate('usual_answer_time')" /></div>
@endif

<div class="k-mr-folds">
    @if ($panel['timeline']['state'] !== 'ok')
        <x-mon.fold :title="translate('requests_over_time')"><x-mon.missing :state="$panel['timeline']['state']" :title="translate('there_is_not_enough_for_a_line_yet')" :note="$panel['timeline']['note']" :remedy="$panel['timeline']['remedy']" /></x-mon.fold>
    @endif
    <x-mon.fold :title="translate('what_the_shop_counts_and_what_the_app_tells')">
        <x-mon.readings :metrics="array_filter($traffic['metrics'] ?? []) + ($stability['metrics'] ?? [])" />
        <p class="k-mr-lead">{{ translate('the_shop_counts_requests_itself_starts_and_falls_are_only_known_from_the_app') }}</p>
        <x-mon.server-says :note="implode(' ', array_filter([$traffic['note'], $stability['note'], $versions['note'], $panel['timeline']['note']]))" :remedy="$traffic['remedy'] ?? $versions['remedy']" :source="implode(', ', array_unique([$traffic['source'], $stability['source'], $versions['source']]))" />
    </x-mon.fold>
    <x-mon.fold :title="translate('how_the_shop_knows_it_is_this_app')">
        <p class="k-mr-lead">{{ translate('an_app_that_says_its_name_is_certain_everything_else_is_guessed_from_the_device') }}</p>
        <div dir="ltr" lang="en" class="k-handset__rules">
            <ol>@foreach ($identification['rules'] as $rule)<li data-certain="{{ $rule['certain'] ? 'yes' : 'no' }}"><b>{{ $rule['test'] }}</b><span>{{ $rule['outcome'] }}</span></li>@endforeach</ol>
        </div>
        <x-mon.readings :metrics="['attribution_split' => $identification['attribution_split']]" />
        <x-mon.server-says :note="$identification['caveat']" :remedy="$identification['remedy']" :source="$identification['source'] . ', ' . $identification['recorder']" />
    </x-mon.fold>
    <x-mon.fold :title="translate('for_whoever_builds_the_app')">
        <p class="k-mr-lead">{{ translate('what_the_app_has_to_send_so_that_this_page_can_count_it') }}</p>
        <pre class="k-shelf__script" dir="ltr">{{ $panel['reporting']['platform_header'] }}
{{ $panel['reporting']['version_header'] }}

{{ $panel['reporting']['health_endpoint'] }}
{{ $panel['reporting']['health_body'] }}</pre>
        <p class="k-mr-lead">{{ translate('only_counts_are_taken_no_name_no_device_and_no_text_of_a_fault') }}</p>
        <x-mon.server-says :note="'Known without a header: ' . $panel['reporting']['user_agent_fallback'] . '. A version matches ' . $identification['version_pattern'] . '.'" :source="$panel['reporting']['measured_by'] . ', ' . $panel['reporting']['reported_to']" />
    </x-mon.fold>
    <x-mon.fold :title="translate('what_is_measured_and_what_is_not')">
        <x-mon.readings :metrics="$panel['not_measured']['fields']" />
        <x-mon.server-says :note="$panel['not_measured']['note']" :source="$panel['not_measured']['source']" />
    </x-mon.fold>
    @include('admin-views.monitoring.partials._unrendered')
</div>
