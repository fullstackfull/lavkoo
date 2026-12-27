@extends('payment.layouts.master')

@push('script')
    <script src="https://js.stripe.com/v3/"></script>
@endpush

@section('content')
    <div class="lk-card">
        <div class="lk-wait" role="status"></div>
        <h1>{{ translate('please_do_not_refresh_this_page') }}</h1>
    </div>

    <script type="text/javascript">
        var stripe = Stripe('{{$config->published_key}}');
        document.addEventListener("DOMContentLoaded", function () {
            fetch("{{ url("payment/stripe/token/?payment_id={$data->id}") }}", {
                method: "GET",
            }).then(function (response) {
                console.log(response)
                return response.text();
            }).then(function (session) {
                console.log(session)
                return stripe.redirectToCheckout({sessionId: JSON.parse(session).id});
            }).then(function (result) {
                if (result.error) {
                    alert(result.error.message);
                }
            }).catch(function (error) {
                console.error("error:", error);
            });
        });
    </script>
@endsection
