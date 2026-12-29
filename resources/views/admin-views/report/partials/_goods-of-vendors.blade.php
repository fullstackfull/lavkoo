{{-- What the vendors brought in this period, and how far the platform has read it. --}}
@php
    $answers = ['active_product' => ['approved', 1], 'pending_product' => ['pending_Request', 2], 'rejected_product' => ['denied', 3], 'switched_off' => ['switched_off', 4]];
    $data['switched_off'] = max(0, $data['all_product'] - $data['active_product'] - $data['pending_product'] - $data['rejected_product']);
    $answered = array_sum(array_map(static fn (string $answer): int => (int) $data[$answer], array_keys($answers)));
@endphp
<x-k.pane class="k-paid k-paid--short" :title="translate('total_Vendor_Products')">
    <div class="k-paid__all"><b class="k-num">{{ number_format($data['all_product']) }}</b></div>
    <div class="k-ribbon" aria-hidden="true">
        @foreach ($answers as $answer => [$words, $slice])
            @if ($answered > 0 && $data[$answer] > 0)<i class="k-ribbon__part" data-k-slice="{{ $slice }}" style="--k-share: {{ round($data[$answer] / $answered * 100, 2) }}"></i>@endif
        @endforeach
    </div>
    <ul class="k-paid__ways">
        @foreach ($answers as $answer => [$words, $slice])
            <li data-k-slice="{{ $slice }}"><span>{{ translate($words) }}</span><b class="k-num">{{ number_format($data[$answer]) }}</b></li>
        @endforeach
    </ul>
</x-k.pane>
