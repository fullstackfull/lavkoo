{{-- A shop asked to join: where its request stands on the way to its own door. --}}
<div>
    <x-letter.opening scene="hourglass" ground="street" :image="$template->image_full_url['path'] ?? null">
        {{ $title }}
        <x-slot:under>
            <x-letter.road :stations="[translate('letter_request_received'), translate('letter_request_read'), translate('letter_your_shop_opens')]"/>
        </x-slot:under>
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
