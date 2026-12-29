@use('App\Services\Localization\LanguageOfAFolder')
@use('App\Services\Notification\LetterBrand')
@use('App\Services\Notification\WhatALetterIsFor')
@php
    $companyName = getWebConfig(name: 'company_name');
    $title = $template['title'] ?? null;
    $body = $template['body'] ?? null;
    $copyrightText = $template['copyright_text'] ?? null;
    $footerText = $template['footer_text'] ?? null;
    $buttonName = $template['button_name'] ?? null;
    foreach ($template?->translationCurrentLanguage ?? [] as $translate) {
       $title = $translate->key == 'title' ? $translate->value : $title;
       $body = $translate->key == 'body' ? $translate->value : $body;
       $copyrightText = $translate->key == 'copyright_text' ? $translate->value : $copyrightText;
       $footerText = $translate->key == 'footer_text' ? $translate->value : $footerText;
       $buttonName = $translate->key == 'button_name' ? $translate->value : $buttonName;
    }
@endphp
@extends('layouts.admin.app')

@section('title', translate('letters_of_the_shop'))

@push('css_or_js')
    <link rel="stylesheet" href="{{ dynamicAsset(path: 'public/assets/backend/libs/summernote/summernote-bs5.min.css') }}">
@endpush

@section('content')
    <x-k.area name="system" />
    <div class="content container-fluid">
        @include('admin-views.business-settings.email-template.partials.page-title')
        <div class="k-post__which">
            @include('admin-views.business-settings.email-template.partials.'.$template['user_type'].'-mail-inline-menu')
            @include('admin-views.business-settings.email-template.partials._market-chooser')
        </div>
        {{-- One market's own template, or the platform's, which is the screen as it has always been (I1-03). --}}
        @if(($market ?? null) !== null)
            @include('admin-views.business-settings.email-template.partials._market-status')
        @else
            @include('admin-views.business-settings.email-template.partials.update-status')
        @endif
        <form action="{{ route('admin.system-setup.email-templates.update',[$template['template_name'],$template['user_type']]) }}" method="POST" enctype="multipart/form-data" class="k-letter-desk form-advance-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
            @csrf
            {{-- The market this save is for, carried once. The controller does not trust it: it accepts only a market this employee may write. --}}
            <input type="hidden" name="market" value="{{ $market ?? '' }}">
            <x-k.bench class="k-bench--side-last" style="--k-side: 46%">
                <div class="k-pane k-sheet">
                    @include('admin-views.business-settings.email-template.partials.form-field')
                    <x-k.save>
                        <button type="reset" class="k-btn k-btn--ghost">{{ translate('reset') }}</button>
                        <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
                    </x-k.save>
                </div>
                <x-slot:side>
                    <section class="k-unfolded" aria-label="{{ translate('the_letter_as_it_arrives') }}">
                        <p class="k-unfolded__head"><x-k.icon name="mail" :size="18" />{{ translate('the_letter_as_it_arrives') }}</p>
                        <div class="k-unfolded__sheet">
                            <x-letter.frame :logo="LetterBrand::logoOf(template: $template)">
                                @include('admin-views.business-settings.email-template.'.$template['user_type'].'-mail-template'.'.'.$template['template_design_name'])
                            </x-letter.frame>
                        </div>
                    </section>
                </x-slot:side>
            </x-k.bench>
        </form>
    </div>
    @include("layouts.admin.partials.offcanvas._email-template")
@endsection

@push('script')
    <script src="{{ dynamicAsset(path: 'public/assets/back-end/js/admin/business-setting/email-template.js') }}"></script>
    <script src="{{ dynamicAsset(path: 'public/assets/backend/libs/summernote/summernote-bs5.min.js') }}"></script>
    @if (LanguageOfAFolder::isArabic(getDefaultLanguage()))
        <script src="{{ dynamicAsset(path: 'public/assets/backend/libs/summernote/lang/summernote-ar-AR.js') }}"></script>
    @elseif ($itsWords = ['fr' => 'fr-FR', 'it' => 'it-IT'][getDefaultLanguage()] ?? null)
        <script src="{{ dynamicAsset(path: "public/assets/backend/libs/summernote/lang/summernote-{$itsWords}.js") }}"></script>
    @endif
@endpush
