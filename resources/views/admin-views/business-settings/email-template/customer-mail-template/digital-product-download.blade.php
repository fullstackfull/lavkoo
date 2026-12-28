{{-- What was bought is ready: the present, the button that fetches it, and what the download asks for. --}}
<div>
    <x-letter.opening scene="gift" ground="lamp" :image="$template->image_full_url['path'] ?? null">
        {{ $title }}
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        @include('admin-views.business-settings.email-template.partials-design.download-details')
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
