@extends('layouts.admin.app')

@section('title', translate('add_new_Vendor'))

@use('App\Services\Storefront\HomeCountry')

@section('content')
    <x-k.area name="shops" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('open_a_new_shop')" :back="route('admin.vendors.vendor-list')" :backLabel="translate('vendor_List')" />

        <x-k.bench class="k-building">
            <form action="{{ route('admin.vendors.add') }}" enctype="multipart/form-data" id="add-vendor-form" method="POST"
                  data-message="{{ translate('should_this_shop_open_now') }}" data-redirect-route="{{ route('admin.vendors.vendor-list') }}"
                  class="k-pane k-sheet form-advance-validation form-advance-inputs-validation form-advance-file-validation" novalidate="novalidate">
                @csrf
                <input type="hidden" name="status" value="approved">
                <input type="hidden" name="from_submit" value="admin">

                <x-k.part :title="translate('who_runs_this_shop')" :lead="translate('with_these_the_owner_signs_in_and_we_reach_the_person')">
                    <div class="k-building__person">
                        <x-k.field class="k-building__face" :label="translate('Vendor_Image')" for="custom-file-upload" required>
                            <x-k.drop round for="custom-file-upload">
                                <input type="file" data-picture="person" name="image" id="custom-file-upload" class="upload-file__input single_file_input"
                                       data-required-msg="{{ translate('vendor_image_is_required') }}" data-max-size="{{ getFileUploadMaxSize() }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" required>
                            </x-k.drop>
                            <x-media-guide for="person" />
                        </x-k.field>
                        <div class="k-building__fields">
                            <x-k.field :label="translate('first_name')" for="exampleFirstName" required>
                                <input type="text" class="form-control form-control-user" id="exampleFirstName" name="f_name" value="{{ old('f_name') }}" autocomplete="off"
                                       data-required-msg="{{ translate('first_name_is_required') }}" placeholder="{{ translate('example_first_name') }}" required>
                            </x-k.field>
                            <x-k.field :label="translate('last_name')" for="exampleLastName" required>
                                <input type="text" class="form-control form-control-user" id="exampleLastName" name="l_name" value="{{ old('l_name') }}" autocomplete="off"
                                       data-required-msg="{{ translate('last_name_is_required') }}" placeholder="{{ translate('example_family_name') }}" required>
                            </x-k.field>
                            <x-k.field class="k-building__whole" :label="translate('phone')" for="phone_number" required>
                                <input type="tel" class="form-control form-control-user" id="phone_number" name="phone" value=""
                                       data-required-msg="{{ translate('phone_number_is_required') }}" placeholder="{{ HomeCountry::numberLike() }}" required>
                            </x-k.field>
                            <x-k.field class="k-building__whole" :label="translate('email')" for="exampleInputEmail" required>
                                <input type="email" class="form-control form-control-user" id="exampleInputEmail" name="email" dir="ltr" value="{{ old('email') }}" autocomplete="off"
                                       data-required-msg="{{ translate('email_field_is_required') }}" placeholder="name@example.com" required>
                            </x-k.field>
                            <x-k.field :label="translate('password')" for="user_password" required>
                                <div class="input-group" dir="ltr">
                                    <input type="password" class="js-toggle-password form-control password-check" name="password" id="user_password" minlength="8" autocomplete="new-password"
                                           data-required-msg="{{ translate('password_is_required') }}" aria-describedby="k-password-rules" required>
                                    <div id="changePassTarget" class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
                                </div>
                            </x-k.field>
                            <x-k.field :label="translate('confirm_password')" for="confirm_password" required>
                                <div class="input-group" dir="ltr">
                                    <input type="password" class="js-toggle-password form-control" name="confirm_password" id="confirm_password" autocomplete="new-password"
                                           data-required-msg="{{ translate('confirm_password_is_required') }}" aria-describedby="k-same" required>
                                    <div id="changeConfirmPassTarget" class="input-group-append changePassTarget"><a class="k-round k-round--small" href="javascript:" aria-label="{{ translate('show_password') }}"><x-k.icon name="eye" :size="17" /></a></div>
                                </div>
                                <span class="k-field__error pass" id="k-same" role="status" data-k-not-the-same hidden>{{ translate('the_two_passwords_are_not_the_same') }}</span>
                            </x-k.field>
                            <ul class="k-password-rules" id="k-password-rules" data-k-rules>
                                <li data-k-is=".{8}">{{ translate('eight_characters_or_more') }}</li>
                                <li data-k-is="(?=.*[a-z])(?=.*[A-Z])">{{ translate('a_capital_and_a_small_letter') }}</li>
                                <li data-k-is="\d">{{ translate('a_digit_in_it') }}</li>
                                <li data-k-is="\W">{{ translate('a_sign_such_as_the_at_sign') }}</li>
                                <li data-k-is="^\S+$">{{ translate('no_spaces_in_it') }}</li>
                            </ul>
                        </div>
                    </div>
                </x-k.part>

                <x-k.part :title="translate('what_stands_on_the_sign')" :lead="translate('customers_read_the_name_and_the_address_on_the_page_of_the_shop')">
                    <div class="k-building__fields">
                        <x-k.field :label="translate('shop_name')" for="shop_name" required>
                            <input type="text" class="form-control form-control-user" id="shop_name" name="shop_name" value="{{ old('shop_name') }}" autocomplete="off"
                                   data-required-msg="{{ translate('shop_name_is_required') }}" placeholder="{{ translate('example_name_of_a_shop') }}" required>
                        </x-k.field>
                        <x-k.field class="form-group" :label="translate('shop_address')" for="shop_address" required>
                            <textarea name="shop_address" class="form-control text-area-max" id="shop_address" rows="1" data-maxlength="100" maxlength="100"
                                      data-required-msg="{{ translate('shop_address_is_required') }}" placeholder="{{ translate('example_address_of_a_shop') }}" required>{{ old('shop_address') }}</textarea>
                            <x-k.room most="100" />
                        </x-k.field>
                    </div>
                </x-k.part>

                <x-k.part :title="translate('what_customers_see_from_the_street')" :lead="translate('the_cover_fills_the_window_and_the_logo_hangs_in_the_door')">
                    <div class="k-building__pictures">
                        <x-k.field :label="translate('Shop_cover_image')" for="banner-upload" required>
                            <x-k.drop shape="8/3" for="banner-upload">
                                <input type="file" data-picture="vendor_cover" name="banner" id="banner-upload" class="upload-file__input single_file_input"
                                       data-max-size="{{ getFileUploadMaxSize() }}" data-required-msg="{{ translate('shop_cover_image_is_required') }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" required>
                            </x-k.drop>
                            <x-media-guide for="vendor_cover" />
                        </x-k.field>
                        <x-k.field :label="translate('Shop_logo')" for="logo-upload" required>
                            <x-k.drop shape="1/1" for="logo-upload">
                                <input type="file" data-picture="vendor_avatar" name="logo" id="logo-upload" class="upload-file__input single_file_input"
                                       data-max-size="{{ getFileUploadMaxSize() }}" data-required-msg="{{ translate('shop_logo_is_required') }}" accept="{{ getFileUploadFormats(skip: '.svg,.gif') }}" required>
                            </x-k.drop>
                            <x-media-guide for="vendor_avatar" />
                        </x-k.field>
                    </div>
                </x-k.part>

                <x-k.part :title="translate('papers_of_the_tax_office')" :lead="translate('not_needed_today_the_owner_can_add_them_later')">
                    <div class="k-building__papers">
                        <div class="k-building__fields">
                            <x-k.field :label="translate('taxpayer_identification_number(TIN)')" for="tax_identification_number">
                                <input class="form-control" type="text" name="tax_identification_number" id="tax_identification_number" value="{{ old('tax_identification_number') }}" autocomplete="off" placeholder="{{ translate('type_your_TIN_number') }}">
                            </x-k.field>
                            <x-k.field :label="translate('Expire_Date')" for="tin_expire_date">
                                <input type="text" class="js-daterangepicker_single-date-with-placeholder-add-new-vendor form-control" name="tin_expire_date" id="tin_expire_date" value="" placeholder="{{ translate('click_to_add_date') }}" readonly>
                                <span class="k-field__hint" data-k-mirror="tin_expire_date" data-k-mirror-as="day"></span>
                            </x-k.field>
                        </div>
                        <x-k.field :label="translate('TIN_Certificate')" for="tin_certificate">
                            <div class="k-certificate" data-k-certificate>
                                <input type="file" data-picture="tax_certificate" name="tin_certificate" id="tin_certificate" class="k-certificate__input"
                                       data-max-size="{{ getFileUploadMaxSize(type: 'file') }}" accept=".pdf,.doc,.jpg,.docx,.jpeg">
                                <span class="k-certificate__sheet">
                                    <img src="" alt="" hidden>
                                    <x-k.icon name="file" :size="26" />
                                    <b data-k-file-name data-k-empty="{{ translate('lay_the_certificate_here') }}" dir="auto">{{ translate('lay_the_certificate_here') }}</b>
                                </span>
                                <span class="k-certificate__ways" hidden>
                                    <a class="k-round k-round--small" target="_blank" rel="noopener" aria-label="{{ translate('look_at_the_paper') }}"><x-k.icon name="eye" :size="17" /></a>
                                    <button type="button" class="k-round k-round--small" aria-label="{{ translate('take_the_paper_away') }}"><x-k.icon name="trash" :size="17" /></button>
                                </span>
                            </div>
                            <x-media-guide for="tax_certificate" />
                        </x-k.field>
                    </div>
                </x-k.part>

                <x-k.step-up id="vendor-add" class="k-building__proof" />

                <x-k.save making>
                    <button type="reset" id="reset_btn" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('open_the_shop') }}</button>
                </x-k.save>
            </form>
            <x-slot:side><x-k.look :title="translate('the_shop_as_it_is_built')">@include('admin-views.vendor.partials._front-rising')</x-k.look></x-slot:side>
        </x-k.bench>
    </div>
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/new/back-end/js/admin/vendor.js') }}"></script>
@endpush
