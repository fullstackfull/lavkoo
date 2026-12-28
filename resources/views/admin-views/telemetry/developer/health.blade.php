@php($range = $data['api']['range'] ?? (in_array(request()->query('range'), \App\Http\Controllers\Admin\Telemetry\DeveloperPortalController::RANGES, true) ? request()->query('range') : '24h'))
<nav class="k-segments k-manual__sift" data-k-segments aria-label="{{ translate('period') }}">
    @foreach (['1h' => translate('the_last_hour'), '24h' => translate('the_last_day'), '7d' => translate('the_last_7_days'), '30d' => translate('the_last_30_days')] as $value => $label)
        <a href="{{ route('admin.developer.section', ['section' => 'health', 'range' => $value]) }}" @if ($range === $value) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@if ($data['api']['measured'])
    <section class="k-pane k-page">
        <x-k.figures :rows="[
            ['label' => translate('calls'), 'value' => number_format($data['api']['requests'])],
            ['label' => translate('calls_a_minute'), 'value' => $data['api']['requests_per_minute']],
            ['label' => translate('failed'), 'value' => number_format($data['api']['errors']) . ' (' . $data['api']['error_rate'] . '%)'],
            ['label' => translate('95_of_100_answers_come_within'), 'value' => $data['api']['p95'] !== null ? number_format($data['api']['p95']) . ' ms' : '—'],
            ['label' => translate('99_of_100_answers_come_within'), 'value' => $data['api']['p99'] !== null ? number_format($data['api']['p99']) . ' ms' : '—'],
        ]" />
    </section>
    @if ($data['busiest'] !== [])
        <section class="k-pane k-reference">
            <h2>{{ translate('called_most') }}</h2>
            @foreach ($data['busiest'] as $endpoint)
                @include('admin-views.telemetry.developer._endpoint-row', ['endpoint' => $endpoint, 'usual' => $endpoint['auth']['required'] ? $endpoint['auth']['mechanism'] : (($endpoint['auth']['optional_auth'] ?? false) ? 'optional' : 'public')])
            @endforeach
        </section>
    @endif
@else
    <section class="k-pane"><x-k.empty scene="candle_out" :title="translate('no_call_has_been_counted')" :text="translate('no_call_has_been_counted_so_nothing_is_said_about_it')" /></section>
@endif
