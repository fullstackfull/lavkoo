@extends('payment.layouts.master')

@section('content')
    <div class="lk-card">
        @include('payment.layouts._on-the-way', ['provider' => 'Razorpay', 'payment' => $data, 'title' => translate('you_pay_in_the_window_of_the_provider')])

        <div class="razorpay-button-container">
            <button type="button" class="lk-button" id="rzp-button1">{{ translate('Pay') }}</button>
            <button type="button" class="lk-button lk-button--quiet razorpay-cancel-button" id="razorpay-cancel-button">{{ translate('Cancel') }}</button>
        </div>
    </div>

    <script type="text/javascript">
        "use strict";
        document.getElementById('razorpay-cancel-button').onclick = function () {
            window.location.href = '{{ route('razor-pay.cancel', ['payment_id' => $data->id]) }}';
        };
    </script>
@endsection

@push('script')
    <style>
        .razorpay-button-container {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 1rem;
        }

        iframe {
            transform: scale(.8) !important;
        }
    </style>

    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
    <script>
        document.addEventListener("DOMContentLoaded", function () {
            let rzpButton = document.getElementById('rzp-button1');
            if (rzpButton) {
                fetch("{{ route('razor-pay.create-order') }}", {
                    method: "POST",
                    headers: {
                        "Content-Type": "application/json",
                        "X-CSRF-TOKEN": "{{ csrf_token() }}"
                    },
                    body: JSON.stringify({
                        payment_request_id: "{{ $data->id }}",
                        payment_amount: "{{ $data->payment_amount }}",
                        currency_code: "{{ $data->currency_code }}"
                    })
                })
                .then(response => response.json())
                .then(orderData => {
                    var rzp1 = new Razorpay({
                        "key": "{{ config()->get('razor_config.api_key') }}",
                        "amount": orderData.amount,
                        "currency": orderData.currency,
                        "name": "{{ $business_name }}",
                        "description": "{{ amountWithCode(amount: $data->payment_amount, currencyCode: $data->currency_code) }}",

                        @if(!empty($business_logo))
                            "image": "{{ $business_logo }}",
                        @endif

                        "order_id": orderData.order_id,
                        "callback_url": "{{ route('razor-pay.callback', ['payment_request_id' => $data->id]) }}",
                        "prefill": {
                            "name": "{{ $payer?->name ?? '' }}",
                            "email": "{{ $payer?->email ?? '' }}",
                            "contact": "{{ ltrim($payer?->phone ?? '', '+') }}"
                        },
                        "theme": {
                            "color": "#ff7529"
                        },
                        "redirect": true,
                        "webview_intent": true,

                        "modal": {
                            "ondismiss": function () {
                                console.log("Razorpay checkout closed.");
                            }
                        }
                    });

                    rzp1.on('payment.failed', function (response) {
                        console.error("Payment failed:", response.error);
                        window.location.href = '{{ route('razor-pay.cancel', ['payment_id' => $data->id]) }}';
                    });

                    rzpButton.onclick = function (e) {
                        e.preventDefault();
                        rzp1.open();
                    };

                    try {
                        rzp1.open();
                    } catch (err) {
                        console.warn("Auto-open blocked by browser.", err);
                    }
                })
                .catch(error => {
                    console.error("Error creating order:", error);
                });
            } else {
                console.error("Button with ID 'rzp-button1' not found!");
            }
        });
    </script>
@endpush
