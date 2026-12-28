{{-- The banner in the page it is made for, and on a phone. It follows every answer of the form beside it. --}}
<x-k.look class="k-hanging" data-k-hanging :title="translate('how_it_hangs_in_the_shop')">
    <div class="k-window">
        <div class="k-window__bar"><svg viewBox="0 0 40 20" aria-hidden="true"><path d="M20 10c4-7 16-9 16 0s-12 7-16 0S4 1 4 10s12 7 16 0Z" fill="none" stroke="currentColor" stroke-width="3" /></svg><span class="k-window__address">{{ request()->getHost() }}</span></div>
        @include('admin-views.banner.partials._plan', ['as' => 'seen', 'picture' => $picture])
    </div>
    <div class="k-hanging__phone">
        <div class="k-phone"><div class="k-phone__screen">
            <span class="k-hanging__small"><img data-k-phone-picture src="{{ $phonePicture ?? '' }}" alt="" @if (empty($phonePicture)) hidden @endif></span>
            <i class="k-plan__arches" aria-hidden="true"><b></b><b></b><b></b></i>
            <i class="k-plan__goods" aria-hidden="true"><b></b><b></b></i>
        </div></div>
        <p class="k-look__note" data-k-place-said data-k-says="{{ json_encode(collect(array_keys($bannerTypes))->mapWithKeys(fn ($place) => [$place => app(\App\Services\BannerService::class)->getPlacementTag($place)])) }}"></p>
    </div>
</x-k.look>
