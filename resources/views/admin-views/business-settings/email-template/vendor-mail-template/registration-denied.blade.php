{{-- Rings that did not join, and where to ask. --}}
<div>
    <x-letter.opening scene="rings_apart" ground="dusk" :image="$template->image_full_url['path'] ?? null">
        {{ $title }}
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
