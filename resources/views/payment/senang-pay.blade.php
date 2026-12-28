@extends('payment.layouts.master')

@section('content')

    @if(isset($config))
    <div class="lk-card">
        @include('payment.layouts._on-the-way', ['provider' => 'senangPay', 'payment' => $payment_data])
        <p class="lk-later"><button type="submit" form="form" class="lk-button lk-button--quiet">{{ translate('go_on_if_nothing_happens') }}</button></p>
    </div>

        <div hidden>
                        @php
                            $secretkey = trim($config->secret_key);

                            $detail = trim($payment_data->attribute ?? '');
                            $order_id = $payment_data->id;
                            $amount = number_format(\App\Services\Payments\CurrencyMinorUnit::inWholeUnits(
                                amount: $payment_data->payment_amount,
                                currencyCode: $payment_data->currency_code,
                            ), 2, '.', '');

                            $name = $payer->name ?? '';
                            $email = $payer->email ?? '';
                            $phone = $payer->phone ?? '';

                            $mode = $config->mode ?? 'test';

                            $hash = hash_hmac('sha256', $secretkey . $detail . $amount . $order_id, $secretkey);
                        @endphp

                        <form id="form" method="post" action="https://{{ $mode == 'live' ? 'app.senangpay.my' : 'sandbox.senangpay.my' }}/payment/{{ $config->merchant_id }}">
                            <input type="hidden" name="amount" value="{{ $amount }}">
                            <input type="hidden" name="name" value="{{ $name }}">
                            <input type="hidden" name="email" value="{{ $email }}">
                            <input type="hidden" name="phone" value="{{ $phone }}">
                            <input type="hidden" name="hash" value="{{ $hash }}">
                            <input type="hidden" name="detail" value="{{ $detail }}">
                            <input type="hidden" name="order_id" value="{{ $order_id }}">
                        </form>
        </div>

    @else
        <div class="lk-card">
            <h1>{{ translate('the_way_you_chose_cannot_be_used_right_now') }}</h1>
            <p>{{ translate('nothing_was_taken_from_you') }}</p>
            @include('payment.layouts._back', ['payment' => $payment_data])
        </div>
    @endif

    @if(isset($config))
    <script type="text/javascript">
        document.addEventListener("DOMContentLoaded", function () {
            const senangPayForm = document.getElementById("form");
            senangPayForm.submit();
        });
    </script>
    @endif

@endsection
