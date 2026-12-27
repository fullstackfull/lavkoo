<x-letter :title="translate('your_OTP_Verification_Code')">
    <div class="lk-mail-body">
        <x-letter.opening icon="code">{{ translate('your_OTP_Verification_Code') }}</x-letter.opening>
        <div class="lk-mail-code" dir="ltr">{{ $token }}</div>
        <p>{{ translate('Thanks_&_Regards') }} <br> {{ getWebConfig(name: 'company_name') }}</p>
    </div>
    <x-letter.closing/>
</x-letter>
