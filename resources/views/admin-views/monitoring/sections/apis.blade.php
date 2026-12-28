{{--
    APIs: which of the doors we keep for the apps does anybody use? Every version is a switchboard with one lamp for each of its addresses, lit when
    somebody called it in this time. A dark lamp is silence, and silence proves something only when calls were being written down at all.
--}}
@php
    use App\Services\Monitoring\InWords;
    use App\Services\Monitoring\ReadingNames;

    ['window' => $window, 'collection' => $collection, 'manifest' => $manifest, 'traffic' => $traffic, 'coverage' => $coverage, 'filters' => $filters, 'versions' => $versions, 'deprecated' => $deprecated, 'silent' => $silent, 'unmatched' => $unmatched] = $panel;
    $headline = $panel['headline'] ?? [];
    $read = fn (string $name): ?int => ($headline[$name] ?? null)?->isOk() ? (int) $headline[$name]->value : null;
    $known = $read('documented_api_endpoints');
    $called = $read('endpoints_called_in_this_window');
    $isProven = ($silent['proof']['state'] ?? null) === 'ok';
    $linkTo = fn (?string $version = null): string => route('admin.monitoring.section', array_filter(['section' => 'apis', 'range' => $range, 'version' => $version]));
    $portal = fn (string $path, ?string $method = null): string => route('admin.developer.lookup', array_filter(['path' => $path, 'method' => $method]));
    $title = fn (string $version): string => $version === 'unversioned' ? translate('without_a_version') : $version;
    $address = fn (array $row, ?string $method): array => [
        'text' => ReadingNames::address(route: $row['path']),
        'href' => ($row['linkable'] ?? true) ? $portal($row['path'], $method) : null,
        'small' => implode(translate('list_comma'), array_filter([$method, $row['summary'] ?? null, ($row['deprecated'] ?? false) ? translate('on_its_way_out') : null, ($row['in_manifest'] ?? true) === false ? translate('not_in_the_manual') : null])),
    ];
    $ranked = fn (array $rows, string $by): array => array_map(fn (array $row) => [
        $address($row, $row['method']),
        $title($row['version']),
        ['text' => $by === 'p95' ? InWords::took(milliseconds: $row['p95']) : InWords::figure(value: $row['hits']), 'share' => $row[$by] / max(1, max(array_column($rows, $by))) * 100],
        $by === 'p95' ? InWords::figure(value: $row['hits']) : InWords::took(milliseconds: $row['p95']),
        InWords::took(milliseconds: $row['avg']),
        InWords::took(milliseconds: $row['db_ms_avg']),
        InWords::lasting(seconds: $row['total_time_ms'] / 1000),
        ['text' => InWords::figure(value: $row['errors']), 'small' => $row['errors'] ? InWords::share(percent: $row['error_rate']) : null, 'tone' => ($row['severity'] ?? 'ok') === 'ok' ? null : 'bad'],
    ], $rows);
@endphp

<section class="k-board k-pane k-night k-stage" aria-labelledby="k-board-title">
    <header>
        <h2 id="k-board-title">{{ $known && $called !== null ? strtr(translate(':called_of_:all_doors_for_the_apps_were_used'), [':called' => InWords::figure(value: $called), ':all' => InWords::figure(value: $known)]) : translate('which_doors_were_used_is_not_known') }}</h2>
        <p>{{ InWords::range(range: $range) }}</p>
        @if ($filters['narrowed'])<a class="k-btn k-btn--secondary" href="{{ $linkTo() }}">{{ translate('all_versions') }}</a>@endif
    </header>
    @if ($versions['state'] === 'ok')
        <div class="k-board__fields">
            @foreach ($versions['rows'] as $row)
                @php
                    $all = (int) ($row['documented_endpoints'] ?? 0);
                    $lit = min($all, (int) ($row['endpoints_called'] ?? 0));
                    $isBad = ($row['severity'] ?? 'ok') !== 'ok';
                @endphp
                <a class="k-board__field {{ $filters['narrowed'] && $filters['version'] !== $row['version'] ? 'is-aside' : '' }}" href="{{ $linkTo($row['version']) }}" @if ($filters['version'] === $row['version']) aria-current="true" @endif style="--k-wide: {{ max(1, round(sqrt(max(1, $all)), 1)) }}" @if ($isBad) data-tone="bad" @endif>
                    <span class="k-board__name"><b dir="auto">{{ $title($row['version']) }}</b><span>{{ $row['hits'] === null ? InWords::missing(state: $traffic['state'] ?? 'no_data') : strtr(translate(':called_of_:all_used'), [':called' => InWords::figure(value: $row['endpoints_called']), ':all' => $row['documented_endpoints'] === null ? '?' : InWords::figure(value: $all)]) }}</span></span>
                    <span class="k-board__lamps" aria-hidden="true">@for ($lamp = 0; $lamp < $all; $lamp++)<i @if ($lamp < $lit) class="is-lit" @endif></i>@endfor</span>
                    <span class="k-board__said">
                        @if ($row['hits'])
                            <span>{{ strtr(translate('calls_:count'), [':count' => InWords::figure(value: $row['hits'])]) }}</span>
                            <span>{{ strtr(translate('usually_:time'), [':time' => InWords::took(milliseconds: $row['avg_ms'])]) }}</span>
                            @if ($row['errors'])<em>{{ strtr(translate('broke_off_:count'), [':count' => InWords::figure(value: $row['errors'])]) }}</em>@endif
                        @elseif ($row['hits'] !== null)<span>{{ translate('nobody_called') }}</span>@endif
                    </span>
                </a>
            @endforeach
        </div>
    @else
        <x-mon.missing :state="$versions['state']" :title="translate('which_doors_were_used_is_not_known')" :note="$versions['note'] ?? null" :remedy="$versions['remedy'] ?? null" />
    @endif
    @if ($collection['state'] !== 'ok')
        <p class="k-board__warn"><x-k.icon name="alert" :size="16" />{{ translate('calls_are_not_being_written_down_right_now_so_a_dark_lamp_proves_nothing') }}</p>
        <x-mon.server-says :note="$collection['note'] ?? null" :remedy="$collection['remedy'] ?? null" />
    @endif
    @if ($manifest['state'] !== 'ok')
        <p class="k-board__warn"><x-k.icon name="alert" :size="16" />{{ translate('the_manual_of_the_doors_cannot_be_read') }}</p>
        <x-mon.server-says :note="$manifest['note'] ?? null" :remedy="$manifest['remedy'] ?? null" />
    @endif
</section>

@if (($read('api_requests') ?? 0) > 0)
    <dl class="k-mr-facts">
        <div><dt>{{ translate('calls') }}</dt><dd>{{ InWords::figure(value: $read('api_requests')) }}</dd></div>
        <div><dt>{{ translate('one_in_20_takes_longer_than') }}</dt><dd>{{ InWords::took(milliseconds: $traffic['p95']) }}</dd></div>
        <div @if ($traffic['errors'] > 0) data-tone="bad" @endif><dt>{{ translate('the_shop_broke_off') }}</dt><dd>{{ InWords::share(percent: $traffic['error_rate']) }}</dd></div>
        <div><dt>{{ translate('turned_away') }}</dt><dd>{{ InWords::share(percent: $traffic['client_error_rate']) }}</dd></div>
    </dl>
@endif

<section aria-labelledby="k-api-busiest">
    <h2 class="k-title" id="k-api-busiest">{{ translate('called_most') }}@if ($filters['narrowed']) <bdi>{{ $title($filters['version']) }}</bdi>@endif</h2>
    @include('admin-views.monitoring.partials._doors', ['block' => $panel['busiest'], 'by' => 'hits', 'ranked' => $ranked])
</section>

<div class="k-mr-folds">
    <x-mon.fold :title="translate('kept_people_waiting_longest')" :said="$panel['slowest']['state'] === 'ok' ? count($panel['slowest']['rows']) : InWords::missing(state: $panel['slowest']['state'])">
        @include('admin-views.monitoring.partials._doors', ['block' => $panel['slowest'], 'by' => 'p95', 'ranked' => $ranked])
    </x-mon.fold>

    <x-mon.fold :title="translate('doors_nobody_used')" :said="$isProven ? InWords::figure(value: $silent['total'] ?? null) : translate('not_known')" :lead="$isProven ? translate('only_in_this_time_before_one_is_closed_the_manual_looks_back_thirty_days') : translate('calls_were_not_written_down_so_this_silence_proves_nothing')">
        @if ($silent['state'] === 'ok' && !empty($silent['rows']))
            <x-mon.table :columns="[translate('address'), translate('version'), translate('belongs_to'), translate('for_whom'), translate('who_may_call'), translate('calls_allowed_in_a_minute')]"
                         :rows="array_map(fn (array $row) => [
                             ['small' => implode(translate('list_comma'), array_filter([implode(' ', $row['methods']), $row['deprecated'] ? translate('on_its_way_out') : null]))] + $address($row, $row['methods'][0] ?? null),
                             $title($row['version']),
                             $row['group'],
                             ReadingNames::sender(name: $row['audience']),
                             match ($row['auth_required']) { null => null, true => translate('who_is_signed_in'), false => translate('sent_by_anybody') },
                             $row['rate_limit'] === null ? translate('no_limit') : InWords::figure(value: $row['rate_limit']),
                         ], $silent['rows'])" />
            @if ($silent['truncated'])<p class="k-mr-lead">{{ strtr(translate(':shown_of_:all_are_shown'), [':shown' => $silent['limit'], ':all' => InWords::figure(value: $silent['total'])]) }}</p>@endif
        @elseif ($silent['state'] === 'all_called')
            <p class="k-first__calm"><x-k.icon name="check" :size="18" />{{ translate('every_door_was_used_in_this_time') }}</p>
        @else
            <x-mon.missing :state="$silent['state']" :note="$silent['note'] ?? null" :remedy="$silent['remedy'] ?? null" />
        @endif
    </x-mon.fold>

    <x-mon.fold :title="translate('doors_on_their_way_out')" :said="count($deprecated['rows'] ?? []) ?: translate('none')" :tone="($deprecated['still_called'] ?? 0) > 0 ? 'warn' : null">
        @if ($deprecated['state'] === 'ok' && !empty($deprecated['rows']))
            <p class="k-mr-lead">{{ $deprecated['still_called'] === null ? translate('calls_were_not_written_down_so_this_silence_proves_nothing') : strtr(translate('still_called_and_not_to_be_closed_yet_:count'), [':count' => InWords::figure(value: $deprecated['still_called'])]) }}</p>
            <x-mon.table :columns="[translate('address'), translate('version'), translate('was_asked_for'), translate('that_failed'), translate('one_in_20_takes_longer_than'), translate('on_its_way_out_since'), translate('is_closed_on'), translate('use_instead')]"
                         :rows="array_map(fn (array $row) => [
                             $address($row, $row['methods'][0] ?? null),
                             $title($row['version']),
                             match ($row['still_called']) { true => ['text' => InWords::figure(value: $row['hits']), 'tone' => 'warn'], false => translate('nobody_called'), default => translate('not_known') },
                             $row['error_rate'] === null ? null : InWords::share(percent: $row['error_rate']),
                             InWords::took(milliseconds: $row['p95']),
                             $row['deprecated_since'],
                             $row['sunset_at'],
                             $row['replaced_by'] ?: translate('nothing_named_yet'),
                         ], $deprecated['rows'])" />
            @if ($deprecated['truncated'])<p class="k-mr-lead">{{ strtr(translate('only_the_first_:count_are_shown'), [':count' => $deprecated['limit']]) }}</p>@endif
        @elseif ($deprecated['state'] === 'none_deprecated')
            <p class="k-first__calm"><x-k.icon name="check" :size="18" />{{ translate('no_door_is_to_be_closed') }}</p>
        @else
            <x-mon.missing :state="$deprecated['state']" :note="$deprecated['note'] ?? null" :remedy="$deprecated['remedy'] ?? null" />
        @endif
    </x-mon.fold>

    <x-mon.fold :title="translate('knocked_where_no_door_is')" :said="$isProven || !empty($unmatched['hits']) ? InWords::figure(value: $unmatched['hits'] ?? 0) : translate('not_known')">
        @if ($unmatched['state'] === 'ok' && !empty($unmatched['rows']))
            <p class="k-mr-lead">{{ translate('an_address_that_was_removed_or_never_was_and_somebody_still_calls_it') }}</p>
            <x-mon.table :columns="[translate('address'), translate('was_asked_for'), translate('that_failed'), translate('one_in_20_takes_longer_than')]" :rows="array_map(fn (array $row) => [$address($row, $row['method']), InWords::figure(value: $row['hits']), InWords::figure(value: $row['errors']), InWords::took(milliseconds: $row['p95'])], $unmatched['rows'])" />
        @elseif ($unmatched['state'] === 'no_data')
            <p class="k-first__calm"><x-k.icon name="check" :size="18" />{{ translate('every_call_found_its_door') }}</p>
        @else
            <x-mon.missing :state="$unmatched['state']" :note="$unmatched['note'] ?? null" />
        @endif
    </x-mon.fold>

    <x-mon.fold :title="translate('every_version_in_figures')" :lead="translate('the_mean_of_a_version_is_exact_its_slowest_door_is_named_because_the_slow_ones_cannot_be_added_up')">
        @if ($versions['state'] === 'ok')
            <x-mon.table :columns="[translate('version'), translate('doors'), translate('used'), translate('never_used'), translate('calls'), translate('that_failed'), translate('turned_away'), translate('on_average'), translate('its_slowest_door')]"
                         :rows="array_map(fn (array $row) => [
                             $title($row['version']),
                             InWords::figure(value: $row['documented_endpoints']),
                             ['text' => InWords::figure(value: $row['endpoints_called']), 'small' => ($row['endpoints_called_undocumented'] ?? 0) ? strtr(translate('not_in_the_manual_:count'), [':count' => $row['endpoints_called_undocumented']]) : null],
                             InWords::figure(value: $row['endpoints_silent']),
                             ['text' => InWords::figure(value: $row['hits']), 'small' => $row['share'] === null ? null : InWords::share(percent: $row['share'])],
                             $row['error_rate'] === null ? null : InWords::share(percent: $row['error_rate']),
                             $row['client_error_rate'] === null ? null : InWords::share(percent: $row['client_error_rate']),
                             InWords::took(milliseconds: $row['avg_ms']),
                             $row['worst_p95_ms'] === null ? null : ['text' => InWords::took(milliseconds: $row['worst_p95_ms']), 'small' => $row['worst_p95_path']],
                         ], $versions['rows'])" />
        @endif
        @if (!empty($headline))<x-mon.readings :metrics="$headline" />@else<x-mon.missing :state="$traffic['state'] ?? 'no_data'" :note="$traffic['note'] ?? null" :remedy="$traffic['remedy'] ?? null" />@endif
        @if (($coverage['state'] ?? '') === 'partial')<x-mon.server-says :note="$coverage['note']" />@endif
    </x-mon.fold>

    <x-mon.fold :title="translate('the_manual_of_the_doors')" :said="InWords::figure(value: $manifest['total'])">
        <dl class="k-mr-facts">
            <div><dt>{{ translate('described_by_a_person') }}</dt><dd>{{ InWords::figure(value: $manifest['documented']) }}</dd></div>
            <div><dt>{{ translate('with_a_limit') }}</dt><dd>{{ InWords::figure(value: $manifest['rate_limited']) }}</dd></div>
            @if ($manifest['generated_at'])<div><dt>{{ translate('written_on') }}</dt><dd>{{ dateForItsReaders(date: $manifest['generated_at'], format: 'j M Y, H:i') }}</dd></div>@endif
            @if ($manifest['app_version'])<div><dt>{{ translate('release') }}</dt><dd>{{ $manifest['app_version'] }}</dd></div>@endif
        </dl>
        <a class="k-btn k-btn--secondary" href="{{ route('admin.developer.index') }}">{{ translate('open_the_manual') }}</a>
    </x-mon.fold>
</div>
