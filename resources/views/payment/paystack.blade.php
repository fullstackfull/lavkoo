@extends('payment.layouts.master')

@section('content')
    <div class="lk-card">
        @include('payment.layouts._on-the-way', ['provider' => 'Paystack', 'payment' => $data])
        <p class="lk-later"><button type="button" onclick="document.getElementById('pay-button').click()" class="lk-button lk-button--quiet">{{ translate('go_on_if_nothing_happens') }}</button></p>
    </div>

    <form method="POST" action="{!! route('paystack.payment',['token'=>$data->id]) !!}" accept-charset="UTF-8"
          class="form-horizontal" role="form">
        @csrf
        <div class="row">
            <div class="col-md-8 col-md-offset-2">
                <input type="hidden" name="email"
                       value="{{ $payer->email != null ? $payer->email : 'required@email.com' }}">
                <input type="hidden" name="orderID" value="{{ $data->attribute_id }}">
                <input type="hidden" name="amount" value="{{ $data->payment_amount*100 }}">
                <input type="hidden" name="quantity" value="1">
                <input type="hidden" name="currency" value="{{ $data->currency_code }}">
                <input type="hidden" name="metadata" value="{{ json_encode($array = ['orderID' => $data->attribute_id]) }}">
                <input type="hidden" name="metadata"
                       value="{{ json_encode($array = ['orderID' => $data->attribute_id,'cancel_action'=> route('paystack.cancel', ['payments_id' => $data->id])]) }}">
                <input type="hidden" name="reference" value="{{ $reference }}">
                <button class="btn btn-block d-none" id="pay-button" type="submit"></button>
            </div>

        </div>
    </form>

    <script type="text/javascript">
        "use strict";
        document.addEventListener("DOMContentLoaded", function () {
            document.getElementById("pay-button").click();
        });
    </script>
@endsection
