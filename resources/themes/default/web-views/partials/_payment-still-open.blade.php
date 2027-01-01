{{-- Another payment of this customer is still undecided: said beside what they are doing now, and it stands in the way of nothing. --}}
<x-lk.notice kind="warning" role="status" :title="translate('an_earlier_payment_is_still_being_confirmed')">
    {{ $openPayment->shop() }} · <bdi>{{ $openPayment->sum() }}</bdi>. {{ translate('do_not_pay_for_it_again') }}
    <a href="{{ route('payment-waiting', ['payment' => $openPayment->id]) }}">{{ translate('see_how_it_stands') }}</a>
</x-lk.notice>
