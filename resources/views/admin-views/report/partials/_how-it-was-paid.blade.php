{{-- isWrittenOut: the sum of all payments to its last decimal. paidWords: what the sum of the ribbon is called where it is not the amount of the payments.
     How the orders were paid: one ribbon cut into the ways of paying, and each way with its sum. What went back to the customers is hatched. --}}
@php
    $ways = ['cash_payment' => ['cash_payments', 2], 'digital_payment' => ['digital_payments', 1], 'wallet_payment' => ['wallet', 3], 'offline_payment' => ['offline_payments', 4], 'return_amount' => ['Returned_Amount', 5]];
@endphp
<x-k.pane class="k-paid" :title="translate('payment_Statistics')">
    <div class="k-paid__all" data-k-paid-total>
        @foreach ($payment_blocks as $block)
            <div {{ $money->marks($block) }}><b dir="ltr">{{ ($isWrittenOut ?? false) ? orderMoney(order: $block, amount: $block['statistics']['total_payment'] ?? 0) : orderMoneyAbbreviated(order: $block, amount: $block['statistics']['total_payment'] ?? 0) }}</b>@if (count($payment_blocks) > 1)<span class="visually-hidden">{{ orderCurrencyCode(order: $block) }}</span>@endif</div>
        @endforeach
        <span>{{ translate($paidWords ?? 'payments_Amount') }}</span>
    </div>
    @foreach ($payment_blocks as $block)
        @php($paidInAll = array_sum(array_map(static fn (string $way): float => max(0.0, (float) ($block['statistics'][$way] ?? 0)), array_keys($ways))))
        <div class="k-ribbon" aria-hidden="true" {{ $money->marks($block) }}>
            @foreach ($ways as $way => [$words, $slice])
                @if ($paidInAll > 0 && ($block['statistics'][$way] ?? 0) > 0)
                    <i @class(['k-ribbon__part', 'is-hatched' => $way === 'return_amount']) data-k-slice="{{ $slice }}" style="--k-share: {{ round($block['statistics'][$way] / $paidInAll * 100, 2) }}" data-k-tip="{{ translate($words) }}" data-k-tip-note="{{ round($block['statistics'][$way] / $paidInAll * 100, 1) }}%"></i>
                @endif
            @endforeach
        </div>
    @endforeach
    <ul class="k-paid__ways" data-k-paid-ways>
        @foreach ($ways as $way => [$words, $slice])
            <li data-k-slice="{{ $slice }}">
                <span>{{ translate($words) }}</span>
                <span class="k-paid__sums">@foreach ($payment_blocks as $block)<b {{ $money->marks($block) }}>{{ orderMoney(order: $block, amount: $block['statistics'][$way] ?? 0) }}</b>@endforeach</span>
            </li>
        @endforeach
    </ul>
</x-k.pane>
