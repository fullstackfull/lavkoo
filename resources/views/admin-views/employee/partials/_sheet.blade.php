{{-- What is written down about somebody who works here: who they are, what they may open, their papers, and what they sign in with. Expects `employee`, null for somebody new, `roles`, and `markets`. --}}
@php
    use App\Services\Staff\DoorsOfTheRoles;
    use App\Services\Storefront\HomeCountry;
    use App\Services\Storefront\StorefrontResolver;

    $isNew = $employee === null;
    $itsRole = $isNew ? old('role_id') : $employee['admin_role_id'];
    $kindOfPaper = $isNew ? old('identify_type') : $employee['identify_type'];
@endphp
<x-k.part :title="translate('who_is_it')">
    <div class="k-newcomer">
        <x-k.field class="k-who__face" :label="translate('Employee_Image')" for="employee-face" required>
            <x-k.drop round for="employee-face" :src="!$isNew && $employee['image'] ? getStorageImages(path: $employee->image_full_url, type: 'backend-placeholder') : null">
                <input type="file" data-picture="person" name="image" id="employee-face" class="upload-file__input single_file_input" @required($isNew)
                       data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" data-required-msg="{{ translate('employee_image_field_is_required') }}">
            </x-k.drop>
            <x-media-guide for="person" />
        </x-k.field>
        <div class="k-who__lines">
            <x-k.field class="k-who__whole" :label="translate('full_name')" for="name" required>
                <input type="text" name="name" class="form-control" id="name" value="{{ $isNew ? old('name') : $employee['name'] }}" placeholder="{{ translate('example_first_name') }}" autocomplete="off" data-required-msg="{{ translate('full_name_field_is_required') }}" required>
            </x-k.field>
            <x-k.field class="k-who__whole" :label="translate('phone_number')" for="employee-phone" required>
                <input type="tel" id="employee-phone" class="form-control form-control-user" value="{{ $isNew ? old('phone') : $employee['phone'] }}" placeholder="{{ HomeCountry::numberLike() }}" name="phone" data-required-msg="{{ translate('phone_number_field_is_required') }}" required>
            </x-k.field>
        </div>
    </div>
</x-k.part>

<x-k.part :title="translate('what_may_they_open')" :lead="translate('the_role_decides_it_and_the_doors_beside_light_up')">
    <div class="k-who__lines">
        <x-k.field :label="translate('role')" for="role_id" required>
            <select class="form-select" name="role_id" id="role_id" data-required-msg="{{ translate('role_field_is_required') }}" required data-k-role>
                <option value="" @selected(!$itsRole) disabled>{{ translate('choose_a_role') }}</option>
                @foreach ($roles as $role)
                    @php($opens = DoorsOfTheRoles::readingOf(moduleAccess: $role['module_access'])['open'])
                    <option value="{{ $role->id }}" data-opens="{{ implode(' ', $opens) }}" @if ($role->status != 1) data-off @endif @selected($itsRole == $role->id)>{{ ucfirst($role->name) }}</option>
                @endforeach
            </select>
            <span class="k-field__hint"><a href="{{ route('admin.custom-role.create') }}">{{ translate('see_or_write_the_roles') }}</a></span>
        </x-k.field>
        @if ($markets !== null || StorefrontResolver::fromConfig()->isEnabled())
            <div class="k-field">
                <span class="k-field__label">{{ translate('where_they_work') }}</span>
                <p class="k-whereabouts">@include('admin-views.employee.partials._markets', ['named' => true])</p>
                <span class="k-field__hint">{{ translate('a_person_is_held_to_certain_markets_on_the_server_not_here') }}</span>
            </div>
        @endif
    </div>
</x-k.part>

<x-k.part :title="translate('their_papers')" :lead="translate('Upload_the_documents_that_help_verify_and_identify_the_employee.')">
    <fieldset class="k-papers">
        <legend class="k-field__label">{{ translate('identify_Type') }}</legend>
        @foreach (['nid' => translate('NID'), 'passport' => translate('passport')] as $kind => $kindName)
            <label class="k-idpaper is-{{ $kind }}">
                <input type="radio" name="identify_type" value="{{ $kind }}" @checked($kindOfPaper === $kind)>
                <i class="k-idpaper__sheet" aria-hidden="true"></i><span>{{ $kindName }}</span>
            </label>
        @endforeach
    </fieldset>
    <x-k.field class="k-papers__number" :label="translate('Identify_Number')" for="identify_number" :hint="translate('digits_only')">
        <input type="number" name="identify_number" value="{{ $isNew ? old('identify_number') : $employee['identify_number'] }}" class="form-control" placeholder="9876123123" id="identify_number" autocomplete="off">
    </x-k.field>
    <div class="k-field">
        <span class="k-field__label">{{ translate('Employee_Identity_Image') }}</span>
        <div class="k-tabletop">
            <div data-picture="identity_photo" class="multi_image_picker" data-ratio="1/1" data-field-name="identity_image[]" data-max-count="5" data-max-filesize="{{ getFileUploadMaxSize() }}"
                 @if ($isNew) data-required="true" data-required-msg="{{ translate('Employee_Identity_Image_is_required') }}" @endif
                 data-allowed-formats="{{ getFileUploadFormats(skip: '.svg,.gif') }}" data-validation-error-msg="{{ translate('File_size_is_too_large_Maximum_') . ' ' . getFileUploadMaxSize() . ' ' . 'MB' }}">
                @foreach (!$isNew && $employee['identify_image'] ? $employee->identify_images_full_url : [] as $img)
                    @php($unique_id = rand(1111, 9999))
                    <div class="upload-file k-tabletop__paper">
                        <span class="upload-file__wrapper"><img class="upload-file-img" loading="lazy" id="additional_Image_{{ $unique_id }}" src="{{ getStorageImages(path: $img, type: 'backend-basic') }}" data-default-src="{{ getStorageImages(path: $img, type: 'backend-basic') }}" alt="{{ translate('Employee_Identity_Image') }}"></span>
                        <span class="overlay k-tabletop__look"><button type="button" class="k-round k-round--small view_btn" data-img="#additional_Image_{{ $unique_id }}" aria-label="{{ translate('look_at_the_picture') }}"><x-k.icon name="eye" :size="17" /></button></span>
                    </div>
                @endforeach
            </div>
        </div>
        @if (!$isNew && $employee['identify_image'] && $employee->identify_images_full_url)<span class="k-field__hint">{{ translate('pictures_you_lay_down_now_take_the_place_of_these') }}</span>@endif
        <x-media-guide for="identity_photo" />
    </div>
</x-k.part>

<x-k.part :title="translate('what_they_sign_in_with')" :lead="$isNew ? translate('tell_them_these_two_in_person') : translate('leave_the_password_empty_to_keep_the_one_they_have')">
    <div class="k-who__lines">
        <x-k.field class="k-who__whole" :label="translate('email')" for="email" required>
            <input type="email" name="email" value="{{ $isNew ? old('email') : $employee['email'] }}" class="form-control" id="email" dir="ltr" autocomplete="off" placeholder="name@example.com" required data-required-msg="{{ translate('email_field_is_required') }}">
        </x-k.field>
        <x-k.field :label="translate('password')" for="user_password" :required="$isNew">
            <div class="input-group" dir="ltr">
                <input type="password" class="js-toggle-password form-control password-check" name="password" id="user_password" autocomplete="new-password" data-required-msg="{{ translate('password_field_is_required') }}" @required($isNew)>
                <div id="changePassTarget" class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
            </div>
        </x-k.field>
        <x-k.field :label="translate('confirm_password')" for="confirm_password" :required="$isNew">
            <div class="input-group" dir="ltr">
                <input type="password" class="js-toggle-password form-control" name="confirm_password" id="confirm_password" autocomplete="new-password" data-required-msg="{{ translate('confirm_password_field_is_required') }}" @required($isNew)>
                <div id="changeConfirmPassTarget" class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
            </div>
        </x-k.field>
    </div>
    @include('admin-views.employee.partials._key')
</x-k.part>
