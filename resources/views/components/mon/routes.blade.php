@props([
    'rows',             // route, method, channel, hits, p50, p95, errors, error_rate, total_time_ms
    'by',               // what the bar measures: total_time | p95 | errors | hits
])
{{-- The addresses of the shop ranked by one question; the bar is that question, the figures beside it are the context. Each leads to its page in the manual of the developers. --}}
@php
    use App\Services\Monitoring\InWords;

    $field = ['total_time' => 'total_time_ms', 'p95' => 'p95', 'errors' => 'errors', 'hits' => 'hits'][$by] ?? 'hits';
    $most = max(1, (float) collect($rows)->max($field));
    $sum = max(1, (float) collect($rows)->sum($field));
    $channels = ['web' => 'channel_web', 'admin' => 'channel_admin', 'vendor' => 'channel_vendor', 'api' => 'channel_api'];
@endphp
<table {{ $attributes->merge(['class' => 'k-routes']) }}>
    <thead><tr><th>{{ translate('address') }}</th><th>{{ translate('routes_by_' . $by) }}</th><th>{{ translate('was_asked_for') }}</th><th>{{ translate('usually_takes') }}</th><th>{{ translate('one_in_20_takes_longer_than') }}</th><th>{{ translate('that_failed') }}</th></tr></thead>
    <tbody>
    @foreach ($rows as $row)
        <tr data-tone="{{ ['critical' => 'bad', 'warning' => 'warn'][$row['severity'] ?? ''] ?? 'well' }}">
            <th scope="row">
                @if ($row['route'] === '__other__')
                    {{ translate('all_other_addresses') }}
                @elseif (str_starts_with($row['route'], '__unmatched__'))
                    <bdi dir="ltr">{{ \App\Services\Monitoring\ReadingNames::address(route: $row['route']) }}</bdi> <small>{{ translate('no_page_lives_here') }}</small>
                @else
                    <a href="{{ route('admin.developer.lookup', ['path' => $row['route'], 'method' => $row['method']]) }}" dir="ltr"><small>{{ $row['method'] }}</small> {{ $row['route'] }}</a>
                @endif
                <span>{{ isset($channels[$row['channel']]) ? translate($channels[$row['channel']]) : $row['channel'] }}</span>
            </th>
            <td class="k-routes__bar" data-name="{{ translate('routes_by_' . $by) }}"><i style="--k-share: {{ round($row[$field] / $most * 100, 1) }}%" aria-hidden="true"></i><b>{{ match ($by) { 'total_time' => InWords::lasting(seconds: $row['total_time_ms'] / 1000), 'p95' => InWords::took(milliseconds: $row['p95']), default => InWords::figure(value: $row[$field]) } }}</b></td>
            <td data-name="{{ translate('was_asked_for') }}"><span class="k-num">{{ InWords::figure(value: $row['hits']) }}</span></td>
            <td data-name="{{ translate('usually_takes') }}">{{ InWords::took(milliseconds: $row['p50']) ?? '—' }}</td>
            <td data-name="{{ translate('one_in_20_takes_longer_than') }}">{{ InWords::took(milliseconds: $row['p95']) ?? '—' }}</td>
            <td data-name="{{ translate('that_failed') }}"><span class="k-num">{{ InWords::figure(value: $row['errors']) }}</span>@if ($row['errors'])<small class="k-num">{{ InWords::share(percent: $row['error_rate']) }}</small>@endif</td>
        </tr>
    @endforeach
    </tbody>
</table>
