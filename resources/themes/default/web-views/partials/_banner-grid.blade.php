{{--
    Banners laid out by each banner's own layout: `full` its own row, `half` half a row beside the next half, `slider` pooled with the other sliders into one row a finger pushes.
    Used by the home and by the section banners of a category, so both place banners the same way. Expects: $banners (collection), $fallbackUrl.
--}}
@php
    $gridBanners = ($banners ?? collect())->filter();
    [$sliderBanners, $tileBanners] = $gridBanners->partition(fn ($banner): bool => $banner['layout'] === 'slider');
@endphp
@if ($gridBanners->isNotEmpty())
    <div class="lk-home-banners">
        @foreach ($tileBanners as $banner)
            @include('web-views.partials._home-banner', ['banner' => $banner, 'class' => $banner['layout'] == 'half' ? 'is-half' : ''])
        @endforeach
        @if ($sliderBanners->isNotEmpty())
            <div class="ml-rail lk-home-banners__row">
                @foreach ($sliderBanners as $banner)
                    @include('web-views.partials._home-banner', ['banner' => $banner, 'class' => 'is-slide'])
                @endforeach
            </div>
        @endif
    </div>
@endif
