{{-- What the customer of the shop sees while this rider brings their order; it follows every key of the form. Expects `deliveryMan`, which is null for somebody new. --}}
@php($face = $deliveryMan?->image_full_url ? getStorageImages(path: $deliveryMan->image_full_url, type: 'backend-profile') : null)
<div class="k-coming">
    <div class="k-coming__street" aria-hidden="true">
        <svg class="k-coming__door" viewBox="0 0 64 74"><path class="is-wall" d="M6 74V24h52v50z"/><path class="is-awning" d="M3 12h58l3 13c0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0 0 6-8 6-8 0z"/><path class="is-door" d="M23 74V50c0-14 18-14 18 0v24z"/></svg>
        <svg class="k-coming__scooter" viewBox="0 0 92 70"><use href="#k-scooter"/></svg>
        <svg class="k-coming__house" viewBox="0 0 64 74"><path class="is-roof" d="M32 6 62 32H2z"/><path class="is-wall" d="M8 32h48v42H8z"/><path class="is-door" d="M25 74V54c0-9 14-9 14 0v20z"/></svg>
    </div>
    <p>{{ translate('your_order_is_on_its_way_with') }}</p>
    <div class="k-coming__who">
        <span class="k-coming__face" aria-hidden="true"><x-k.icon name="user" :size="30" /><img data-k-mirror-picture="image" @if ($face) src="{{ $face }}" @else hidden @endif alt=""></span>
        <h2 dir="auto" data-none="{{ translate('name_of_the_rider') }}"><span data-k-mirror="f_name"></span> <span data-k-mirror="l_name"></span></h2>
        <span class="k-coming__call"><x-k.icon name="phone" :size="16" /><bdi dir="ltr" data-k-mirror="phone"></bdi></span>
    </div>
</div>
