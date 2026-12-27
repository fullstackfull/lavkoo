<div>
    <div class="lk-mail-body">
        <x-letter.opening icon="approved" :image="$template->image_full_url['path'] ?? null">{{ $title ?? translate('registration_approved') }}</x-letter.opening>
        <div class="view-mail-body">
            {!! $body !!}
        </div>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </div>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
