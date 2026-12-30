{{-- For a payment that kept no basket: what its customer has in it today, and the order of it by hand. Expects $case and $basket, null for an empty one. --}}
@if ($basket === null)
    <p class="k-note">{{ translate('the_basket_of_the_customer_is_empty_today') }}</p>
@else
    @php $goods = array_map(static fn (array $one): string => $one['quantity'] . ' × ' . $one['name'], $basket['goods']); @endphp
    <details>
        <summary>{{ translate('the_basket_of_the_customer_today') }}</summary>
        <ul class="mb-2">
            @foreach ($goods as $one)<li><bdi>{{ $one }}</bdi></li>@endforeach
        </ul>
        <p>{{ translate('the_goods_cost_today') }} <b class="k-num">{{ amountWithCode($basket['worth'], $case->currency_code) }}</b></p>
        <p class="k-note">{{ translate('this_may_not_be_what_was_paid_for_so_compare_it_with_the_amount_or_ask_the_customer_first') }}</p>
        <form method="post" action="{{ route('admin.marketplace.reconciliation.payments.todays-basket', ['case' => $case->id]) }}">
            @csrf
            <input type="hidden" name="seen" value="{{ $basket['seen'] }}">
            <button class="k-btn k-btn--secondary k-btn--sm" type="submit" onclick="return confirm(@js(asked(translate('order_these_goods_for_this_payment')) . "\n" . implode("\n", $goods)))">{{ translate('order_these_goods') }}</button>
        </form>
    </details>
@endif
