{{-- From the shop's door to the page of $provider: the way between the two, what is paid there, and to leave the page alone meanwhile. $payment: the payment that is asked for. --}}
<div class="lk-leaves" aria-hidden="true"><span class="lk-leaves__shop"></span><i></i><span class="lk-leaves__there">{{ $provider }}</span></div>
<h1>{{ $title ?? translate('we_are_taking_you_to_the_payment_page') }}</h1>
<dl class="lk-leaves__sum">
    <div><dt>{{ translate('you_pay_with') }}</dt><dd><bdi>{{ $provider }}</bdi></dd></div>
    <div><dt>{{ translate('amount') }}</dt><dd><bdi>{{ amountWithCode(amount: $payment->payment_amount, currencyCode: $payment->currency_code) }}</bdi></dd></div>
</dl>
<p role="status">{{ translate('leave_this_page_open_and_do_not_load_it_again') }}</p>
