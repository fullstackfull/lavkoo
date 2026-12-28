{{-- A shop's new password: the lock, the button that opens it, and what to do when nobody asked for it. --}}
@use('App\Services\Notification\LetterLook')
<div>
    <x-letter.opening scene="lock" ground="round" :image="$template->image_full_url['path'] ?? null">
        {{ $title }}
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        <x-letter.press :href="$data['passwordResetURL'] ?? null">{{ translate('change_password') }}</x-letter.press>
        @isset($data['passwordResetURL'])
            <x-letter.way :href="$data['passwordResetURL']"/>
        @endisset
        <p {{ LetterLook::of(part: 'quiet') }}>{{ translate('letter_new_password_not_asked_for') }}</p>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
