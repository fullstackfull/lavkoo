{{-- The face of a customer, or an arch with the first letters of the name. Expects `customer`. --}}
@php
    $picture = $customer->image_full_url;
    $name = trim($customer['f_name'] . ' ' . $customer['l_name']);
@endphp
<x-k.avatar class="k-face" :name="$name" :src="data_get($picture, 'status') == 200 ? getStorageImages(path: $picture, type: 'backend-profile') : null" />
