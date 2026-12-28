{{-- A line of money over the period, over the one before it where that is known, in the currency that is open: $sold from WhatWasSoldOverTime, $called what it is, $nothing what is said where there is none. --}}
@php($drawn = $money->isMany() ? $sold : [...$sold, 'blocks' => array_values($sold['blocks'])])
<div class="k-report-sky" data-k-report-sky="{{ json_encode($drawn, JSON_UNESCAPED_UNICODE) }}"
     data-k-words="{{ json_encode(['name' => $called, 'orders' => translate('orders'), 'before' => translate('the_period_before'), 'nothing' => $nothing], JSON_UNESCAPED_UNICODE) }}">
    <div data-k-sky-field role="group" aria-label="{{ $called }}"></div>
    <ul class="k-legend" data-k-sky-legend><li><i class="k-key" style="--p-key: var(--p-sand)"></i>{{ $called }}</li><li data-k-sky-before hidden><i class="k-key k-key--level"></i>{{ translate('the_period_before') }}@if ($sold['period']['before']): {{ $sold['period']['before'] }}@endif</li></ul>
</div>
