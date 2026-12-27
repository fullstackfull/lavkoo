<div>
    <div class="lk-mail-body">
        <x-letter.opening icon="welcome" :image="$template->image_full_url['path'] ?? null">{{ $title ?? translate('registration_Complete') }}</x-letter.opening>
        <div class="view-mail-body">
            {!! $body !!}
        </div>
        <div class="lk-mail-action">
            <a href="{{ $data['resetPassword'] ?? 'javascript:' }}" target="_blank" class="view-button-content view-button-link {{ isset($data['resetPassword']) ? '' : 'cursor-default' }}">{{ $buttonName ?? translate('reset_password') }}</a>
        </div>
        <x-letter.shop-address/>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </div>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
