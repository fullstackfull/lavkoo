{{-- The lamp of a shop is out until the question is settled. --}}
<div>
    <x-letter.opening scene="candle_out" ground="dusk" :image="$template->image_full_url['path'] ?? null">
        {{ $title }}
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
