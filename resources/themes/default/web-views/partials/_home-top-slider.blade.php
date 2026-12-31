{{-- The opening of the home: the main banners of the panel, turned like the slides of a theme. The departments stand in the header, on every page. --}}
@if(count($bannerTypeMainBanner) > 0)
    @inject('__market', 'App\Services\Storefront\StorefrontPathPrefix')
    @php
        $__slides = collect($bannerTypeMainBanner)->map(fn ($banner): array => [
            'banner_id' => (int) $banner['id'],
            'image' => getStorageImages(path: $banner->photo_full_url, type: 'banner'),
            'image_mobile' => $banner->mobile_photo ? getStorageImages(path: $banner->mobile_photo_full_url, type: 'banner') : null,
            'image_alt' => $banner->said('title') ?: translate('banner'),
            'link' => $__market->linkOnThisPage(link: $banner['url']),
            'overlay' => 0,
        ])->all();
    @endphp
    <section class="tbs tbs-hero_banner is-home is-opening">
        @include('theme-sections.partials.hero', ['slides' => $__slides, 'settings' => [], 'index' => 0])
    </section>
@endif
