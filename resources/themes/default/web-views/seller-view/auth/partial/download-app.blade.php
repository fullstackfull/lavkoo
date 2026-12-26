@if(isset($downloadVendorApp?->status) && $downloadVendorApp?->status)
    <section class="container">
        <div class="lk-pocket">
            <div class="lk-pocket__words">
                <h2>{{ $downloadVendorApp?->title ?? translate('download_free_vendor_app') }}</h2>
                <p>{{ $downloadVendorApp?->sub_title }}</p>
                <div class="d-flex gap-3 flex-wrap">
                    @if(isset($downloadVendorApp->download_google_app) && $downloadVendorApp?->download_google_app_status ==1)
                        <a href="{{$downloadVendorApp?->download_google_app}}"><img width="130" src="{{theme_asset('public/assets/front-end/img/media/google-btn.png')}}" alt="{{ translate('Google_Play') }}"></a>
                    @endif
                    @if(isset($downloadVendorApp->download_apple_app) && $downloadVendorApp?->download_apple_app_status ==1)
                        <a href="{{$downloadVendorApp?->download_apple_app}}"><img width="130" src="{{theme_asset('public/assets/front-end/img/media/app-btn.png')}}" alt="{{ translate('App_Store') }}"></a>
                    @endif
                </div>
            </div>
            @if (!empty($downloadVendorApp?->image))
                <img class="lk-pocket__picture" src="{{ getStorageImages(path: imagePathProcessing(imageData: $downloadVendorApp?->image, path: 'vendor-registration-setting'), type: 'product') }}" alt="" loading="lazy">
            @else
                <span class="lk-pocket__phone" aria-hidden="true"></span>
            @endif
        </div>
    </section>
@endif
