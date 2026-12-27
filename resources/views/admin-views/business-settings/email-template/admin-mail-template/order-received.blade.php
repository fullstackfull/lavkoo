<div>
    <div class="lk-mail-body">
        <x-letter.opening icon="order">{{ $title }}</x-letter.opening>
        <div class="view-mail-body">
            {!! $body !!}
        </div>
        <div class="lk-mail-panel">
            <h2>{{ translate('order_Info') }}</h2>
            <h3>{{ translate('order_Summary') }}</h3>
            <div>{{ translate('Order') }} <span dir="ltr">#{{ $data['order']->id ?? '432121' }}</span></div>
            <div class="lk-mail-quiet"><span dir="ltr">{{ date('Y-m-d H:i', strtotime($data['order']->created_at ?? now())) }}</span></div>
            @include('admin-views.business-settings.email-template.partials-design.order-figures')
        </div>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </div>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
