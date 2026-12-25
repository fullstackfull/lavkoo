<div class="col-lg-4 lk-join__side">
    <h1>{{ $vendorRegistrationHeader?->title ?? translate('vendor_registration') }}</h1>
    <p>{{ $vendorRegistrationHeader?->sub_title ?? translate('create_your_own_store.').' '.translate('already_have_store').'?' }}
        <a href="{{ route('vendor.auth.login') }}">{{ translate('login') }}</a>
    </p>
    @if (!empty($vendorRegistrationHeader?->image))
        <img class="lk-join__picture" src="{{ getStorageImages(path: imagePathProcessing(imageData: $vendorRegistrationHeader?->image, path: 'vendor-registration-setting'), type: 'product') }}" alt="">
    @endif
</div>
