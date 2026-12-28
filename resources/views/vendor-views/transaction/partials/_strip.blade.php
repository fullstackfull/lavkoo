{{-- What the discounts cost the shop: one strip of coupons torn off the roll, and on it a coupon for each kind, as long as its part of the sum. --}}
@php
    $kinds = [
        'free_delivery' => ['free_Delivery', 'truck', null],
        'coupon_discount' => ['coupon_Discount', 'percent', translate('discount_on_purchase_and_first_order_coupon_amount_will_be_shown_here')],
        ...(collect($expense_blocks)->contains(static fn ($block): bool => $block['totals']['set_discount'] > 0) ? ['set_discount' => ['set_discount', 'gift', null]] : []),
    ];
@endphp
@foreach ($expense_blocks as $block)
    <section @class(['k-roll', 'is-blank' => !(float) $block['totals']['total_expense']]) {{ $money->marks($block) }}>
        <div class="k-roll__roll">
            <h2>{{ translate('total_Expense') }}<x-k.icon name="info" :size="15" tabindex="0" data-k-tip="{{ translate('free_delivery') }}, {{ translate('coupon_discount_will_be_shown_here') }}" /></h2>
            <b data-k-count="{{ $block['totals']['total_expense'] }}">{{ orderMoney(order: $block, amount: $block['totals']['total_expense']) }}</b>
        </div>
        <ul class="k-roll__coupons">
            @foreach ($kinds as $kind => [$words, $icon, $tip])
                <li style="--k-part: {{ max(0, (float) $block['totals'][$kind]) }}" @if (!(float) $block['totals'][$kind]) data-k-nothing @endif @if ($tip) data-k-tip="{{ $tip }}" @endif>
                    <x-k.icon :name="$icon" :size="20" /><span>{{ translate($words) }}</span><b>{{ orderMoney(order: $block, amount: $block['totals'][$kind]) }}</b>
                </li>
            @endforeach
        </ul>
    </section>
@endforeach
