{{-- The head of every page about one rider of the shop: their name, how they are reached, and the pages of their file. Expects `deliveryMan`. --}}
@php($riderPhone = $deliveryMan['country_code'] . $deliveryMan['phone'])
<div class="k-file-head">
    <x-k.avatar class="k-file-head__face" :name="trim($deliveryMan['f_name'] . ' ' . $deliveryMan['l_name'])" :src="$deliveryMan['image'] ? getStorageImages(path: $deliveryMan->image_full_url, type: 'backend-profile') : null" />
    <x-k.page-header :title="$deliveryMan['f_name'] . ' ' . $deliveryMan['l_name']" :back="route('vendor.delivery-man.list')" :backLabel="translate('delivery_men')">
        <x-slot:actions>
            @if ($deliveryMan['phone'])<a class="k-btn k-btn--ghost" dir="ltr" href="tel:{{ $riderPhone }}"><x-k.icon name="phone" :size="16" /> {{ $riderPhone }}</a>@endif
            <a class="k-btn k-btn--secondary" href="{{ route('vendor.delivery-man.update', [$deliveryMan['id']]) }}"><x-k.icon name="edit" :size="16" /> {{ translate('change_their_details') }}</a>
        </x-slot:actions>
    </x-k.page-header>
</div>
@include('vendor-views.delivery-man.pages-inline-menu')
