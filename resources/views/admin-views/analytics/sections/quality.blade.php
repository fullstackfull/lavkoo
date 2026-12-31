{{-- Whether the figures can be believed. A collector that cannot tell of its own failure draws a flat line that everybody reads as a quiet week, so it answers for itself: what fell through the sieve and was
     counted, what stayed in it, what was written and what was lost, and whom nobody measured because they asked not to be. --}}
@php
    use App\Services\Analytics\Reporting\WordsOfTheVisits;

    $health = $data['health'];
    $isHealthy = $health['state'] === 'healthy';
    $failed = (int) ($health['write_failures'] ?? 0);
    $excluded = $data['excluded'];
    $ofCustomers = (int) ($excluded['counted_sessions'] ?? 0);
    $pipeline = $data['pipeline'] ?? ['state' => 'not_installed'];
    $kept = collect($excluded['rows'] ?? [])->where('sessions', '>', 0);
    $all = max(1, $ofCustomers + $kept->sum('sessions'));
    $lost = ($pipeline['state'] ?? '') === 'ok' ? $pipeline['events_dropped_buffer_full'] : 0;
@endphp
<section @class(['k-pane k-trust', 'is-sound' => $isHealthy, 'is-short' => $isHealthy && $failed > 0]) aria-label="{{ translate('collection_health') }}">
    <span class="k-trust__seal" aria-hidden="true"><x-k.icon :name="$isHealthy && $failed === 0 ? 'check' : 'alert'" :size="54" /></span>
    <div class="k-trust__said">
        <h2>{{ match (true) { !$isHealthy => translate('not_entirely'), $failed > 0 => translate('it_is_written_down_now_but_some_was_lost'), default => translate('yes_everything_is_being_written_down') } }}</h2>
        @isset($health['message_key'])<p>{{ translate($health['message_key']) }}</p>@endisset
        @if ($health['state'] === 'rollup_stale')<p>{{ strtr(translate('the_last_counting_was_:time_ago'), [':time' => $health['detail']]) }}</p>@elseif (!empty($health['detail']))<p><code dir="ltr">{{ $health['detail'] }}</code></p>@endif
    </div>
    <x-k.facts>
        @isset($health['last_event_at'])<div><dt>{{ translate('last_event') }}</dt><dd data-k-tip="{{ dateForItsReaders($health['last_event_at'], 'j F Y') }}" data-k-tip-note="{{ dateForItsReaders($health['last_event_at'], 'H:i:s') }}">{{ WordsOfTheVisits::howLongAgo($health['last_event_at']) }}</dd></div>@endisset
        @isset($health['last_rollup_at'])<div><dt>{{ translate('last_rollup') }}</dt><dd data-k-tip="{{ dateForItsReaders($health['last_rollup_at'], 'j F Y') }}" data-k-tip-note="{{ dateForItsReaders($health['last_rollup_at'], 'H:i:s') }}">{{ WordsOfTheVisits::howLongAgo($health['last_rollup_at']) }}</dd></div>@endisset
        @isset($health['write_failures'])<div><dt>{{ translate('failed_writes') }}</dt><dd @class(['is-less' => $health['write_failures'] > 0])>{{ number_format($health['write_failures']) }}</dd></div>@endisset
    </x-k.facts>
    @if (($health['write_failure_detail'] ?? null))<details class="k-trust__why"><summary>{{ translate('what_the_last_failure_said') }}<x-k.icon name="chevron-down" :size="14" /></summary><code dir="ltr">{{ $health['write_failure_detail'] }}</code></details>@endif
</section>

<section class="k-pane k-sieve" aria-label="{{ translate('traffic_excluded_from_every_figure') }}">
    <header class="k-pane__head"><h2 class="k-title">{{ translate('what_stays_in_the_sieve') }}</h2></header>
    @if ($kept->isEmpty())
        <x-k.empty icon="check-circle" :title="translate('nothing_was_excluded')" :text="translate('no_bot_or_staff_traffic_was_recorded_in_this_period')" />
    @else
        <div class="k-sieve__band" aria-hidden="true">
            <i style="--k-share: {{ max(1, 100 * $ofCustomers / $all) }}"></i>
            @foreach ($kept as $row)<i class="is-kept" style="--k-share: {{ max(1, 100 * $row['sessions'] / $all) }}"></i>@endforeach
        </div>
        <ul>
            <li><b class="k-num">{{ number_format($ofCustomers) }}</b><strong>{{ translate('counted_as_customers') }}</strong><small>{{ translate('visits') }}</small></li>
            @foreach ($kept as $row)
                <li class="is-kept"><b class="k-num">{{ number_format($row['sessions']) }}</b><strong>{{ $row['kind'] === 'bot' ? translate('bots') : translate('our_own_staff') }}</strong><small>{{ translate('visitors') }}: {{ number_format($row['visitors']) }}</small><small>{{ translate('pageviews') }}: {{ number_format($row['pageviews']) }}</small></li>
            @endforeach
        </ul>
        <p class="k-note">
            {{ translate('left_out_of_all_visits') }}: <bdi class="k-num">{{ percentInFigures(figure: $excluded['excluded_share']) }}</bdi>
            @if ($excluded['overlaps'] ?? false)<br><bdi class="k-num">{{ number_format($excluded['excluded_sessions']) }} – {{ number_format($excluded['excluded_sessions_upper']) }}</bdi>: {{ translate('a_range_because_a_visit_can_be_both_a_bot_and_staff') }}@endif
            <br>{{ translate('bots_and_staff_are_recorded_and_flagged_never_deleted_a_filter_nobody_can_measure_is_indistinguishable_from_one_that_has_stopped_working') }}
        </p>
    @endif
</section>

@if (($pipeline['state'] ?? '') === 'ok')
    @php($privacy = $pipeline['privacy'])
    <div class="k-visits__two is-even">
        <section class="k-pane k-checks">
            <header class="k-pane__head"><h2 class="k-title">{{ translate('the_pipeline_itself') }}</h2></header>
            <ul>
                <li><x-k.icon name="check-circle" :size="20" /><span>{{ translate('events_written') }}</span><b class="k-num">{{ number_format($pipeline['events_written']) }}</b></li>
                <li @class(['is-bad' => $lost > 0])><x-k.icon :name="$lost > 0 ? 'alert' : 'check-circle'" :size="20" /><span>{{ translate('dropped_buffer_full') }}</span><b class="k-num">{{ number_format($lost) }}@if ($lost > 0 && $pipeline['drop_share'] !== null) ({{ percentInFigures(figure: $pipeline['drop_share']) }})@endif</b></li>
                <li @class(['is-bad' => $pipeline['write_failed'] > 0])><x-k.icon :name="$pipeline['write_failed'] > 0 ? 'alert' : 'check-circle'" :size="20" /><span>{{ translate('write_failures') }}</span><b class="k-num">{{ number_format($pipeline['write_failed']) }}</b></li>
            </ul>
            <p class="k-note">{{ translate('these_counters_run_on_and_do_not_follow_the_chosen_days') }}</p>
            @if ($lost > 0)<p class="k-word k-word--danger">{{ translate('events_reached_the_recorder_and_were_thrown_away_because_one_request_produced_more_than_the_buffer_holds') }}. {{ translate('every_number_on_every_analytics_screen_is_short_by_that_much') }}.</p>@endif
        </section>
        <section class="k-pane k-checks">
            <header class="k-pane__head"><h2 class="k-title">{{ translate('visits_we_chose_not_to_measure') }}</h2></header>
            @if (!$privacy['respect_do_not_track'] && !$privacy['require_consent'])
                <ul><li><x-k.icon name="check-circle" :size="20" /><span>{{ translate('neither_privacy_control_is_switched_on') }}</span></li></ul>
                <p class="k-note">{{ translate('no_visit_is_being_refused_so_nothing_is_missing_from_the_figures_for_this_reason') }}</p>
            @else
                <ul>
                    @if ($privacy['respect_do_not_track'])<li><x-k.icon name="eye-off" :size="20" /><span>{{ translate('do_not_track') }}</span><b class="k-num">{{ number_format($privacy['do_not_track']) }}</b></li>@endif
                    @if ($privacy['require_consent'])<li><x-k.icon name="eye-off" :size="20" /><span>{{ translate('consent_not_given') }}</span><b class="k-num">{{ number_format($privacy['consent_not_given']) }}</b></li>@endif
                    <li><x-k.icon name="eye-off" :size="20" /><span>{{ translate('total_refused') }}</span><b class="k-num">{{ number_format($privacy['total']) }}</b></li>
                </ul>
                <p class="k-note">{{ translate('these_visits_were_deliberately_not_measured_they_are_the_reason_the_figures_are_lower_than_your_server_logs') }}.</p>
            @endif
        </section>
    </div>
@endif
@include('admin-views.analytics.sections._breakdown', ['breakdown' => $data['events'], 'title' => translate('what_is_being_recorded'), 'label' => translate('event'), 'dimension' => 'event', 'counts' => 'events', 'counted' => translate('times'), 'first' => 6, 'showEngagement' => false, 'showOrders' => false, 'showRevenue' => false])
