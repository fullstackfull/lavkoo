<x-letter :title="translate('OTP for Reset Password')">
    <div class="lk-mail-body">
        <x-letter.opening icon="code">{{ translate('OTP for Reset Password') }}</x-letter.opening>
        <div class="lk-mail-code" dir="ltr">{{ $otp }}</div>
        <p>{{ translate('Thanks_&_Regards') }} <br> {{ getWebConfig(name: 'company_name') }}</p>
    </div>
    <x-letter.closing/>
</x-letter>
