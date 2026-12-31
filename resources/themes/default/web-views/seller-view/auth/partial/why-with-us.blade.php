@if(isset($sellWithUs?->status) && $sellWithUs?->status)
    <section class="container lk-why">
        <header>
            <h2>{{ $sellWithUs?->title ?: translate('Why_Sell_With_Us') }}</h2>
            @if ($sellWithUs?->sub_title)<p>{{ $sellWithUs->sub_title }}</p>@endif
        </header>
        @if (!empty($sellWithUs?->image))
            <img {{ sizedPicture(getStorageImages(path: imagePathProcessing(imageData: $sellWithUs?->image, path: 'vendor-registration-setting'), type: 'product'), sizes: 'auto, (max-width: 767.98px) 100vw, 620px') }} width="620" height="620" alt="" loading="lazy">
        @endif
        @include('web-views.seller-view.auth.partial.reason')
    </section>
@endif
