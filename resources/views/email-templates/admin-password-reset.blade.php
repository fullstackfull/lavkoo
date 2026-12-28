{{-- A new password for somebody who runs the shop. --}}
@use('App\Services\Notification\LetterLook')
<x-letter :title="translate('reset_your_password')" :glimpse="translate('letter_press_to_choose_a_new_password')">
    <x-letter.opening scene="lock" ground="round">{{ translate('reset_your_password') }}</x-letter.opening>
    <x-letter.body>
        <p {{ LetterLook::of(part: 'text') }}>{{ translate('letter_press_to_choose_a_new_password') }}</p>
        <x-letter.press :href="$url">{{ translate('change_password') }}</x-letter.press>
        <x-letter.way :href="$url"/>
        <p {{ LetterLook::of(part: 'quiet') }}>{{ translate('letter_new_password_not_asked_for') }}</p>
        <x-letter.note/>
    </x-letter.body>
    <x-letter.closing/>
</x-letter>
