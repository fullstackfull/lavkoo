<div>
    <div class="lk-mail-body">
        <x-letter.opening icon="code" :image="$template->image_full_url['path'] ?? null">{{ $title ?? translate('OTP_Verification_for_password_reset') }}</x-letter.opening>
        <div class="view-mail-body">
            {!! $body !!}
        </div>
        <div class="lk-mail-code" dir="ltr">{{ $data['verificationCode'] ?? '3123123' }}</div>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </div>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
