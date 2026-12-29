{{-- The first letter of an order: how far it is, the button that follows it, and its receipt with where it goes. --}}
<div>
    <x-letter.opening scene="parcel" ground="niche">
        {{ $title }}
        <x-slot:under>
            <x-letter.road :stations="[translate('letter_road_received'), translate('letter_road_prepared'), translate('letter_road_on_the_way'), translate('letter_road_with_you')]"/>
        </x-slot:under>
    </x-letter.opening>
    <x-letter.body>
        <x-letter.words class="view-mail-body">{!! $body !!}</x-letter.words>
        @unless(isset($data['send-mail']) && $template['button_content_status'] != 1)
            <div class="{{ $template['button_content_status'] == 1 ? '' : 'd-none' }}" id="button-content">
                <x-letter.press :href="$template['button_url'] ?? route('track-order.index')" also="view-button-content view-button-link">{{ $buttonName ?? translate('track_Order') }}</x-letter.press>
            </div>
        @endunless
        <x-letter.paper>
            @include('admin-views.business-settings.email-template.partials-design.order-facts')
            @include('admin-views.business-settings.email-template.partials-design.order-figures')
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
                        @if($data['order']?->shippingAddress)
                            <x-letter.address :name="$data['order']?->shippingAddress->contact_person_name" :address="$data['order']?->shippingAddress?->address"/>
                        @elseif($data['order']?->billingAddress)
                            <x-letter.address :name="$data['order']?->billingAddress->contact_person_name" :address="$data['order']?->billingAddress?->address"/>
                        @endif
                @endif
            @else
                <x-letter.address :name="translate('letter_example_name')" :address="translate('letter_example_address')"/>
            @endif
        </x-letter.paper>
        @include('admin-views.business-settings.email-template.partials-design.footer-note')
    </x-letter.body>
    @include('admin-views.business-settings.email-template.partials-design.footer')
</div>
