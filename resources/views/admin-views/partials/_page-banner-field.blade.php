{{-- Optional landing-page banner, editable right where the category / brand itself is edited.
     Saved as the entity's 'Category Banner' / 'Brand Banner' row in Promotion -> Banners, so both
     doors edit the same record. Pass $currentBanner (nullable App\Models\Banner).
     A banner that also heads the page in a market this employee does not work with is shown without
     its link to Banner Setup: an upload here becomes a banner of their own markets. --}}
@php
    $currentBanner ??= null;
    $bannerNow = $currentBanner ? getStorageImages(path: $currentBanner->photo_full_url, type: 'banner') : '';
    $bannerMarkets = app(\App\Services\Storefront\BannerMarkets::class);
@endphp
@if ($bannerMarkets->mayCreate())
    <x-k.field class="k-page-banner" :label="translate('page_banner')" for="page-banner" :hint="translate('shown_at_the_top_of_this_page_on_the_storefront')">
        <x-slot:beside><small class="k-optional">{{ translate('optional') }}</small></x-slot:beside>
        <x-k.drop shape="3/1" :src="$bannerNow" for="page-banner">
            <input type="file" data-picture="page_top_banner" name="page_banner" id="page-banner" class="upload-file__input single_file_input"
                   accept="{{ getFileUploadFormats(skip:'.svg,.gif') }}"
                   data-max-size="{{ getFileUploadMaxSize() }}">
        </x-k.drop>
        <x-media-guide for="page_top_banner" />
        @if ($currentBanner && $bannerMarkets->mayChange($currentBanner))
            <p class="k-page-banner__also">
                <a class="k-link" href="{{ route('admin.banner.update', ['id' => $currentBanner->id]) }}">{{ translate('also_editable_in_banner_setup') }}</a>
                @if (!$currentBanner->published)<x-k.badge tone="warning">{{ translate('unpublished_will_not_show') }}</x-k.badge>@endif
            </p>
        @endif
    </x-k.field>
@endif
