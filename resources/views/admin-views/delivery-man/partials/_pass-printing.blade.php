{{-- The pass of a rider while it is written: it follows every key of the form. Expects `deliveryMan`, which is null for somebody new. --}}
@php($face = $deliveryMan?->image_full_url ? getStorageImages(path: $deliveryMan->image_full_url, type: 'backend-profile') : null)
<div class="k-lanyard is-printing">
    <svg class="k-lanyard__band" viewBox="0 0 120 74" aria-hidden="true"><path class="is-back" d="M86 0h22L70 58H54z"/><path d="M12 0h22l34 58H52z"/><path class="is-clip" d="M52 54h18v7a5 5 0 0 1-3 4.600V74H55v-8.400A5 5 0 0 1 52 61z"/></svg>
    <div class="k-lanyard__card">
        <i class="k-lanyard__hole" aria-hidden="true"></i>
        <span class="k-lanyard__face" aria-hidden="true"><x-k.icon name="user" :size="38" /><img data-k-mirror-picture="image" @if ($face) src="{{ $face }}" @else hidden @endif alt=""></span>
        <h2 dir="auto"><span data-k-mirror="f_name"></span> <span data-k-mirror="l_name"></span></h2>
        <p class="k-lanyard__stand">{{ translate('delivery_man') }}</p>
        <ul>
            <li><x-k.icon name="phone" :size="15" /><span dir="ltr" data-k-mirror="phone"></span></li>
            <li><x-k.icon name="mail" :size="15" /><span dir="ltr" data-k-mirror="email"></span></li>
            <li><x-k.icon name="pin" :size="15" /><span dir="auto" data-k-mirror="address"></span></li>
        </ul>
    </div>
</div>
