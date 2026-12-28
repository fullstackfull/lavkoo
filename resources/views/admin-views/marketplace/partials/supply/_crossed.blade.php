{{-- A shop over one of its limits: the limit is a mark on the bar, and how far the shop is past it is seen. --}}
@php
    $isRate = in_array($b->metric, ['cancellation_rate', 'return_rate', 'refund_rate'], true);
    $longest = $isRate ? max(0.0001, (float) $b->threshold * 2, (float) $b->actual_value * 1.1) : 5;
    $said = $isRate ? $pct($b->actual_value) : number_format((float) $b->actual_value, 2);
    $asked = $isRate ? $pct($b->threshold) : number_format((float) $b->threshold, 1);
@endphp
<li @class(['is-back' => $b->status !== 'open'])>
    @include('admin-views.marketplace.partials._shop', ['shop' => $shops[$b->seller_id] ?? null, 'id' => $b->seller_id])
    <div class="k-crossed__how">
        <p><b>{{ translate($sayings[$b->metric] ?? $b->metric) }}: <span class="k-num">{{ $said }}</span></b><span>{{ translate($isRate ? 'may_be_at_most' : 'must_be_at_least') }}: <span class="k-num">{{ $asked }}</span></span></p>
        <i style="--k-is: {{ round(min(100, (float) $b->actual_value / $longest * 100), 1) }}%; --k-may: {{ round(min(100, (float) $b->threshold / $longest * 100), 1) }}%" aria-hidden="true"><u></u></i>
    </div>
    <p class="k-crossed__when">
        {{ translate('since') }}: {{ dateForItsReaders($b->created_at, 'j M Y') }}
        @if($b->status === 'cleared' && $b->cleared_at)<br>{{ translate('back_inside') }}: {{ dateForItsReaders($b->cleared_at, 'j M Y') }}@endif
    </p>
</li>
