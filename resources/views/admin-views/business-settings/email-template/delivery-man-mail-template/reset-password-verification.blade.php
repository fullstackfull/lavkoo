{{-- For the one on the road: the code of a new password, large enough to read beside the wheel. --}}
<div>
    <x-letter.opening scene="van" ground="street" :image="$template->image_full_url['path'] ?? null">
        {{ $title ?? translate('OTP_Verification_for_password_reset') }}
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        <x-letter.code>{{ $data['verificationCode'] ?? '3123123' }}</x-letter.code>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
