{{-- What the platform took upon itself, each kind of it a ribbon hanging from the rail, as long as its share beside the longest. --}}
@php
    $kinds = [
        'free_delivery' => ['free_Delivery', 'truck', null],
        'coupon_discount' => ['coupon_Discount', 'percent', translate('discount_on_purchase_and_first_delivery_coupon_amount_will_be_shown_here')],
        'referral_discount' => ['referral_Discount', 'user-plus', translate('discount_on_Referral_reward_amount_will_be_shown_here')],
        ...(collect($expenseBlocks)->contains(static fn ($block): bool => $block['totals']['set_discount'] > 0) ? ['set_discount' => ['set_discount', 'gift', null]] : []),
    ];
@endphp
<section class="k-pane k-night k-stage k-borne">
    @foreach ($expenseBlocks as $block)
        @php($most = max(0.0, ...array_map(static fn (string $kind): float => (float) $block['totals'][$kind], array_keys($kinds))))
        <div class="k-borne__one" {{ $money->marks($block) }}>
            <div class="k-lead">
                <h2 class="k-lead__name">{{ translate('total_Expense') }}<x-k.icon name="info" :size="15" tabindex="0" data-k-tip="{{ translate('free_delivery') }}, {{ translate('Referral_Discount') }}, {{ translate('coupon_discount_will_be_shown_here') }}" /></h2>
                <b class="k-lead__value" data-k-count="{{ $block['totals']['total_expense'] }}">{{ orderMoney(order: $block, amount: $block['totals']['total_expense']) }}</b>
            </div>
            <ul class="k-borne__rail">
                @foreach ($kinds as $kind => [$words, $icon, $tip])
                    <li style="--k-share: {{ $most > 0 ? round($block['totals'][$kind] / $most * 100, 2) : 0 }}" @if ($tip) data-k-tip="{{ $tip }}" @endif @if (!(float) $block['totals'][$kind]) data-k-nothing @endif>
                        <span class="k-borne__ribbon"><x-k.icon :name="$icon" :size="20" /></span>
                        <span class="k-borne__name">{{ translate($words) }}</span>
                        <b dir="ltr">{{ orderMoney(order: $block, amount: $block['totals'][$kind]) }}</b>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</section>
