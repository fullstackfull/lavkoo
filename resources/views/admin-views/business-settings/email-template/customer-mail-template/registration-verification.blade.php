{{-- Two rings that are not joined yet: the code joins the address to its account. --}}
<div>
    <x-letter.opening scene="rings_apart" ground="round" :image="$template->image_full_url['path'] ?? null">
        {{ $title }}
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        <x-letter.code>{{ $data['verificationCode'] ?? '3123123' }}</x-letter.code>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
