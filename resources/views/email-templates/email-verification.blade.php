<x-letter :title="translate('Verify_your_email')">
    <div class="lk-mail-body">
        <x-letter.opening icon="code">{{ translate('Verify_your_email') }}</x-letter.opening>
        <div class="lk-mail-code" dir="ltr">{{ $token }}</div>
        <p>{{ translate('Thanks_&_Regards') }} <br> {{ getWebConfig(name: 'company_name') }}</p>
    </div>
    <x-letter.closing/>
</x-letter>
