{{-- The rings are closed again: the shop is open, and the button leads to its desk. --}}
<div>
    <x-letter.opening scene="rings" ground="niche" :image="$template->image_full_url['path'] ?? null">
        {{ $title }}
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        <x-letter.press :href="route('vendor.auth.login')">{{ translate('letter_open_the_desk_of_your_shop') }}</x-letter.press>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
