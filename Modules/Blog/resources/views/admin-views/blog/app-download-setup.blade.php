@php
    use App\Utils\Helpers;

    $downloadAppStatus = getWebConfig(name: 'blog_feature_download_app_status');
    $downloadAppIcon = getWebConfig(name: 'blog_feature_download_app_icon');
    $downloadAppBackground = getWebConfig(name: 'blog_feature_download_app_background');
    $pictureOf = fn (mixed $kept): ?string => is_array($kept) && ($kept['status'] ?? null) === 200 ? $kept['path'] : null;
    // The shop draws a button only where the address of the app is known; without one the answer here changes nothing.
    $stores = [
        'google_app_status' => ['Google Play', 'play-store.svg', getWebConfig(name: 'download_app_google_store')],
        'apple_app_status' => ['App Store', 'apple-store.svg', getWebConfig(name: 'download_app_apple_store')],
    ];
    $isLinked = fn ($store): bool => !empty($store['status']) && !empty($store['link']);
@endphp
@extends('layouts.admin.app')

@section('title', translate('the_app_beside_the_articles'))

@section('content')
    <x-k.area name="magazine" script />
    <div class="content container-fluid">
        <x-k.page-header :title="translate('the_app_beside_the_articles')" :subtitle="translate('an_invitation_that_brings_readers_of_the_blog_into_the_app')" />
        @include('blog::admin-views.blog.partials._blog-tab-menu')

        <div class="k-invite" data-k-bench>
            {{-- The page of an article as the shop lays it out, dimmed, and the invitation in its place, lit. --}}
            <section class="k-pane k-night k-stage k-invite__stage" aria-label="{{ translate('the_invitation_as_the_shop_shows_it') }}">
                <div class="k-invite__article" aria-hidden="true"><b></b><i></i><i></i><i></i><u></u><i></i><i></i><i></i><i></i><i></i></div>
                <div class="k-invite__place">
                    <div class="k-invite__card">
                        <img class="k-invite__ground" data-k-mirror-picture="image" src="{{ $pictureOf($downloadAppBackground) ?? theme_asset(path: 'public/assets/front-end/img/blogs/download-user-app-bg.png') }}" alt="">
                        <img class="k-invite__icon" data-k-mirror-picture="icon" src="{{ $pictureOf($downloadAppIcon) }}" alt="" @if (!$pictureOf($downloadAppIcon)) hidden @endif>
                        <span class="k-invite__icon-to-come" aria-hidden="true"><x-k.icon name="smartphone" :size="24" /></span>
                        {{-- in the language whose words are being written --}}
                        @foreach ($languages as $lang)
                            <div class="k-invite__said" data-k-in="{{ $lang }}" @if ($lang != $defaultLanguage) hidden @endif>
                                <b dir="auto" data-k-mirror="title[{{ $lang }}]" data-k-empty="{{ translate('a_title_that_invites') }}">{{ $titleData[$lang] ?? '' }}</b>
                                <p dir="auto" data-k-mirror="sub_title[{{ $lang }}]">{{ $subTitleData[$lang] ?? '' }}</p>
                            </div>
                        @endforeach
                        <div class="k-invite__stores">
                            @foreach ($stores as $field => [$name, $mark, $store])
                                @if ($isLinked($store))<span data-k-when="{{ $field }}=1" @if ($businessSetting[$field] != 1) hidden @endif><img src="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/' . $mark) }}" alt=""><bdi>{{ $name }}</bdi></span>@endif
                            @endforeach
                        </div>
                    </div>
                </div>

                <form action="{{ route('admin.blog.app-download-setup-status') }}" method="post" class="k-invite__switch"
                      id="blog-app-download-status-form" data-id="blog-app-download-status-form">
                    @csrf
                    <label class="switcher" for="app-download-setup-status">
                        <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="app-download-setup-status"
                               {{ $downloadAppStatus == 1 ? 'checked' : '' }}
                               data-modal-type="input-change-form"
                               data-modal-form="#blog-app-download-status-form"
                               data-on-title="{{ asked(translate('show_the_invitation_to_the_app')) }}"
                               data-off-title="{{ asked(translate('take_the_invitation_to_the_app_away')) }}"
                               data-on-message="<p>{{ translate('it_stands_beside_every_article_and_the_list_of_articles_on_the_website') }}</p>"
                               data-off-message="<p>{{ translate('readers_no_longer_see_it_and_everything_you_wrote_stays_here') }}</p>">
                        <span class="switcher_control"></span>
                    </label>
                    <span class="k-mag__switched"><b>{{ translate('the_invitation_on_the_website') }}</b><span data-k-said-on>{{ translate('readers_see_it_beside_the_articles') }}</span><span data-k-said-off>{{ translate('readers_do_not_see_it_yet') }}</span></span>
                </form>
            </section>

            <form action="{{ route('admin.blog.app-download-setup') }}" method="post" enctype="multipart/form-data" class="k-invite__form form-advance-validation form-advance-inputs-validation form-advance-file-validation non-ajax-form-validate" novalidate="novalidate">
                @csrf
                <section class="k-invite__words">
                    <h2>{{ translate('what_the_card_says') }}</h2>
                    <x-k.languages class="lang_tab" :label="translate('the_text_in')">
                        @foreach($languages as $lang)
                            <span class="nav-link lang-link form-system-language-tab cursor-pointer {{ $lang == $defaultLanguage? 'active':''}}" id="{{ $lang}}-link" role="tab" tabindex="0">{{ languageNameForItsReaders(code: $lang, name: ucfirst(getLanguageName($lang))) }}</span>
                        @endforeach
                    </x-k.languages>
                    @foreach($languages as $lang)
                        <div class="{{ $lang != $defaultLanguage ? 'd-none':''}} form-system-language-form" id="{{ $lang}}-form">
                            <x-k.field :label="translate('Title')" :for="'invite-title-' . $lang" :required="$lang == $defaultLanguage">
                                <input type="text" class="form-control" name="title[{{$lang}}]" id="invite-title-{{ $lang }}" value="{{ $titleData[$lang] ?? '' }}" placeholder="{{ translate('a_title_that_invites') }}" dir="auto" {{ $lang == $defaultLanguage? 'required':''}} data-required-msg="{{ translate('title_field_is_required') }}">
                                <input type="hidden" name="lang[]" value="{{ $lang}}">
                            </x-k.field>
                        </div>
                        <div class="{{ $lang != $defaultLanguage ? 'd-none':''}} form-system-sub-title-language-form" id="{{ $lang}}-sub-title-form">
                            <x-k.field :label="translate('one_line_that_says_why')" :for="'invite-words-' . $lang">
                                <textarea class="form-control" name="sub_title[{{$lang}}]" id="invite-words-{{ $lang }}" rows="3" dir="auto" placeholder="{{ translate('what_a_reader_gets_in_the_app') }}">{{ $subTitleData[$lang] ?? '' }}</textarea>
                            </x-k.field>
                        </div>
                    @endforeach
                    <input name="position" value="0" class="d-none">
                </section>

                <section class="k-invite__pictures">
                    <h2>{{ translate('its_two_pictures') }}</h2>
                    <div class="k-invite__icons">
                        <div class="k-field">
                            <label class="k-field__label" for="invite-icon">{{ translate('icon_of_the_app') }}<span class="k-field__required" aria-hidden="true">*</span></label>
                            <x-k.drop shape="1/1" fit="contain" for="invite-icon" :src="$pictureOf($downloadAppIcon)" :alt="translate('icon_of_the_app')">
                                <input type="file" data-picture="blog_app_icon" name="icon" id="invite-icon" class="upload-file__input single_file_input" accept="{{ getFileUploadFormats() }}" value="" {{$downloadAppIcon ? '' :  'required'}}
                                       data-required-msg="{{ translate('Icon_field_is_required') }}" data-max-size="{{ getFileUploadMaxSize() }}">
                            </x-k.drop>
                            <x-media-guide for="blog_app_icon" />
                        </div>
                        <div class="k-field">
                            <label class="k-field__label" for="invite-ground">{{ translate('picture_behind_it') }}<span class="k-field__required" aria-hidden="true">*</span></label>
                            <x-k.drop shape="1/1" for="invite-ground" :src="$pictureOf($downloadAppBackground)" :alt="translate('picture_behind_it')">
                                <input type="file" data-picture="blog_app_background" name="image" id="invite-ground" class="upload-file__input single_file_input" accept="{{ getFileUploadFormats() }}" value="" {{ $downloadAppBackground ? '' : 'required' }}
                                       data-required-msg="{{ translate('image_field_is_required') }}" data-max-size="{{ getFileUploadMaxSize() }}">
                            </x-k.drop>
                            <x-media-guide for="blog_app_background" />
                        </div>
                    </div>
                </section>

                <section class="k-invite__doors">
                    <h2>{{ translate('where_the_app_is_fetched') }}</h2>
                    @foreach ($stores as $field => [$name, $mark, $store])
                        <div class="k-invite__door">
                            <img src="{{ dynamicAsset(path: 'public/assets/back-end/img/icons/' . $mark) }}" alt="">
                            <label for="invite-{{ $field }}"><b><bdi>{{ $name }}</bdi></b>
                                @if ($isLinked($store))<small dir="ltr">{{ $store['link'] }}</small>
                                @else<small>{{ translate('no_address_of_the_app_is_kept_for_it_so_its_button_stays_away') }}</small>@endif
                            </label>
                            @if (!$isLinked($store) && Helpers::module_permission_check('business_settings'))
                                <a class="k-btn k-btn--ghost k-btn--sm" href="{{ route('admin.business-settings.website-setup') }}">{{ translate('write_the_address') }}</a>
                            @endif
                            <label class="switcher">
                                @if ($field === 'google_app_status')
                                    <input type="checkbox" class="switcher_input" value="1" name="google_app_status" id="invite-google_app_status" {{ $businessSetting['google_app_status'] == 1 ? 'checked' : ''  }}>
                                @else
                                    <input type="checkbox" class="switcher_input" value="1" name="apple_app_status" id="invite-apple_app_status" {{ $businessSetting['apple_app_status'] == 1 ? 'checked' : ''  }}>
                                @endif
                                <span class="switcher_control"></span>
                            </label>
                        </div>
                    @endforeach
                </section>

                <x-k.save>
                    <button type="reset" id="reset" class="btn btn-secondary">{{ translate('undo_what_i_changed') }}</button>
                    <button type="submit" class="btn btn-primary">{{ translate('Save') }}</button>
                </x-k.save>
            </form>
        </div>
    </div>
@endsection

@push('script')
    <script>
        'use strict';
        $('#blog-app-download-status-form').on('submit', function (event) {
            event.preventDefault();
            $.ajax({
                url: $(this).attr('action'),
                method: 'POST',
                data: $(this).serialize(),
                success: function (response) {
                    toastMagic.success(response.message);
                },
            });
        });
    </script>
@endpush
