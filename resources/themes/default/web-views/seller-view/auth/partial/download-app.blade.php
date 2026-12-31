@if(isset($downloadVendorApp?->status) && $downloadVendorApp?->status)
    <section class="container lk-pocket">
        <div class="lk-pocket__words">
            <h2>{{ $downloadVendorApp?->title ?: translate('download_free_vendor_app') }}</h2>
            @if ($downloadVendorApp?->sub_title)<p>{{ $downloadVendorApp->sub_title }}</p>@endif
            <div class="lk-pocket__shops">
                @if(isset($downloadVendorApp->download_google_app) && $downloadVendorApp?->download_google_app_status ==1)
                    <a href="{{$downloadVendorApp?->download_google_app}}"><img width="150" height="50" src="{{theme_asset('public/assets/front-end/img/media/google-btn.png')}}" alt="{{ translate('Google_Play') }}" loading="lazy"></a>
                @endif
                @if(isset($downloadVendorApp->download_apple_app) && $downloadVendorApp?->download_apple_app_status ==1)
                    <a href="{{$downloadVendorApp?->download_apple_app}}"><img width="150" height="50" src="{{theme_asset('public/assets/front-end/img/media/app-btn.png')}}" alt="{{ translate('App_Store') }}" loading="lazy"></a>
                @endif
            </div>
        </div>
        @if (!empty($downloadVendorApp?->image))
            <img class="lk-pocket__picture" {{ sizedPicture(getStorageImages(path: imagePathProcessing(imageData: $downloadVendorApp?->image, path: 'vendor-registration-setting'), type: 'product'), sizes: 'auto, (max-width: 767.98px) 100vw, 480px') }} width="480" height="420" alt="" loading="lazy">
        @else
            <div class="lk-pocket__phone" data-lk-scheme="dark" aria-hidden="true"><i></i><x-lk.scene name="receipt" :height="150" /><i></i><i></i></div>
        @endif
    </section>
@endif
