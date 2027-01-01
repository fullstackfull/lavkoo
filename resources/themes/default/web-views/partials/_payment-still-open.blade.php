{{-- Another payment of this customer is still undecided: said beside what they are doing now, and it stands in the way of nothing. One that is made outside the shop leads back to its number or its code. --}}
<x-lk.notice kind="warning" role="status" :title="translate($openPayment->page ? 'a_payment_of_yours_is_waiting' : 'an_earlier_payment_is_still_being_confirmed')">
    {{ sideBySide([$openPayment->shop(), $openPayment->sum()]) }}. @unless ($openPayment->page){{ translate('do_not_pay_for_it_again') }}@endunless
    <a href="{{ $openPayment->page ?? route('payment-waiting', ['payment' => $openPayment->id]) }}">{{ translate($openPayment->page ? 'go_on_with_it' : 'see_how_it_stands') }}</a>
</x-lk.notice>
