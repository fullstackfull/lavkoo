{{-- Welcome: the door of the shop, and the way in. --}}
<div>
    <x-letter.opening scene="door" ground="street" :image="$template->image_full_url['path'] ?? null">
        {{ $title }}
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        <x-letter.press :href="route('home')">{{ translate('shop_now') }}</x-letter.press>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
