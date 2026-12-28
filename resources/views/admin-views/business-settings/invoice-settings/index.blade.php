@extends('layouts.admin.app')

@section('title', translate('invoice_Settings'))

@section('content')
    <x-k.area name="settings" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('business_Setup')" />
        @include('admin-views.business-settings.business-setup-inline-menu')
        @php
            $isWithIdentity = isset($invoiceSettings['business_identity_status']) && $invoiceSettings['business_identity_status'] == 1;
            $isWithLogo = isset($invoiceSettings['invoice_logo_status']) && $invoiceSettings['invoice_logo_status'] == 1;
            $logoType = $invoiceSettings['invoice_logo_type'] ?? 'default';
            $imagePath = storageLink('company', $invoiceSettings['image']['image_name'] ?? $invoiceSettings['image'], $invoiceSettings['image']['storage'] ?? 'public');
            $ownLogo = !empty($imagePath['path']) ? getStorageImages(path: $imagePath, type: 'backend-placeholder') : null;
        @endphp

        <form data-k-bench action="{{ route('admin.business-settings.invoice-settings.update') }}" method="post" enctype="multipart/form-data" id="update-invoice-settings" class="k-openform form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
            @csrf
            <header class="k-invoice__lead">
                <h2>{{ translate('this_is_your_invoice') }}</h2>
                <p>{{ translate('fill_it_in_where_it_stands_the_grey_lines_come_from_the_order') }}</p>
            </header>

            <div class="k-invoice">
                <section class="k-invoice__part k-invoice__part--logo" data-k-part="{{ translate('logo_on_invoice') }}">
                    <div class="k-invoice__logo" data-k-follows="invoice_logo_status" aria-hidden="true">
                        <img data-k-when="invoice_logo_type=default" src="{{ getStorageImages(path: getWebConfig(name: 'company_web_logo'), type: 'backend-logo') }}" alt="">
                        <span data-k-when="invoice_logo_type=custom"><img data-k-mirror-picture="image" src="{{ $ownLogo }}" alt="" @if (!$ownLogo) hidden @endif><i class="k-invoice__nologo">{{ translate('Upload_Logo') }}</i></span>
                    </div>
                    <div class="k-invoice__set">
                        <x-k.line :label="translate('logo_on_invoice')" for="invoice-logo-status" kind="switch">
                            <label class="switcher" for="invoice-logo-status">
                                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="invoice_logo_status" id="invoice-logo-status" {{ isset($invoiceLogoStatus['invoice_logo_status']) && $invoiceLogoStatus['invoice_logo_status'] == 1 ? 'checked' : '' }}
                                       data-modal-type="input-change"
                                       data-modal-form="#update-invoice-settings"
                                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/general-icon.png') }}"
                                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/general-icon.png') }}"
                                       data-on-title="{{ translate('want_to_Turn_ON_the_Logo_on_invoice') }}"
                                       data-off-title="{{ translate('want_to_Turn_OFF_the_Logo_on_invoice') }}"
                                       data-on-message="<p>{{ translate('if_enabled_the_Logo_will_be_show_in_the_invoice') }}</p>"
                                       data-off-message="<p>{{ translate('if_disabled_the_Logo_will_be_hidden_from_the_invoice') }}</p>"
                                       data-on-button-text="{{ translate('turn_on') }}"
                                       data-off-button-text="{{ translate('turn_off') }}">
                                <span class="switcher_control"></span>
                            </label>
                        </x-k.line>
                        <div class="form-group">
                            <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('choose_how_to_display_the_logo') }}">
                                <label for="useCurrentLogo"><input class="visually-hidden radio--input" type="radio" name="invoice_logo_type" id="useCurrentLogo" value="default" {{ $logoType == 'default' ? 'checked' : '' }}>{{ translate('use_current_logo') }}</label>
                                <label for="use-own-logo"><input class="visually-hidden radio--input" type="radio" name="invoice_logo_type" id="use-own-logo" value="custom" {{ $logoType == 'custom' ? 'checked' : '' }}>{{ translate('Upload_New') }}</label>
                            </div>
                        </div>
                        <div id="invoice-logo-type-custom" data-k-when="invoice_logo_type=custom" @if ($logoType == 'default') hidden @endif>
                            <x-k.drop shape="3.25/1" fit="contain" :src="$ownLogo" :alt="translate('Upload_Logo')">
                                <input type="file" data-picture="invoice_logo" name="image" class="upload-file__input single_file_input" id="invoice-logo-file" aria-label="{{ translate('Upload_Logo') }}"
                                       accept="{{ getFileUploadFormats(skip: '.svg,.gif,.webp') }}" data-max-size="{{ getFileUploadMaxSize() }}" value="{{ $ownLogo ?? '' }}">
                            </x-k.drop>
                            <x-media-guide for="invoice_logo" />
                        </div>
                        <p class="k-invoice__hint" id="invoice-logo-type-default" data-k-when="invoice_logo_type=default" @if ($logoType != 'default') hidden @endif>{{ translate('it_is_the_logo_at_the_top_of_the_site') }} <a href="{{ route('admin.business-settings.website-setup') }}" target="_blank">{{ translate('Website_Setup') }}</a></p>
                    </div>
                </section>

                <section class="k-invoice__part k-invoice__part--who" data-k-part="{{ translate('Business_Identity') }}">
                    <p class="k-invoice__line" data-k-follows="business_identity_status" aria-hidden="true">
                        <b><bdi class="identity-number">{{ \App\Services\Storefront\OrderInvoiceIssuer::wordsOfIdentity($invoiceSettings['business_identity'] ?? 'Tax ID') }}</bdi>:</b>
                        <span class="k-num" data-k-mirror="business_identity_value" data-k-empty="—">{{ $invoiceSettings['business_identity_value'] ?? '' }}</span>
                    </p>
                    <div class="k-invoice__set">
                        <x-k.line :label="translate('Business_Identity')" for="business_identity_status" :hint="translate('the_number_your_business_is_registered_under')" kind="switch">
                            <label class="switcher" for="business_identity_status">
                                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="business_identity_status" id="business_identity_status" {{ isset($businessIdentityStatus['business_identity_status']) && $businessIdentityStatus['business_identity_status'] == 1 ? 'checked' : '' }}
                                       data-modal-type="input-change"
                                       data-modal-form="#update-invoice-settings"
                                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/general-icon.png') }}"
                                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/general-icon.png') }}"
                                       data-on-title="{{ translate('want_to_Turn_ON_the_Business_Identity_button') }}"
                                       data-off-title="{{ translate('want_to_Turn_OFF_the_Business_Identity_button') }}"
                                       data-on-message="<p>{{ translate('if_enabled_the_Business_Identity_information_will_be_show_in_the_invoice') }}</p>"
                                       data-off-message="<p>{{ translate('if_disabled_the_Business_Identity_information_will_be_hidden_from_the_invoice') }}</p>"
                                       data-on-button-text="{{ translate('turn_on') }}"
                                       data-off-button-text="{{ translate('turn_off') }}">
                                <span class="switcher_control"></span>
                            </label>
                        </x-k.line>
                        <div class="k-invoice__pair">
                            <div class="form-group">
                                <div class="k-segments k-segments--fields" data-k-segments role="radiogroup" aria-label="{{ translate('Choose_Business_Identity') }}">
                                    <label for="identity-tax"><input class="visually-hidden business-identity" type="radio" name="business_identity" id="identity-tax" value="Tax ID" {{ empty($invoiceSettings['business_identity']) || $invoiceSettings['business_identity'] == 'Tax ID' ? 'checked' : '' }}>{{ translate('tax_Id') }}</label>
                                    <label for="identity-bin"><input class="visually-hidden business-identity" type="radio" name="business_identity" id="identity-bin" value="Bin Number" {{ isset($invoiceSettings['business_identity']) && $invoiceSettings['business_identity'] == 'Bin Number' ? 'checked' : '' }}>{{ translate('bin_Number') }}</label>
                                    <label for="identity-musak"><input class="visually-hidden business-identity" type="radio" name="business_identity" id="identity-musak" value="Musak" {{ isset($invoiceSettings['business_identity']) && $invoiceSettings['business_identity'] == 'Musak' ? 'checked' : '' }}>{{ translate('musak') }}</label>
                                </div>
                            </div>
                            <x-k.field :label="translate('the_number')" for="business-identity-value">
                                <input type="text" name="business_identity_value" class="form-control" dir="ltr" value="{{ $invoiceSettings['business_identity_value'] ?? '' }}" id="business-identity-value">
                            </x-k.field>
                        </div>
                    </div>
                </section>

                <div class="k-invoice__goods" aria-hidden="true">
                    @for ($row = 0; $row < 3; $row++)<span><i></i><i></i><i></i></span>@endfor
                    <span class="is-sum"><b>{{ translate('total') }}</b><i></i></span>
                </div>

                <section class="k-invoice__part k-invoice__part--terms form-group" data-k-part="{{ translate('Terms_&_Condition') }}">
                    <label class="k-line__name" for="terms_and_condition">{{ translate('Terms_&_Condition') }} <span class="k-line__must" aria-hidden="true">*</span></label>
                    <p class="k-invoice__hint">{{ translate('it_stands_at_the_foot_of_every_invoice') }}</p>
                    <textarea class="form-control" name="terms_and_condition" id="terms_and_condition" rows="4" dir="auto" placeholder="{{ translate('Enter_your_terms_&_condition') }}" data-required-msg="{{ translate('terms_and_condition_is_required') }}" required>{{ $invoiceSettings['terms_and_condition'] ?? '' }}</textarea>
                </section>
            </div>

            <x-k.save>
                <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                <button type="submit" class="btn btn-primary {{ config('app.mode') != 'demo' ? '' : 'call-demo-alert' }}">{{ translate('save_information') }}</button>
            </x-k.save>
        </form>
    </div>
    @include("layouts.admin.partials.offcanvas._invoice-setup")
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/backend/admin/js/business-settings/invoice-settings.js') }}"></script>
@endpush
