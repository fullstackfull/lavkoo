{{-- What the orders came to, what of it is still owed and what is settled, and the settled orders of every day over the days before them. --}}
<section class="k-pane k-night k-stage k-orders-stage">
    @foreach ($order_amount_blocks as $block)
        @php([$due, $settled] = [$block['statistics']['due_amount'], $block['statistics']['settled_amount']])
        <div class="k-orders-stage__one" {{ $money->marks($block) }}>
            <div class="k-lead">
                <h2 class="k-lead__name">{{ translate('total_Order_Amount') }}</h2>
                <b class="k-lead__value" data-k-count="{{ $due + $settled - $block['statistics']['referral_discount'] }}">{{ orderMoney(order: $block, amount: $due + $settled - $block['statistics']['referral_discount']) }}</b>
            </div>
            <dl class="k-beside-lead">
                <div data-k-tip="{{ translate('the_ongoing_order_amount_will_be_shown_here') }}"><dt><i class="k-key k-key--hatched"></i>{{ translate('due_Amount') }}</dt><dd dir="ltr">{{ orderMoney(order: $block, amount: $due) }}</dd></div>
                <div data-k-tip="{{ translate('after_the_order_is_delivered_total_order_amount_will_be_shown_here') }}"><dt><i class="k-key" style="--p-key: var(--p-em)"></i>{{ translate('already_Settled') }}</dt><dd dir="ltr">{{ orderMoney(order: $block, amount: $settled) }}</dd></div>
            </dl>
        </div>
    @endforeach
    <div class="k-report-sky" data-k-report-sky="{{ json_encode($sold, JSON_UNESCAPED_UNICODE) }}"
         data-k-words="{{ json_encode(['name' => translate('total_settled_amount'), 'orders' => translate('orders'), 'before' => translate('the_period_before'), 'nothing' => translate('nothing_was_settled_in_this_period')], JSON_UNESCAPED_UNICODE) }}">
        <div data-k-sky-field role="group" aria-label="{{ translate('total_settled_amount') }}"></div>
        <ul class="k-legend" data-k-sky-legend><li><i class="k-key" style="--p-key: var(--p-sand)"></i>{{ translate('total_settled_amount') }}</li><li data-k-sky-before><i class="k-key k-key--level"></i>{{ translate('the_period_before') }}@if ($sold['period']['before']): {{ $sold['period']['before'] }}@endif</li></ul>
    </div>
</section>
