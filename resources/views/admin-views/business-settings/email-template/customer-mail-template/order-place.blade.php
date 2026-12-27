<div>
    <div class="lk-mail-body">
        <x-letter.opening icon="order">{{ $title }}</x-letter.opening>
        <div class="view-mail-body">
            {!! $body !!}
        </div>
        <div class="lk-mail-action {{ $template['button_content_status'] == 1 ? '' : 'd-none' }}" id="button-content">
            <a href="{{ $template['button_url'] ?? route('track-order.index') }}" target="_blank" class="view-button-content view-button-link">{{ $buttonName ?? translate('track_Order') }}</a>
        </div>
        <div class="lk-mail-panel">
            <h2>{{ translate('order_Info') }}</h2>
            <h3>{{ translate('order_Summary') }}</h3>
            <div>{{ translate('Order') }} <span dir="ltr">#{{ $data['order']->id ?? '432121' }}</span></div>
            <div class="lk-mail-quiet"><span dir="ltr">{{ date('Y-m-d H:i', strtotime($data['order']->created_at ?? now())) }}</span></div>
            @if(isset($data['send-mail']))
                @php
                    $showDeliveryAddress = false;
                        foreach ($data['order']->details as $key=>$detail){
                            $product = json_decode($detail->product_details);
                            if ($product->product_type == 'physical'){
                                $showDeliveryAddress = true;
                            }
                        }
                @endphp
               @if($showDeliveryAddress)
                    <div class="lk-mail-address">
                        @if($data['order']?->shippingAddress)
                            <h3>{{translate('delivery_Address')}} </h3>
                            <div>{{$data['order']?->shippingAddress->contact_person_name}}</div>
                            <div>{{$data['order']?->shippingAddress?->address}}</div>
                        @elseif($data['order']?->billingAddress)
                            <h3>{{translate('delivery_Address')}} </h3>
                            <div>{{$data['order']?->billingAddress->contact_person_name}}</div>
                            <div>{{$data['order']?->billingAddress?->address}}</div>
                        @endif
                    </div>
                @endif
            @else
                <div class="lk-mail-address">
                <h3>{{translate('delivery_Address')}} </h3>
                <div>{{translate('Munam Shahariar')}}</div>
                <div>{{translate('4517 Washington Ave. Manchester, Kentucky 39495')}}</div>
            </div>
            @endif
            @include('admin-views.business-settings.email-template.partials-design.order-figures')
        </div>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </div>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
