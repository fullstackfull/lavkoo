<div>
    <div class="lk-mail-body">
        <x-letter.opening icon="lock" :image="$template->image_full_url['path'] ?? null">{{ $title }}</x-letter.opening>
        <div class="view-mail-body">
            {!! $body !!}
        </div>
        <div class="lk-mail-action">
            <a class="{{ isset($data['passwordResetURL']) ? '' : 'cursor-default' }}" href="{{ $data['passwordResetURL'] ?? 'javascript:' }}">{{ translate('change_password') }}</a>
        </div>
        @isset($data['passwordResetURL'])
            <div class="lk-mail-link" dir="ltr"><a href="{{ $data['passwordResetURL'] }}">{{ $data['passwordResetURL'] }}</a></div>
        @endisset
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </div>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
