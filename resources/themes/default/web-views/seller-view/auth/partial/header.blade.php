<header class="lk-join__head">
    <div>
        <h1>{{ nameForItsReaders($vendorRegistrationHeader?->title ?? null) ?: translate('your_shop_opens_here') }}</h1>
        <p>{{ nameForItsReaders($vendorRegistrationHeader?->sub_title ?? null) ?: translate('two_short_steps_then_we_read_your_request') }}</p>
        <p class="lk-join__known">{{ translate('already_have_store') }} <a href="{{ route('vendor.auth.login') }}">{{ translate('sign_in') }}</a></p>
    </div>
    @if (!empty($vendorRegistrationHeader?->image))
        <img {{ sizedPicture(getStorageImages(path: imagePathProcessing(imageData: $vendorRegistrationHeader?->image, path: 'vendor-registration-setting'), type: 'product'), sizes: '(max-width: 767.98px) 100vw, 560px') }} width="560" height="380" alt="">
    @endif
</header>
