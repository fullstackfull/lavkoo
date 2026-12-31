{{-- The card the shop answers on: what the return costs it, and its two answers or the one that was given. Expects $refund, $order, $refundAmount and $mayAnswer. --}}
@php
    use App\Services\Settlement\AWalletSaleAtAShopsTill;

    $isOurs = $refund->change_by !='admin';
    $sum = orderMoney(order: $refund, amount: $refund->amount);
    $walletSales = app(AWalletSaleAtAShopsTill::class);
    $isRefunded = $refund['status'] == 'refunded';
    $costs = $walletSales->whatTheShopPaysOfARefund(order: $order, refunded: (float) $refund->amount);
    $isBorneByThePlatform = $walletSales->isBorneByThePlatform(order: $order) || (!$isRefunded && $costs <= 0);
    $note = $refund['status'] === 'rejected' ? $refund['rejected_note'] : $refund['approved_note'];
    $said = [
        'approved' => ['check', $isOurs ? translate('you_accepted_this_return') : translate('the_platform_accepted_this_return')],
        'rejected' => ['close', $isOurs ? translate('you_refused_this_return') : translate('the_platform_refused_this_return')],
        'refunded' => ['undo', $refund->exchange_order_id ? translate('another_one_was_sent_and_no_money_went_back') : translate('this_money_went_back_to_the_customer')],
    ][$refund['status']] ?? null;
    $isAccepted = $refund['status'] == 'approved';
    $isRefused = $refund['status'] == 'rejected';
@endphp
<section class="k-reply" aria-labelledby="k-reply-name">
    <div class="k-reply__costs">
        <h2>{{ $isRefused || $isRefunded ? translate('what_this_return_cost') : translate('what_this_return_costs_you') }}</h2>
        <b class="k-num" style="--k-long:{{ mb_strlen($sum) }}">{{ $sum }}</b>
        <p>
            @if ($isRefused)
                {{ translate('nothing_is_taken_from_your_earnings') }}
            @elseif ($isBorneByThePlatform)
                {{ translate('the_platform_bears_this_sum') }}
            @elseif (!$isRefunded && $costs < (float) $refund->amount)
                {{ translate('of_it_is_taken_from_your_earnings') }}: <span class="k-num">{{ orderMoney(order: $refund, amount: $costs) }}</span>
            @elseif (!$isRefunded)
                {{ translate('taken_from_the_earnings_of_your_shop') }}
            @elseif ($costs >= (float) $refund->amount)
                {{ translate('was_taken_from_your_earnings') }}
            @endif
        </p>
        @if ($refund->quantity && $refund->quantity < $refund->orderDetails->qty)<p class="k-reply__differs"><x-k.icon name="info" :size="17" /> {{ translate('this_is_for_some_of_the_pieces_and_the_receipt_below_is_of_the_whole_line') }}</p>@elseif ($sum !== orderMoney(order: $refund, amount: $refundAmount) && !$refund->exchange_order_id)<p class="k-reply__differs"><x-k.icon name="info" :size="17" /> {{ translate('the_request_was_recorded_with_this_sum_and_the_receipt_comes_to_another') }}</p>@endif
    </div>
    <div class="k-reply__answer">
        @if ($said)
            <div class="k-reply__given is-{{ $refund['status'] }}">
                <strong id="k-reply-name"><x-k.icon :name="$said[0]" :size="22" :directional="$refund['status'] === 'refunded'" /> {{ $said[1] }}</strong>
                @if ($note)<q dir="auto"><bdi>{{ $note }}</bdi></q>@endif
            </div>
        @else
            <h2 id="k-reply-name">{{ translate('what_do_you_answer') }}</h2>
        @endif

        @if ($refund->change_by !='admin')
            @if ($mayAnswer)<div class="k-reply__ways">
                @if($refund['status'] != 'approved' && $refund['approved_count'] < 2)
                    <button type="button" @class(['k-reply__way', 'is-main' => !$isRefused]) data-toggle="modal" data-target="#approveModal">
                        <x-k.icon name="check" :size="20" /> <b>{{ $isRefused ? translate('accept_it_after_all') : translate('accept_the_return') }}</b>
                        <small>{{ translate('the_goods_come_back_and_the_platform_sends_the_money') }}</small>
                    </button>
                @endif
                @if($refund['status'] != 'rejected' && $refund['denied_count'] < 2)
                    <button type="button" class="k-reply__way is-refuse" data-toggle="modal" data-target="#rejectModal">
                        <x-k.icon name="close" :size="20" /> <b>{{ $isAccepted ? translate('refuse_it_after_all') : translate('refuse_the_return') }}</b>
                        <small>{{ translate('the_customer_keeps_the_product_and_reads_your_reason') }}</small>
                    </button>
                @endif
            </div>@endif

            @if($refund['approved_count'] >= 2 || $refund['denied_count'] >= 2)
                <p class="k-reply__closed">{{ translate('both_answers_of_this_kind_are_used') }}</p>
            @endif
        @else
            <p class="k-reply__closed">{{ $refund['status'] === 'pending' ? translate('the_platform_looks_at_this_return_and_decides_it') : translate('the_platform_has_decided_this_return') }}</p>
        @endif
    </div>
</section>
