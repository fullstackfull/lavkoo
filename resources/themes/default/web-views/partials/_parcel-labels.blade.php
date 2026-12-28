{{-- The addresses somebody has saved, as labels to stick on the parcel. $addresses, $prefill: what each one fills the form with, $incomplete: ids that lack something, $isBilling. A script (shipping.js)
     fills the form from the one that is pressed; the last label is blank. --}}
<div class="lk-labels" role="group" aria-label="{{ translate('saved_address') }}">
    @foreach ($addresses as $key => $address)
        @php($place = ($isBilling ? 'billingAddress' : 'shippingAddress') . $key)
        <button type="button" class="lk-parcel-label {{ $isBilling ? 'select_billing_address' : 'select_shipping_address' }} {{ $key == 0 ? 'active' : '' }}" id="{{ $place }}" aria-pressed="{{ $key == 0 ? 'true' : 'false' }}">
            <input type="hidden" class="selected_{{ $place }}" value="{{ $prefill[$address->id] }}">
            <input type="hidden" name="{{ $isBilling ? 'billing_method_id' : 'shipping_method_id' }}" value="{{ $address['id'] }}">
            <span class="lk-parcel-label__mark" aria-hidden="true"><x-lk.icon name="check" /></span>
            <span class="lk-parcel-label__kind"><x-lk.icon :name="['home' => 'home', 'office' => 'store'][$address->address_type] ?? 'pin'" size="18" />{{ addressTypeName(type: $address->address_type) }}</span>
            <b><bdi>{{ $address->contact_person_name }}</bdi></b>
            <span class="lk-parcel-label__where"><bdi>{{ $address->address }}</bdi></span>
            <bdi class="lk-parcel-label__phone" dir="ltr">{{ $address->phone }}</bdi>
            @if (in_array($address->id, $incomplete))<span class="lk-parcel-label__wants"><x-lk.icon name="alert" size="16" />{{ translate('address_needs_completion') }}</span>@endif
        </button>
    @endforeach
    <button type="button" class="lk-parcel-label is-blank" data-lk-new-address="{{ $isBilling ? 'billing' : 'shipping' }}" aria-pressed="false">
        <x-lk.icon name="plus" /><b>{{ translate('a_new_address') }}</b>
    </button>
</div>
