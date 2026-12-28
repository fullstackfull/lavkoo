{{-- An account made at the till: it wants a password of its own, and that is all it asks for. --}}
<div>
    <x-letter.opening scene="receipt" ground="niche" :image="$template->image_full_url['path'] ?? null">
        {{ $title ?? translate('registration_Complete') }}
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        <x-letter.press :href="$data['resetPassword'] ?? null" also="view-button-content view-button-link">{{ $buttonName ?? translate('reset_password') }}</x-letter.press>
        <x-letter.shop-address/>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
