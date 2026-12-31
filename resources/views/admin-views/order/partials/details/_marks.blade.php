{{-- What to know of this order before its parcel is sent, and what a person decided about it. Nothing where the owner asked for no mark. Expects $order. --}}
@php
    use App\Services\Orders\MarksOfAnOrder;

    $marks = app(MarksOfAnOrder::class)->of($order);
    $answered = $marks ? app(MarksOfAnOrder::class)->decisionOn($order) : null;
@endphp
@if ($marks)
    <section class="k-order__marks" aria-labelledby="k-marks-title">
        <h2 id="k-marks-title"><x-k.icon name="alert" :size="20" /> {{ translate('look_at_this_before_you_send_the_parcel') }}</h2>
        <ul>
            @foreach ($marks as $mark => $figure)
                <li>
                    {{ match ($mark) {
                        MarksOfAnOrder::REFUSED_PARCELS => translate('parcels_this_phone_did_not_take'),
                        MarksOfAnOrder::ACCOUNTS_ON_A_PHONE => translate('accounts_that_use_this_phone'),
                        MarksOfAnOrder::LARGE_FIRST_ORDER => translate('a_first_order_paid_on_delivery_of'),
                        MarksOfAnOrder::SELLER_IS_THE_BUYER => translate('the_buyer_has_the_phone_or_the_email_of_the_shop_that_sells'),
                    } }}
                    <b dir="auto" @class(['k-num' => $mark !== MarksOfAnOrder::SELLER_IS_THE_BUYER])>{{ $mark === MarksOfAnOrder::LARGE_FIRST_ORDER ? orderMoney(order: $order, amount: $order->order_amount) : $figure }}</b>
                </li>
            @endforeach
        </ul>
        @if ($answered)
            <p>{{ translate(($answered->after['decision'] ?? '') === MarksOfAnOrder::PAYS_FIRST ? 'the_customer_pays_before_it_is_sent' : 'the_customer_confirmed_it_by_phone') }}
                <small>{{ sideBySide([$answered->actor_name, dateForItsReaders($answered->created_at, 'j M, g:i A')]) }}</small></p>
        @endif
        <form method="post" action="{{ route('admin.orders.marks', ['id' => $order->id]) }}">
            @csrf
            <button class="k-btn k-btn--secondary k-btn--sm" name="decision" value="{{ MarksOfAnOrder::CONFIRMED_BY_PHONE }}"><x-k.icon name="phone" :size="16" /> {{ translate('they_confirmed_it_by_phone') }}</button>
            <button class="k-btn k-btn--ghost k-btn--sm" name="decision" value="{{ MarksOfAnOrder::PAYS_FIRST }}">{{ translate('they_have_to_pay_first') }}</button>
        </form>
    </section>
@endif
