{{-- The bell of the counter: an order came in, here it is. --}}
<div>
    <x-letter.opening scene="bell" ground="niche">
        {{ $title }}
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        <x-letter.press :href="isset($data['order']) ? route('admin.orders.details', ['id' => $data['order']->id]) : null">{{ translate('letter_open_the_order') }}</x-letter.press>
        <x-letter.paper>
            @include('admin-views.business-settings.email-template.partials-design.order-facts')
            @include('admin-views.business-settings.email-template.partials-design.order-figures')
        </x-letter.paper>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
