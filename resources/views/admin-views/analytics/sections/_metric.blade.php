{{-- One figure with what it was before. $metric from AnalyticsReporting::totals(), $label what it is called, $format money | duration | decimal, $suffix %.
     Sales in several currencies have no sum: each is said by itself. A figure that is a floor says so. --}}
@php
    $change = $metric['change_pct'] ?? $metric['change_points'] ?? null;
    $isInPoints = array_key_exists('change_points', $metric);
    $approximate = $metric['approximate'] ?? null;
    $byCurrency = $metric['by_currency'] ?? [];
@endphp
<div class="k-visits__figure" data-k-metric="{{ $label }}">
    <span class="k-visits__figure-name">{{ translate($label) }}</span>
    @if ($byCurrency)
        <span class="k-visits__sums">@foreach ($byCurrency as $taken)<b dir="ltr">{{ amountWithCode(amount: $taken['revenue'], currencyCode: $taken['currency_code']) }}</b>@endforeach</span>
        <small>{{ translate('totals_of_different_currencies_are_not_added') }}</small>
    @else
        <b class="k-num">@if ($approximate && $metric['value'] !== null)&ge;@endif{{ match (true) {
            $metric['value'] === null => '—',
            ($suffix ?? '') === '%' => percentInFigures(figure: $metric['value']),
            ($format ?? '') === 'money' => amountWithCode(amount: $metric['value'], currencyCode: $metric['currency_code'] ?? null),
            ($format ?? '') === 'duration' => gmdate((float) $metric['value'] >= 3600 ? 'H:i:s' : 'i:s', (int) $metric['value']),
            ($format ?? '') === 'decimal' => number_format((float) $metric['value'], 2),
            default => number_format((float) $metric['value']),
        } }}</b>
        <small @class(['is-more' => $change > 0, 'is-less' => $change < 0])>
            @if ($change === null){{ translate('no_baseline') }}@else<bdi>{{ ($change > 0 ? '+' : '') . $change . ($isInPoints ? '' : '%') }}</bdi>@if ($isInPoints) {{ translate('pts') }}@endif @endif
        </small>
    @endif
    @if ($approximate)
        <small>{{ translate('app_visits_could_only_be_identified_by_network_so_devices_sharing_one_count_once') }}: {{ number_format($approximate['sessions']) }} ({{ percentInFigures(figure: $approximate['share_pct']) }})</small>
    @endif
</div>
