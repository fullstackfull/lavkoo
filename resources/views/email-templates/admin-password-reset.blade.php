<x-letter :title="translate('reset_your_password')">
    <div class="lk-mail-body">
        <x-letter.opening icon="lock">{{ translate('reset_your_password') }}</x-letter.opening>
        <div class="lk-mail-action">
            <a href="{{ $url }}">{{ translate('Click to Reset') }}</a>
        </div>
        <div class="lk-mail-link" dir="ltr"><a href="{{ $url }}">{{ $url }}</a></div>
        <p>{{ translate('Thanks_&_Regards') }} <br> {{ getWebConfig(name: 'company_name') }}</p>
    </div>
    <x-letter.closing/>
</x-letter>
