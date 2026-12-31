@php
    $totals = $data['totals'];
    $visits = $totals['sessions'];
    $hasVisits = ($visits['value'] ?? 0) > 0 || ($visits['previous'] ?? 0) > 0;
@endphp
<section class="k-pane k-night k-stage k-day-stage" aria-label="{{ translate('the_period_at_a_glance') }}">
    @if ($hasVisits)
        <div class="k-day-stage__said">
            <h2>{{ translate('visits') }}</h2>
            <b class="k-day-stage__visits k-num" data-k-count="{{ $visits['value'] }}">{{ number_format($visits['value']) }}</b>
            <p>
                @if ($visits['change_pct'] === null){{ translate('no_baseline') }}
                @elseif ($visits['change_pct'] == 0){{ translate('as_many_as_before') }}
                @else
                    {{ $visits['change_pct'] > 0 ? translate('more_than_before_by') : translate('less_than_before_by') }} <bdi class="k-num">{{ percentInFigures(figure: abs($visits['change_pct'])) }}</bdi>
                @endif
            </p>
            <dl>
                <div><dt>{{ translate('visitors') }}</dt><dd class="k-num" data-k-metric="visitors">@if ($totals['visitors']['approximate'] ?? null)&ge;@endif{{ $totals['visitors']['value'] === null ? '—' : number_format($totals['visitors']['value']) }}</dd></div>
                <div><dt>{{ translate('pageviews') }}</dt><dd class="k-num" data-k-metric="pageviews">{{ number_format($totals['pageviews']['value']) }}</dd></div>
                <div class="is-lit"><dt>{{ translate('orders') }}</dt><dd class="k-num" data-k-metric="orders">{{ number_format($totals['orders']['value']) }}</dd></div>
            </dl>
        </div>
        <div class="k-day-stage__sky" data-k-visits-sky="{{ json_encode($data['sky'], JSON_UNESCAPED_UNICODE) }}"
             data-k-words="{{ json_encode(['visits' => translate('visits'), 'orders' => translate('orders'), 'whole' => translate($window->label())], JSON_UNESCAPED_UNICODE) }}">
            <div data-k-sky-field role="group" aria-label="{{ translate('visits_per_day') }}"></div>
            <ul class="k-legend">
                <li><i class="k-key" style="--p-key: var(--p-sand)"></i>{{ translate('visits') }}</li>
                @if ($data['sky']['before'])<li><i class="k-key k-key--level"></i>{{ translate('the_period_before') }}</li>@endif
                <li class="k-day-stage__part" data-k-part-said hidden></li>
            </ul>
        </div>
        @if ($totals['visitors']['approximate'] ?? null)
            <p class="k-day-stage__floor">{{ translate('app_visits_could_only_be_identified_by_network_so_devices_sharing_one_count_once') }}: {{ number_format($totals['visitors']['approximate']['sessions']) }} ({{ percentInFigures(figure: $totals['visitors']['approximate']['share_pct']) }})</p>
        @endif
    @else
        @include('admin-views.analytics.sections._empty', ['state' => $totals['state'] ?? 'no_traffic'])
    @endif
</section>

@if ($hasVisits)
    <div class="k-visits__two">
        @include('admin-views.analytics.partials._what-changed')
        @include('admin-views.analytics.partials._what-was-taken')
    </div>

    @include('admin-views.analytics.sections._funnel', ['funnel' => $data['funnel'], 'compact' => true])

    <div class="k-visits__three">
        @include('admin-views.analytics.partials._few', ['breakdown' => $data['sources'], 'title' => translate('where_visits_came_from'), 'dimension' => 'source', 'to' => 'acquisition'])
        @include('admin-views.analytics.partials._few', ['breakdown' => $data['pages'], 'title' => translate('most_visited_pages'), 'dimension' => 'path', 'to' => 'behaviour', 'counts' => 'pageviews'])
        @include('admin-views.analytics.partials._few', ['breakdown' => $data['devices'], 'title' => translate('devices'), 'dimension' => 'device', 'to' => 'audience', 'isWhole' => true])
    </div>
@endif

<p class="k-visits__else">
    {{ translate('this_counts_people_and_what_they_did') }}. {{ translate('measured_on_the_monitoring_page') }}:
    <a href="{{ route('admin.monitoring.section', ['section' => 'requests', 'range' => '24h']) }}">{{ translate('the_speed_of_the_server') }}</a>
    <a href="{{ route('admin.monitoring.section', ['section' => 'errors', 'range' => '24h']) }}">{{ translate('what_broke_down') }}</a>
</p>
