@extends('layouts.admin.app')

@section('title', translate('delivery_Man_Settings'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')

        <div class="k-pane k-night k-rider" data-k-bench>
            <section class="k-rider__proof">
                <h2>{{ translate('Proof_of_Delivery') }}</h2>
                <p>{{ translate('this_option_allow_the_deliveryman_to_upload_a_picture_as_a_proof_of_delivery') }}</p>
                <form action="{{ route('admin.business-settings.delivery-man-settings.upload-picture') }}" method="post" enctype="multipart/form-data" id="upload_picture_on_delivery-form" data-id="upload_picture_on_delivery-form">
                    @csrf
                    <label class="k-rider__switch" for="upload_picture_on_delivery">
                        <span class="k-line__name">{{ translate('upload_Picture') }}</span>
                        <span class="switcher">
                            <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="upload_picture_on_delivery" id="upload_picture_on_delivery" {{ ($data && $data->value == 1) ? 'checked':'' }}
                                   data-modal-type="input-change-form"
                                   data-modal-form="#upload_picture_on_delivery-form"
                                   data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/upload-picture-on.png') }}"
                                   data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/upload-picture-off.png') }}"
                                   data-on-title="{{ translate('by_Turning_ON_Picture_Upload_on_Delivery')}}"
                                   data-off-title="{{ translate('by_Turning_OFF_Picture_Upload_on_Delivery')}}"
                                   data-on-message="<p>{{ translate('if_enabled_deliverymen_can_upload_picture_at_the_order_deliveries_time')}}</p>"
                                   data-off-message="<p>{{ translate('if_enabled_deliverymen_can_not_upload_picture_at_the_order_deliveries_time')}}</p>">
                            <span class="switcher_control"></span>
                        </span>
                    </label>
                </form>
                <p class="k-rider__at">{{ translate('it_counts_at_once_without_the_button_below') }}</p>
            </section>

            <div class="k-phone k-rider__phone" data-k-follows="upload_picture_on_delivery" aria-hidden="true">
                <div class="k-phone__screen">
                    <div class="k-rider__order"><b>{{ translate('order') }}</b><i></i></div>
                    <div class="k-rider__view"><i></i><x-k.scene name="parcel" :height="86" /></div>
                    <span class="k-rider__shot"><i></i></span>
                    <span class="k-rider__done"><x-k.icon name="check" :size="16" />{{ translate('delivered') }}</span>
                </div>
            </div>

            <form class="k-rider__key" action="{{ route('admin.business-settings.delivery-man-settings.update') }}" method="post" enctype="multipart/form-data" id="add_fund">
                @csrf
                <h2>{{ translate('Forget_Password_Setup') }}</h2>
                <p>{{ translate('setup_how_deliveryman_can_recover_their_forgotten_passwords.') }}</p>
                <div class="k-choices" role="radiogroup" aria-label="{{ translate('Select_Verification_Option') }}">
                    <div class="k-choice">
                        <input class="form-check-input radio--input" type="radio" value="email" name="deliveryman_forgot_password_method" id="verification_by_email" {{ getWebconfig(name: 'deliveryman_forgot_password_method') == 'email' ? 'checked' : '' }}>
                        <label for="verification_by_email">{{ translate('Email') }}</label>
                        <p>{{ translate('Delivery_man_will_recover_his_password_though_email_') }}<br><a href="{{ route('admin.third-party.mail.index') }}" target="_blank">{{ translate('Email_Configuration') }}</a></p>
                    </div>
                    <div class="k-choice">
                        <input class="form-check-input radio--input" type="radio" value="phone" name="deliveryman_forgot_password_method" id="verification_by_phone" {{ !getWebconfig(name: 'deliveryman_forgot_password_method') || getWebconfig(name: 'deliveryman_forgot_password_method') === 'phone' ? 'checked' : '' }}>
                        <label for="verification_by_phone">{{ translate('Phone') }} ({{ translate('OTP') }})</label>
                        <p>{{ translate('Delivery_man_will_recover_his_password_though_otp') }}<br><a href="{{ route('admin.third-party.sms-module') }}" target="_blank">{{ translate('OTP_Configuration') }}</a></p>
                    </div>
                </div>
                <x-k.save>
                    <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary">{{ translate('save_information') }}</button>
                </x-k.save>
            </form>
        </div>
    </div>
    @include("layouts.admin.partials.offcanvas._deliveryman-settings")
@endsection
