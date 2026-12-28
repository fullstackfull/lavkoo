@use('App\Services\Notification\LetterLook')
<div {{ LetterLook::of(part: 'note') }}>
    {{ $slot }}
    <p {{ LetterLook::of(part: 'quiet') }}>{{ translate('Thanks_&_Regards') }}<br>{{ getWebConfig(name: 'company_name') }}</p>
</div>
