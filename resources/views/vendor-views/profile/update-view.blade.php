@extends('layouts.vendor.app')

@php($isAboutThePassword = request('tab') === 'password')

@section('title', $isAboutThePassword ? translate('my_password') : translate('my_card'))

@use('App\Services\Storefront\HomeCountry')

@section('content')
    <x-k.area name="team" script />
    <div class="content container-fluid">
        <x-k.page-header :title="$isAboutThePassword ? translate('my_password') : translate('my_card')"
                         :subtitle="$isAboutThePassword ? translate('choose_one_that_you_use_nowhere_else') : translate('so_those_who_work_with_you_know_you')"
                         :back="route('vendor.dashboard.index')" :backLabel="translate('dashboard')" />
        <x-k.way :label="translate('profile_Settings')">
            <x-k.way-to :href="route('vendor.profile.update', ['id' => $vendor->id])" :open="!$isAboutThePassword"><x-k.icon name="user" :size="17" />{{ translate('my_card') }}</x-k.way-to>
            <x-k.way-to :href="route('vendor.profile.update', ['id' => $vendor->id, 'tab' => 'password'])" :open="$isAboutThePassword"><x-k.icon name="key" :size="17" />{{ translate('my_password') }}</x-k.way-to>
        </x-k.way>

        @if(empty(request('tab')) || request('tab') != 'password')
            <div class="k-mine k-mine--beside" data-k-bench>
                <div class="k-pane k-night k-mine__stage">
                    <div class="k-mycard">
                        <span class="k-mycard__face" aria-hidden="true"><x-k.icon name="user" :size="30" /><img data-k-mirror-picture="image" @if ($vendor->image) src="{{ getStorageImages(path: $vendor->image_full_url, type: 'backend-profile') }}" @else hidden @endif alt=""></span>
                        <img class="k-mycard__mark" src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-green.svg') }}" alt="">
                        <p><b><bdi><span data-k-mirror="f_name">{{ $vendor->f_name }}</span> <span data-k-mirror="l_name">{{ $vendor->l_name }}</span></bdi></b><span dir="auto">{{ $vendor->shop?->name }}</span></p>
                        <p class="k-mycard__reach"><bdi dir="ltr" data-k-mirror="phone"></bdi><bdi dir="ltr" data-k-mirror="email"></bdi></p>
                    </div>
                </div>
                <form action="{{ route('vendor.profile.update', [$vendor->id]) }}" method="post" enctype="multipart/form-data" id="update-profile-form"
                      class="k-pane k-mine__form form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate" data-k-first-what-is-wrong>
                    @csrf
                    <div class="k-newcomer">
                        <x-k.field class="k-who__face" :label="translate('photo')" for="custom-file-upload">
                            <x-k.drop round for="custom-file-upload" :src="$vendor->image ? getStorageImages(path:$vendor->image_full_url, type:'backend-profile') : null">
                                <input type="file" data-picture="person" name="image" id="custom-file-upload" class="upload-file__input single_file_input"
                                       data-max-size="{{ getFileUploadMaxSize() }}" data-required-msg="{{ translate('profile_image_is_required') }}" accept="{{ getFileUploadFormats(skip: '.svg') }}">
                            </x-k.drop>
                            <x-media-guide for="person" />
                        </x-k.field>
                        <div class="k-who__lines">
                            <x-k.field :label="translate('first_Name')" for="firstNameLabel" required>
                                <input type="text" class="form-control" name="f_name" id="firstNameLabel" value="{{ $vendor->f_name }}" autocomplete="given-name" dir="auto" data-required-msg="{{ translate('write_your_name') }}" required>
                            </x-k.field>
                            <x-k.field :label="translate('last_Name')" for="lastNameLabel" required>
                                <input type="text" class="form-control" name="l_name" id="lastNameLabel" value="{{ $vendor->l_name }}" autocomplete="family-name" dir="auto" data-required-msg="{{ translate('write_your_name') }}" required>
                            </x-k.field>
                            <x-k.field class="k-who__whole" :label="translate('phone_Number')" for="phoneLabel" required>
                                <input class="form-control form-control-user phone-input-with-country-picker" type="tel" id="phoneLabel" value="{{ $vendor->phone ?? old('phone')}}" name="phone" placeholder="{{ HomeCountry::numberLike() }}" data-required-msg="{{ translate('write_your_phone_number') }}" required>
                            </x-k.field>
                            <x-k.field class="k-who__whole" :label="translate('email')" for="newEmailLabel" :hint="translate('you_can_login_to_your_panel_by_using_this_email')">
                                <input type="email" class="form-control" name="email" id="newEmailLabel" dir="ltr" value="{{$vendor->email}}" readonly>
                            </x-k.field>
                        </div>
                    </div>
                    <x-k.save>
                        <button type="button" data-form-id="update-profile-form" data-message="{{ asked(translate('want_to_update_vendor_info')) }}" class="k-btn k-btn--primary {{config('app.mode')!='demo'?'form-submit':'call-demo-alert'}}">{{ translate('save_Changes') }}</button>
                    </x-k.save>
                </form>
            </div>
        @else
            <form id="update-password-form" class="k-mine k-mine--key" action="{{ route('vendor.profile.update',[auth('seller')->id()]) }}" method="POST" enctype="multipart/form-data" data-k-first-what-is-wrong>
                @method('PATCH')
                @csrf
                <div class="k-pane k-night k-mine__stage" aria-hidden="true">
                    <div class="k-mydoor">
                        <span class="k-mydoor__room"><img src="{{ dynamicAsset(path: 'public/assets/lavkoo/brand/lavkoo-monogram-green.svg') }}" alt=""></span>
                        <span class="k-mydoor__leaf"><i></i></span>
                    </div>
                </div>
                <div id="password-div" class="k-pane k-mine__form">
                    <div class="k-who__lines">
                        <x-k.field :label="translate('your_present_password')" for="presentPassword" :hint="\App\Services\Identity\ProofBeforeAWeightyChange::sentence()">
                            <input type="password" class="form-control" id="presentPassword" autocomplete="current-password" name="current_password" dir="ltr">
                        </x-k.field>
                        <x-k.field :label="translate('new_password')" for="newPassword" required>
                            <div class="input-group" dir="ltr">
                                <input type="password" class="js-toggle-password form-control password-check" id="newPassword" autocomplete="new-password" name="password" required minlength="8" data-required-msg="{{ translate('password_field_is_required') }}"
                                       data-hs-toggle-password-options='{"target": "#changePassTarget", "defaultClass": "is-hidden", "showClass": "is-shown", "classChangeTarget": "#changePassTarget"}'>
                                <div id="changePassTarget" class="input-group-append"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
                            </div>
                        </x-k.field>
                        <x-k.field :label="translate('write_it_once_more')" for="confirmNewPasswordLabel" required>
                            <div class="input-group" dir="ltr">
                                <input type="password" class="js-toggle-password form-control" id="confirmNewPasswordLabel" autocomplete="new-password" name="confirm_password" required minlength="8" data-required-msg="{{ translate('confirm_password_field_is_required') }}"
                                       data-hs-toggle-password-options='{"target": "#changeConfirmPassTarget", "defaultClass": "is-hidden", "showClass": "is-shown", "classChangeTarget": "#changeConfirmPassTarget"}'>
                                <div id="changeConfirmPassTarget" class="input-group-append"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
                            </div>
                        </x-k.field>
                    </div>
                    @include('admin-views.employee.partials._key')
                    <div class="k-mine__foot">
                        <p>{{ translate('you_need_the_new_one_from_the_next_sign_in') }}</p>
                        <button type="button" data-form-id="update-password-form" data-message="{{ asked(translate('want_to_update_vendor_password')) }}" class="k-btn k-btn--primary {{config('app.mode')!='demo'?'form-submit':'call-demo-alert'}}">{{ translate('save_Changes') }}</button>
                    </div>
                </div>
            </form>
        @endif
    </div>
@endsection
