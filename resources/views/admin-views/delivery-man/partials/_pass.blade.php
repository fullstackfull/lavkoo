{{-- The pass a rider wears: who they are, how they are reached and whether they are at work. It hangs beside every page of their file. Expects `deliveryMan`. --}}
@php
    $name = trim($deliveryMan['f_name'] . ' ' . $deliveryMan['l_name']);
    $phone = $deliveryMan['country_code'] . $deliveryMan['phone'];
    [$stand, $standName] = match (true) {
        $deliveryMan['is_active'] != 1 => ['stopped', translate('stopped_from_working')],
        $deliveryMan['is_online'] == 1 => ['on', translate('on_their_shift')],
        default => ['off', translate('off_their_shift')],
    };
@endphp
<aside class="k-lanyard is-{{ $stand }}" aria-label="{{ translate('delivery_man') }}">
    <svg class="k-lanyard__band" viewBox="0 0 120 74" aria-hidden="true"><path class="is-back" d="M86 0h22L70 58H54z"/><path d="M12 0h22l34 58H52z"/><path class="is-clip" d="M52 54h18v7a5 5 0 0 1-3 4.600V74H55v-8.400A5 5 0 0 1 52 61z"/></svg>
    <div class="k-lanyard__card">
        <i class="k-lanyard__hole" aria-hidden="true"></i>
        <x-k.avatar :name="$name" :src="$deliveryMan['image'] ? getStorageImages(path: $deliveryMan->image_full_url, type: 'backend-profile') : null" />
        <h2><bdi>{{ $name }}</bdi></h2>
        <p class="k-lanyard__stand"><i aria-hidden="true"></i>{{ $standName }}</p>
        <ul>
            @if ($phone)<li><x-k.icon name="phone" :size="15" /><a dir="ltr" href="tel:{{ $phone }}">{{ $phone }}</a></li>@endif
            @if ($deliveryMan['email'])<li><x-k.icon name="mail" :size="15" /><a dir="ltr" href="mailto:{{ $deliveryMan['email'] }}">{{ $deliveryMan['email'] }}</a></li>@endif
            @if ($deliveryMan['created_at'])<li><x-k.icon name="clock" :size="15" /><span>{{ translate('with_us_since') }} {{ dateForItsReaders($deliveryMan['created_at'], 'F Y') }}</span></li>@endif
        </ul>
    </div>
</aside>
