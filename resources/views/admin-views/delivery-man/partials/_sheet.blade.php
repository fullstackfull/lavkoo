{{-- What is written down about a rider: who they are, their papers laid on the desk, and what they sign in with. Expects `deliveryMan`, which is null for somebody new. --}}
@use('App\Services\Storefront\HomeCountry')
@php($isNew = $deliveryMan === null)
<x-k.part :title="translate('who_is_the_rider')" :lead="translate('customers_see_the_name_and_the_face_of_the_rider_on_their_way')">
    <div class="k-newcomer">
        <x-k.field class="k-who__face" :label="translate('Deliveryman_Image')" for="rider-face" required>
            <x-k.drop round for="rider-face" :src="$deliveryMan?->image_full_url ? getStorageImages(path: $deliveryMan->image_full_url, type: 'backend-placeholder') : null">
                <input type="file" data-picture="person" name="image" id="rider-face" class="upload-file__input single_file_input" @required(!$deliveryMan?->image_full_url)
                       data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" data-required-msg="{{ translate('Deliveryman_image_field_is_required') }}">
            </x-k.drop>
            <x-media-guide for="person" />
        </x-k.field>
        <div class="k-who__lines">
            <x-k.field class="form-group" :label="translate('first_Name')" for="rider-first" required>
                <input type="text" id="rider-first" value="{{ $isNew ? old('f_name') : $deliveryMan['f_name'] }}" name="f_name" class="form-control" placeholder="{{ translate('example_first_name') }}"
                       data-required-msg="{{ translate('first_Name_field_is_required') }}" data-maxlength="50" autocomplete="off" required>
                <x-k.room most="50" />
            </x-k.field>
            <x-k.field class="form-group" :label="translate('last_Name')" for="rider-last" required>
                <input type="text" id="rider-last" value="{{ $isNew ? old('l_name') : $deliveryMan['l_name'] }}" name="l_name" class="form-control" placeholder="{{ translate('example_family_name') }}"
                       data-required-msg="{{ translate('last_name_field_is_required') }}" data-maxlength="50" autocomplete="off" required>
                <x-k.room most="50" />
            </x-k.field>
            <x-k.field class="k-who__whole" :label="translate('phone')" for="rider-phone" required>
                <input type="tel" id="rider-phone" value="{{ $isNew ? old('phone') : $deliveryMan->countryCodeWithItsPlus($deliveryMan['country_code']) . $deliveryMan['phone'] }}" name="phone" class="form-control"
                       placeholder="{{ HomeCountry::numberLike() }}" data-required-msg="{{ translate('phone_field_is_required') }}" required>
            </x-k.field>
            <x-k.field class="k-who__whole" :label="translate('address')" for="address">
                <textarea name="address" class="form-control" id="address" rows="1" placeholder="{{ translate('where_the_rider_lives') }}">{{ $isNew ? old('address') : $deliveryMan['address'] }}</textarea>
            </x-k.field>
        </div>
    </div>
</x-k.part>

<x-k.part :title="translate('papers_of_the_rider')" :lead="translate('Upload_the_documents_that_help_verify_and_identify_the_deliveryman.')">
    <fieldset class="k-papers">
        <legend class="k-field__label">{{ translate('identity_Type') }}</legend>
        @foreach (['passport' => translate('passport'), 'driving_license' => translate('driving_License'), 'nid' => translate('NID'), 'company_id' => translate('company_ID')] as $kind => $kindName)
            <label class="k-idpaper is-{{ $kind }}">
                <input type="radio" name="identity_type" value="{{ $kind }}" @checked(($deliveryMan['identity_type'] ?? null ?: 'passport') === $kind)>
                <i class="k-idpaper__sheet" aria-hidden="true"></i><span>{{ $kindName }}</span>
            </label>
        @endforeach
    </fieldset>
    <x-k.field class="k-papers__number" :label="translate('identity_Number')" for="rider-paper">
        <input type="text" id="rider-paper" name="identity_number" value="{{ $isNew ? old('identity_number') : $deliveryMan['identity_number'] }}" class="form-control" dir="ltr" autocomplete="off" placeholder="DH-23434-LS">
    </x-k.field>
    <div class="k-field">
        <span class="k-field__label">{{ translate('Deliveryman_Identity_Image') }}</span>
        <div class="k-tabletop">
            <div data-picture="identity_photo" class="multi_image_picker" data-ratio="1/1" data-field-name="identity_image[]" data-max-count="5" data-max-filesize="{{ getFileUploadMaxSize() }}"
                 @if ($isNew) data-required="true" data-required-msg="{{ translate('Employee_Identity_Image_is_required') }}" @endif
                 data-allowed-formats="{{ getFileUploadFormats(skip: '.svg,.gif') }}" data-validation-error-msg="{{ translate('File_size_is_too_large_Maximum_') . ' ' . getFileUploadMaxSize() . ' ' . 'MB' }}">
                @foreach ($deliveryMan['identity_image'] ?? null ? $deliveryMan->identity_images_full_url : [] as $img)
                    @php($unique_id = rand(1111, 9999))
                    <div class="upload-file k-tabletop__paper">
                        <span class="upload-file__wrapper"><img class="upload-file-img" loading="lazy" id="additional_Image_{{ $unique_id }}" src="{{ getStorageImages(path: $img, type: 'backend-basic') }}" data-default-src="{{ getStorageImages(path: $img, type: 'backend-basic') }}" alt="{{ translate('Deliveryman_Identity_Image') }}"></span>
                        <span class="overlay k-tabletop__look"><button type="button" class="k-round k-round--small view_btn" data-img="#additional_Image_{{ $unique_id }}" aria-label="{{ translate('look_at_the_picture') }}"><x-k.icon name="eye" :size="17" /></button></span>
                    </div>
                @endforeach
            </div>
        </div>
        @if ($deliveryMan['identity_image'] ?? null)<span class="k-field__hint">{{ translate('pictures_you_lay_down_now_take_the_place_of_these') }}</span>@endif
        <x-media-guide for="identity_photo" />
    </div>
</x-k.part>

<x-k.part :title="translate('what_the_rider_opens_the_app_with')" :lead="$isNew ? translate('tell_the_rider_these_two_in_person') : translate('leave_the_password_empty_to_keep_the_one_they_have')">
    <div class="k-who__lines">
        <x-k.field class="k-who__whole" :label="translate('email')" for="rider-mail" required>
            <input type="email" id="rider-mail" value="{{ $isNew ? old('email') : $deliveryMan['email'] }}" name="email" class="form-control" dir="ltr" autocomplete="off" placeholder="name@example.com" data-required-msg="{{ translate('email_field_is_required') }}" required>
        </x-k.field>
        <x-k.field :label="translate('password')" for="user_password" :required="$isNew">
            <div class="input-group" dir="ltr">
                <input type="password" class="js-toggle-password form-control password-check" name="password" id="user_password" data-hs-toggle-password-options='{"target": "#changePassTarget", "defaultClass": "is-hidden", "showClass": "is-shown", "classChangeTarget": "#changePassTarget"}' minlength="8" autocomplete="new-password" data-required-msg="{{ translate('password_field_is_required') }}" @required($isNew)>
                <div id="changePassTarget" class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
            </div>
        </x-k.field>
        <x-k.field :label="translate('confirm_password')" for="confirm_password" :required="$isNew">
            <div class="input-group" dir="ltr">
                <input type="password" class="js-toggle-password form-control" name="confirm_password" id="confirm_password" data-hs-toggle-password-options='{"target": "#changeConfirmPassTarget", "defaultClass": "is-hidden", "showClass": "is-shown", "classChangeTarget": "#changeConfirmPassTarget"}' autocomplete="new-password" data-required-msg="{{ translate('confirm_password_field_is_required') }}" @required($isNew)>
                <div id="changeConfirmPassTarget" class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
            </div>
        </x-k.field>
    </div>
    @include('admin-views.employee.partials._key')
</x-k.part>
