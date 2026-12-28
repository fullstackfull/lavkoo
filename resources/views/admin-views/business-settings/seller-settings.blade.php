@extends('layouts.admin.app')

@section('title', translate('Vendor_Settings'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')

        <form class="k-openform" data-k-bench action="{{ route('admin.business-settings.vendor-settings.update-vendor-settings') }}" method="post" id="update-vendor-settings-form">
            @csrf
            @include('admin-views.business-settings.seller-settings._house')

            <section class="k-spare" data-k-part="{{ translate('forget_password_setup') }}" aria-labelledby="the-spare-key">
                <div class="k-spare__head">
                    <h2 id="the-spare-key">{{ translate('forget_password_setup') }}</h2>
                    <p>{{ translate('setup_how_vendors_can_recover_their_forgotten_passwords') }}</p>
                </div>
                <div class="k-choices" role="radiogroup" aria-label="{{ translate('select_verification_option') }}">
                    <div class="k-choice k-choice--pictured">
                        <x-k.scene name="receipt" :height="76" />
                        <input class="form-check-input radio--input" type="radio" name="vendor_forgot_password_method" id="verification_by_email" value="email" {{ getWebConfig(name: 'vendor_forgot_password_method') == 'email' ? 'checked' : '' }}>
                        <label for="verification_by_email">{{ translate('Email') }}</label>
                        <p>{{ translate('vendor_will_recover_his_password_though_email') }}<br><a href="{{ route('admin.third-party.mail.index') }}" target="_blank">{{ translate('Email_Configuration') }}</a></p>
                    </div>
                    <div class="k-choice k-choice--pictured">
                        <x-k.scene name="chat" :height="76" />
                        <input class="form-check-input radio--input" type="radio" value="phone" name="vendor_forgot_password_method" id="verification_by_phone" {{ (getWebConfig(name: 'vendor_forgot_password_method') ?? 'phone') == 'phone' ? 'checked' : '' }}>
                        <label for="verification_by_phone">{{ translate('Phone') }} ({{ translate('OTP') }})</label>
                        <p>{{ translate('vendor_will_recover_his_password_though_otp') }}<br><a href="{{ route('admin.third-party.sms-module') }}" target="_blank">{{ translate('OTP_Configuration') }}</a></p>
                    </div>
                </div>
            </section>

            <x-k.save>
                <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                <button type="submit" class="btn btn-primary">{{ translate('save_information') }}</button>
            </x-k.save>
        </form>
    </div>
    @include("layouts.admin.partials.offcanvas._seller-settings")
@endsection
