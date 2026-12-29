@extends('layouts.admin.app')

@php($isAboutThePassword = request('tab') === 'password')

@section('title', $isAboutThePassword ? translate('my_password') : translate('my_card'))

@use('App\Services\Storefront\HomeCountry')

@push('css_or_js')
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/back-end/plugins/intl-tel-input/css/intlTelInput.css') }}">
@endpush

@section('content')
    <x-k.area name="team" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$isAboutThePassword ? translate('my_password') : translate('my_card')"
                         :subtitle="$isAboutThePassword ? translate('choose_one_that_you_use_nowhere_else') : translate('so_those_who_work_with_you_know_you')"
                         :back="route('admin.dashboard.index')" :backLabel="translate('dashboard')" />
        <x-k.way :label="translate('profile_Settings')">
            <x-k.way-to :href="route('admin.profile.update', ['id' => auth('admin')->user()->id])" :open="!$isAboutThePassword"><x-k.icon name="user" :size="17" />{{ translate('my_card') }}</x-k.way-to>
            <x-k.way-to :href="route('admin.profile.update', ['id' => auth('admin')->user()->id, 'tab' => 'password'])" :open="$isAboutThePassword"><x-k.icon name="key" :size="17" />{{ translate('my_password') }}</x-k.way-to>
        </x-k.way>

        @if(empty(request('tab')) || request('tab') != 'password')
            <div class="k-mine" data-k-bench>
                @include('admin-views.profile.partials._card')
                <form action="{{ route('admin.profile.update', ['id' => $admin->id]) }}" method="post" enctype="multipart/form-data" id="admin-profile-form"
                      class="k-pane k-mine__form form-advance-validation form-advance-file-validation" novalidate="novalidate" data-k-first-what-is-wrong>
                    @csrf
                    <div class="k-newcomer">
                        <x-k.field class="k-who__face" :label="translate('photo')" for="my-face">
                            <x-k.drop round for="my-face" :src="$admin?->image ? getStorageImages(path: $admin->image_full_url, type: 'backend-profile') : null">
                                <input type="file" data-picture="person" name="image" id="my-face" class="upload-file__input single_file_input"
                                       data-required-msg="{{ translate('image_is_required') }}" data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats() }}" value="">
                            </x-k.drop>
                            <x-media-guide for="person" />
                        </x-k.field>
                        <div class="k-who__lines">
                            <x-k.field class="k-who__whole" :label="translate('full_name')" for="firstNameLabel" required>
                                <input type="text" class="form-control" name="name" id="firstNameLabel" value="{{ $admin->name }}" placeholder="{{ translate('example_first_name') }}" autocomplete="name" data-required-msg="{{ translate('full_name_field_is_required') }}" required>
                            </x-k.field>
                            <x-k.field class="k-who__whole" :label="translate('phone_Number')" for="phoneLabel" required>
                                <input class="form-control" type="tel" name="phone" id="phoneLabel" value="{{ $admin->phone }}" placeholder="{{ HomeCountry::numberLike() }}" data-required-msg="{{ translate('phone_number_field_is_required') }}" required>
                            </x-k.field>
                            <x-k.field class="k-who__whole" :label="translate('email')" for="newEmailLabel" :hint="translate('you_can_login_to_your_panel_by_using_this_email')" required>
                                <input type="email" class="form-control" name="email" id="newEmailLabel" dir="ltr" value="{{$admin->email}}" placeholder="name@example.com" autocomplete="email" data-required-msg="{{ translate('email_field_is_required') }}" required>
                            </x-k.field>
                        </div>
                    </div>
                    <x-k.step-up id="own-profile" class="k-own-word" />
                    <x-k.save>
                        <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                        <button type="button" data-id="admin-profile-form" data-message="{{ asked(translate('want_to_update_admin_info')) }}"
                                class="k-btn k-btn--primary {{config('app.mode')!='demo'?'form-alert':'call-demo-alert'}}">{{ translate('save_Changes') }}</button>
                    </x-k.save>
                </form>
            </div>
        @else
            <form class="k-mine k-mine--key change-admin-password-form" action="{{ route('admin.profile.update', ['id' => $admin->id]) }}" method="post" enctype="multipart/form-data" data-k-first-what-is-wrong>
                @csrf @method('patch')
                <div class="k-pane k-night k-mine__stage" aria-hidden="true">
                    <div class="k-mydoor">
                        <span class="k-mydoor__room"><img src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-green.svg') }}" alt=""></span>
                        <span class="k-mydoor__leaf"><i></i></span>
                    </div>
                </div>
                <div id="password-div" class="k-pane k-mine__form">
                    <div class="k-who__lines">
                        <x-k.field :label="translate('new_password')" for="newPassword" required>
                            <div class="input-group" dir="ltr">
                                <input type="password" class="js-toggle-password form-control password-check password-input-element" id="newPassword" autocomplete="new-password" name="password" required minlength="8"
                                       data-required-msg="{{ translate('password_field_is_required') }}">
                                <div id="changePassTarget" class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
                            </div>
                        </x-k.field>
                        <x-k.field :label="translate('write_it_once_more')" for="confirmNewPasswordLabel" required>
                            <div class="input-group" dir="ltr">
                                <input type="password" class="js-toggle-password form-control confirm-password-check confirm-password-input-element" name="confirm_password" required id="confirmNewPasswordLabel" autocomplete="new-password"
                                       data-required-msg="{{ translate('confirm_password_field_is_required') }}">
                                <div id="changeConfirmPassTarget" class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
                            </div>
                        </x-k.field>
                    </div>
                    @include('admin-views.employee.partials._key')
                    <x-k.step-up id="own-password" class="k-own-word" />
                    <div class="k-mine__foot">
                        <p>{{ translate('you_need_the_new_one_from_the_next_sign_in') }}</p>
                        <button type="{{ getDemoModeFormButton(type: 'button') }}" class="k-btn k-btn--primary {{ getDemoModeFormButton(type: 'class') }}">{{ translate('save_Changes') }}</button>
                    </div>
                </div>
            </form>
        @endif
    </div>
@endsection
