{{-- The bell is rung to hear whether it sounds. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="translate('test_Mail') . ' - ' . translate('mail_configuration_check')" :glimpse="translate('letter_the_bell_was_heard')">
    <x-letter.opening scene="bell">{{ translate('letter_the_bell_was_heard') }}</x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}>{{ translate('letter_the_shop_can_send_letters_now') }}</p>
        <x-letter.facts :facts="[translate('date') => dateForItsReaders(now(), 'j F Y, H:i')]"/>
        <br>
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
