{{-- One banner of the panel on the shop's own home: the whole picture is the way, and a press on it is counted for its row. --}}
@inject('__market', 'App\Services\Storefront\StorefrontPathPrefix')
@php($__to = $__market->linkOnThisPage(link: $banner['url'] ?? null) ?: ($fallbackUrl ?? null))
<a class="lk-home-banner ml-reveal {{ $class ?? '' }}" @if ($__to) href="{{ $__to }}" @endif data-analytics="banner_clicked" data-analytics-type="banner" data-analytics-id="{{ $banner['id'] }}">
    <img {{ sizedPicture(getStorageImages(path: $banner->photo_full_url, type: $kind ?? 'banner'), sizes: 'auto, (max-width: 767.98px) 100vw, 1200px') }} alt="{{ ($banner['title'] ?? '') ?: translate('banner') }}" width="1200" height="400" loading="lazy" decoding="async">
</a>
