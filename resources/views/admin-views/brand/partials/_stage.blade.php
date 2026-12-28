{{-- The page of the brand as a customer opens it: the banner behind, the plate on it, the name beneath. --}}
@php
    $picture = $brand ? getStorageImages(path: $brand->image_full_url, type: 'backend-brand') : '';
    $banner = $brand ? app(\App\Services\EntityPageBannerService::class)->ofTheForm('brand', (int) $brand['id']) : null;
@endphp
<x-k.look class="k-brand-look">
    <div class="k-brand-look__banner"><x-k.icon name="image" :size="24" /><img src="{{ $banner ? getStorageImages(path: $banner->photo_full_url, type: 'banner') : '' }}" alt="" data-k-mirror-picture="page_banner" @if (!$banner) hidden @endif></div>
    <div class="k-brand-look__plate"><span data-k-mirror="name" data-k-empty="{{ translate('the_name_of_the_brand') }}" dir="auto"></span><img src="{{ $picture }}" alt="" data-k-mirror-picture="image" @if (!$picture) hidden @endif></div>
    <strong data-k-mirror="name" data-k-empty="{{ translate('the_name_of_the_brand') }}" dir="auto"></strong>
    <div class="k-brand-look__goods" aria-hidden="true"><i></i><i></i><i></i></div>
</x-k.look>
