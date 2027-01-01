{{-- A payment nobody can say the end of yet. $level of its heading. The page asks the shop by itself (payment.js) and never offers a second payment. --}}
<div class="lk-placed" data-lk-pay-waits="{{ route('payment-waiting.state', ['payment' => $openPayment->id]) }}" data-lk-pay-then="{{ route('payment-waiting', ['payment' => $openPayment->id]) }}">
    <x-lk.scene name="hourglass" :height="140" early />
    <h{{ $level }} class="lk-placed__title">{{ translate('we_are_confirming_your_payment') }}</h{{ $level }}>
    <p class="lk-placed__text" role="status">{{ translate('the_bank_has_not_told_us_the_result_yet_do_not_pay_again_we_will_tell_you_here') }}</p>
    <dl class="lk-placed__sums">
        <div><dt>{{ translate('the_payment') }}</dt><dd><bdi>{{ $openPayment->sum() }}</bdi></dd></div>
        @if ($openPayment->shop())<div><dt>{{ translate('store') }}</dt><dd>{{ $openPayment->shop() }}</dd></div>@endif
    </dl>
    <div class="lk-placed__do">
        <x-lk.button kind="main" wide :href="route('payment-waiting', ['payment' => $openPayment->id])">{{ translate('check_again_now') }}</x-lk.button>
        <x-lk.button wide :href="route('contacts')">{{ translate('contact_us') }}</x-lk.button>
        <x-lk.button kind="text" :href="route('home')">{{ translate('continue_shopping') }}</x-lk.button>
    </div>
</div>
