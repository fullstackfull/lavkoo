@php use App\Services\Marketplace\SellerAgreement; @endphp
@php
    $pictures = [
        'image' => ['person', 'vendor_image', 'choose_a_picture'],
        'logo' => ['vendor_avatar', 'the_mark_of_the_shop', 'choose_a_picture'],
        'banner' => ['vendor_cover', 'the_cover_of_the_shop', 'choose_a_picture'],
    ];
@endphp
<section class="lk-join__step second-el" data-lk-step hidden>
    <h2 tabindex="-1">{{ translate('tell_us_of_your_shop') }}</h2>
    <fieldset>
        <legend>{{ translate('shop_information') }}</legend>
        <div class="lk-join__fields">
            <x-lk.field :label="translate('shop_Name')" for="shop_name" icon="store" needed class="is-whole">
                <input type="text" id="shop_name" name="shop_name" autocomplete="organization" required>
            </x-lk.field>
            <x-lk.field :label="translate('shop_address')" for="shop_address" needed class="is-whole">
                <textarea name="shop_address" id="shop_address" rows="3" required></textarea>
            </x-lk.field>
        </div>
    </fieldset>
    <fieldset>
        <legend>{{ translate('vendor_information') }}</legend>
        <div class="lk-join__fields">
            <x-lk.field :label="translate('first_name')" for="f_name" needed><input type="text" id="f_name" name="f_name" autocomplete="given-name" required></x-lk.field>
            <x-lk.field :label="translate('last_name')" for="l_name" needed><input type="text" id="l_name" name="l_name" autocomplete="family-name" required></x-lk.field>
        </div>
    </fieldset>
    <fieldset>
        <legend>{{ translate('three_pictures') }}</legend>
        <div class="lk-join__pictures">
            @foreach ($pictures as $field => [$guide, $name, $ask])
                <x-lk.field :label="translate($name)" :for="'join-' . $field" needed class="lk-picture is-{{ $field }}">
                    <div class="lk-picture__place upload-file">
                        <input type="file" id="join-{{ $field }}" data-picture="{{ $guide }}" class="upload-file__input" name="{{ $field }}" data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats(skip: '.svg') }}" required>
                        <span class="lk-picture__ask"><x-lk.icon name="upload" />{{ translate($ask) }}</span>
                    </div>
                    <x-media-guide :for="$guide" />
                </x-lk.field>
            @endforeach
        </div>
    </fieldset>
    <fieldset>
        <legend>{{ translate('Business_TIN') }} <small>{{ translate('optional') }}</small></legend>
        <div class="lk-join__fields">
            <x-lk.field :label="translate('taxpayer_identification_number(TIN)')" for="tax_identification_number"><input type="text" id="tax_identification_number" name="tax_identification_number" dir="ltr" autocomplete="off"></x-lk.field>
            <x-lk.field :label="translate('Expire_Date')" for="tin_expire_date"><input type="date" id="tin_expire_date" name="tin_expire_date" min="{{ now()->toDateString() }}"></x-lk.field>
            <x-lk.field :label="translate('TIN_Certificate')" for="tin_certificate" class="lk-paper is-whole">
                <div class="lk-paper__place">
                    <input type="file" id="tin_certificate" data-picture="tax_certificate" name="tin_certificate" class="document_input" accept=".pdf,.doc,.docx,.jpg"
                           data-max-size="{{ getFileUploadMaxSize(type: 'file') }}" data-validation-error-msg="{{ translate('File_size_is_too_large_Maximum_') . ' ' . getFileUploadMaxSize(type: 'file') . ' MB' }}">
                    <x-lk.icon name="file" /><bdi data-empty="{{ translate('choose_a_file_or_drop_it_here') }}">{{ translate('choose_a_file_or_drop_it_here') }}</bdi>
                    <button type="button" hidden aria-label="{{ translate('remove') }}"><x-lk.icon name="close" /></button>
                </div>
                <x-media-guide for="tax_certificate" />
            </x-lk.field>
        </div>
    </fieldset>
    <div class="lk-field">
        <x-lk.choice many plain>
            <x-slot:input><input type="checkbox" id="terms-checkbox" name="agreed_to" value="{{ app(SellerAgreement::class)->version() }}" required></x-slot:input>
            <span>{{ translate('i_agree_with_the') }} <a href="{{ route('business-page.view', ['slug' => 'terms-and-conditions']) }}" target="_blank">{{ translate('terms_&_conditions') }}</a></span>
        </x-lk.choice>
    </div>
    <div class="lk-join__go">
        <x-lk.button kind="text" class="back-to-main-page">{{ translate('back') }}</x-lk.button>
        <x-lk.button kind="main" type="submit" id="vendor-apply-submit">{{ translate('send_the_request') }}</x-lk.button>
    </div>
</section>
