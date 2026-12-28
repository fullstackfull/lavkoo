{{-- How much more or less than the days before: $delta as the service writes it ("+12.5%", "-1.9pt"), $improving says whether that is good. Nothing stands here where there is nothing to compare with. --}}
@if ($delta !== null)
    @php $isDown = str_starts_with($delta, '-'); @endphp
    <span class="k-change {{ (float) $delta === 0.0 ? '' : ($improving ? 'is-good' : 'is-bad') }}" data-k-tip="{{ translate('against_the_days_before') }}">
        <svg viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ (float) $delta === 0.0 ? 'M2 6h8' : ($isDown ? 'M6 1.5V10M2.5 6.5 6 10l3.5-3.5' : 'M6 10.5V2M2.5 5.5 6 2l3.5 3.5') }}"/></svg>
        <span>{{ str_replace(['pt', '-'], ['', '−'], $delta) }}</span>@if (str_ends_with($delta, 'pt')) <span>{{ translate('percentage_points') }}</span>@endif
        <span class="visually-hidden">{{ translate('against_the_days_before') }}</span>
    </span>
@endif
