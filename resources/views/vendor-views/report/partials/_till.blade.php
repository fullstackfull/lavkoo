{{-- The till of the shop: on its display what the orders came to, in its drawer a box for each way of paying, as full as what came in that way. --}}
@php
    $boxes = ['cash_payment' => ['cash_payments', 'cash'], 'digital_payment' => ['digital_payments', 'card'], 'wallet_payment' => ['wallet', 'wallet'], 'offline_payment' => ['offline_payments', 'transfer']];
@endphp
<section class="k-cashbox">
    <div class="k-cashbox__display">
        @foreach ($order_amount_blocks as $block)
            <div {{ $money->marks($block) }}>
                <h2>{{ translate('total_Order_Amount') }}</h2>
                <b>{{ orderMoney(order: $block, amount: $block['statistics']['due'] + $block['statistics']['settled']) }}</b>
                <dl>
                    <div><dt>{{ translate('due_Amount') }}<x-k.icon name="info" :size="14" tabindex="0" data-k-tip="{{ translate('the_ongoing_order_amount_will_be_shown_here') }}" /></dt><dd>{{ orderMoney(order: $block, amount: $block['statistics']['due']) }}</dd></div>
                    <div class="is-in"><dt>{{ translate('already_Settled') }}<x-k.icon name="info" :size="14" tabindex="0" data-k-tip="{{ translate('after_the_order_is_delivered_total_order_amount_will_be_shown_here') }}" /></dt><dd>{{ orderMoney(order: $block, amount: $block['statistics']['settled']) }}</dd></div>
                </dl>
            </div>
        @endforeach
    </div>
    <div class="k-cashbox__drawer">
        @foreach ($payment_blocks as $block)
            @php($most = max(0.01, ...array_map(static fn (string $way): float => (float) $block['statistics'][$way], array_keys($boxes))))
            <div class="k-cashbox__of" {{ $money->marks($block) }}>
                <ul>
                    @foreach ($boxes as $way => [$words, $look])
                        <li class="is-{{ $look }}" style="--k-full: {{ round(max(0, $block['statistics'][$way]) / $most * 100, 1) }}" @if (!(float) $block['statistics'][$way]) data-k-nothing @endif>
                            <span class="k-cashbox__box" aria-hidden="true"><i></i></span><span>{{ translate($words) }}</span><b>{{ orderMoney(order: $block, amount: $block['statistics'][$way]) }}</b>
                        </li>
                    @endforeach
                </ul>
                <p class="k-cashbox__sum">
                    <span>{{ translate('completed_payments') }}: <b>{{ orderMoney(order: $block, amount: $block['statistics']['total_payment']) }}</b></span>
                    <span @class(['is-back' => (float) $block['statistics']['return_amount']])>{{ translate('Returned_Amount') }}: <b>{{ orderMoney(order: $block, amount: $block['statistics']['return_amount']) }}</b></span>
                </p>
            </div>
        @endforeach
        <i class="k-cashbox__grip" aria-hidden="true"></i>
    </div>
</section>
