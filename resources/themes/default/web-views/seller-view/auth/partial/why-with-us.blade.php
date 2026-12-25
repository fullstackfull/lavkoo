@if(isset($sellWithUs?->status) && $sellWithUs?->status)
    <section class="container lk-reasons">
        <div class="lk-reasons__words">
            <h2>{{ $sellWithUs?->title ?? translate('Why_Sell_With_Us') }}</h2>
            <p>{{ $sellWithUs?->sub_title }}</p>
            @if (!empty($sellWithUs?->image))
                <img src="{{ getStorageImages(path: imagePathProcessing(imageData: $sellWithUs?->image, path: 'vendor-registration-setting'), type: 'product') }}" alt="" loading="lazy">
            @endif
        </div>
        @include('web-views.seller-view.auth.partial.reason')
    </section>
@endif
