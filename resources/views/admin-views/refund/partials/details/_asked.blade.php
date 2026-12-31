{{-- What a request says beside its words: how many of the pieces, and the other one that is wanted, with the button that sends it. Both desks show it. Expects $refund and $sendTo. --}}
@use('App\Services\Refund\ExchangeOfAReturn')
@php
    $many = $refund->quantity;
    $of = $refund->orderDetails?->qty;
    $wantsAnother = $refund->wanted === ExchangeOfAReturn::ANOTHER_ONE;
@endphp
@if (($many && $many < $of) || $wantsAnother)
    <section class="k-pane k-return__asked" aria-label="{{ translate('what_the_customer_asked_for') }}">
        <dl>
            @if ($many && $many < $of)<div><dt>{{ translate('pieces_that_come_back') }}</dt><dd class="k-num" dir="ltr">{{ $many }} / {{ $of }}</dd></div>@endif
            @if ($wantsAnother)<div><dt>{{ translate('another_one_instead') }}</dt><dd><bdi>{{ $refund->wanted_variant ?: translate('the_same_one') }}</bdi></dd></div>@endif
        </dl>
        @if ($refund->exchange_order_id)
            <p>{{ translate('another_one_was_sent_with_order') }} <b class="k-num" dir="ltr">{{ $refund->exchange_order_id }}</b></p>
        @elseif (ExchangeOfAReturn::waitsFor($refund))
            <p>{{ translate('sending_it_writes_a_second_order_that_costs_nothing_and_no_money_goes_back') }}</p>
            <form action="{{ $sendTo }}" method="post">
                @csrf
                <x-k.button type="submit" icon="repeat">{{ translate('send_the_other_one') }}</x-k.button>
            </form>
        @elseif ($wantsAnother && $refund->status === 'pending')
            <p>{{ translate('accept_the_request_and_you_can_send_the_other_one') }}</p>
        @endif
    </section>
@endif
