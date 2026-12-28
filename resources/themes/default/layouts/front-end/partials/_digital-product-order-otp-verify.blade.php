{{-- The four figures that prove that the file belongs to whoever asks for it. tracking.js reads the fields and counts the seconds down. --}}
<form action="{{route('digital-product-download-otp-verify')}}" method="post" autocomplete="off" class="otp-form digital_product_download_otp_verify lk-proof">
    @csrf
    <h3 class="lk-proof__title">{{ translate('write_the_four_figures_we_sent_you') }}</h3>
    <p>{{ translate('they_went_to_the_e_mail_and_the_telephone_of_the_order') }}</p>
    <div class="lk-proof__figures" dir="ltr">
        @foreach (range(1, 4) as $place)
            <input class="otp-field" type="text" name="opt-field[]" maxlength="1" inputmode="numeric" autocomplete="{{ $place === 1 ? 'one-time-code' : 'off' }}" aria-label="{{ translate('verification_code') }} {{ $place }}">
        @endforeach
    </div>
    <input class="otp-value" type="hidden" name="otp">
    <input class="identity" type="hidden" name="order_details_id" value="{{ $orderDetailID }}">
    <p class="verify-message lk-proof__said" role="status"></p>
    <x-lk.button kind="main" wide class="submit-btn">{{ translate('verify')}}</x-lk.button>
    <div class="lk-proof__again">
        <x-lk.button kind="text" class="resend-otp-button download-otp-resend-button" id="resend_otp">{{ translate('resend_OTP')}}</x-lk.button>
        <span class="resend_otp_custom">{{ translate('after') }} <bdi class="verifyCounter" data-second="{{ (int) ceil($time_count) }}">{{ (int) ceil($time_count) }}</bdi></span>
    </div>
</form>
