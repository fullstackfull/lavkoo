@use('App\Utils\Helpers')
@use('App\Services\Notification\WhatALetterIsFor')
@php
    $languages = json_decode($language->value ?? '[]') ?: ['en'];
    $defaultLang = getDefaultLanguage();
    $toldIn = [];
    foreach ($template['translations'] as $translation) {
        $toldIn[$translation->locale][$translation->key] = $translation->value;
    }
    $told = fn (string $lang, string $field): string => (string) ($toldIn[$lang][$field] ?? ($lang == 'en' ? $template[$field] : ''));
    
    $pages = ['privacy_policy' => 'privacy-policy', 'refund_policy' => 'refund-policy', 'cancellation_policy' => 'cancellation-policy', 'contact_us' => 'contact-us'];
@endphp
<x-k.part :title="translate('the_words_of_the_letter')">
    <div class="k-part__fields">
        <x-k.languages class="lang_tab" :label="translate('the_text_in')">
            @foreach ($languages as $lang)
                <a href="javascript:" role="tab" class="nav-link form-system-language-tab {{ $lang == $defaultLang ? 'active' : '' }}" id="{{ $lang }}-link" aria-selected="{{ $lang == $defaultLang ? 'true' : 'false' }}">{{ languageNameForItsReaders(code: $lang, name: ucfirst(Helpers::get_language_name($lang))) }}</a>
            @endforeach
        </x-k.languages>
        @foreach ($languages as $lang)
            <div class="form-system-language-form k-tongue-sheet {{ $lang == $defaultLang ? '' : 'd-none' }}" id="{{ $lang }}-form" aria-labelledby="{{ $lang }}-link" role="tabpanel">
                <input type="hidden" name="lang[]" value="{{ $lang }}">
                @if ($lang != 'en')
                    <p class="k-tongue-sheet__word"><x-k.icon name="info" :size="17" />{{ translate('what_stays_empty_here_is_sent_as_it_stands_in_the_english_sheet') }}</p>
                @endif
                <x-k.field class="form-group" :label="translate('heading_of_the_letter')" for="{{ $lang }}-main-title" :required="$lang == 'en'">
                    <input type="text" name="title[{{$lang }}]" data-id="mail-title" id="{{ $lang }}-main-title" value="{{ $told($lang, 'title') }}" class="form-control" dir="auto" data-required-msg="{{ translate('title_field_is_required') }}" {{ $lang == 'en' ? 'required' : '' }}>
                </x-k.field>
                <div class="k-field form-group">
                    <label class="k-field__label" for="{{ $lang }}-mail-body">{{ translate('text_of_the_letter') }}@if ($lang == 'en')<span class="k-field__required" aria-hidden="true">*</span>@endif</label>
                    <textarea name="body[{{$lang }}]" id="{{ $lang }}-mail-body" data-id="mail-body" class="summernote form-control" {{ $lang == 'en' ? 'required' : '' }}>{!! $told($lang, 'body') !!}</textarea>
                    <div class="summernote-preview d-none"></div>
                </div>
                @if(!in_array('button_content',$template['hide_field']))
                    <x-k.field class="form-group" :label="translate('word_on_the_button')" for="{{ $lang }}-button-name" :hint="translate('best_with_15_letters_or_fewer')">
                        <input type="text" id="{{ $lang }}-button-name" name="button_name[{{ $lang }}]" data-id="button-content" value="{{ $told($lang, 'button_name') }}" class="form-control" dir="auto">
                    </x-k.field>
                @endif
                <x-k.field class="form-group" :label="translate('last_words_before_the_greeting')" for="{{ $lang }}-footer-text">
                    <textarea class="form-control" rows="2" dir="auto" data-maxlength="150" name="footer_text[{{ $lang }}]" data-id="footer-text" id="{{ $lang }}-footer-text">{{ $told($lang, 'footer_text') }}</textarea>
                    <div class="d-flex justify-content-end"><x-k.room :most="150" /></div>
                </x-k.field>
                <x-k.field class="form-group" :label="translate('whose_letter_it_is_at_the_very_end')" for="{{ $lang }}-copyright-text">
                    <textarea class="form-control" rows="2" dir="auto" data-maxlength="100" name="copyright_text[{{ $lang }}]" data-id="copyright-text" id="{{ $lang }}-copyright-text">{{ $told($lang, 'copyright_text') }}</textarea>
                    <div class="d-flex justify-content-end"><x-k.room :most="100" /></div>
                </x-k.field>
            </div>
        @endforeach
        <div class="k-filled-in">
            <p>{{ translate('touch_a_word_and_it_stands_where_you_were_writing_the_letter_fills_it_in') }}</p>
            @foreach (WhatALetterIsFor::filledIn(reader: $template['user_type'], letter: $template['template_name'], textOfToday: $template['title'] . $template['body']) as $sign => $itsMeaning)
                <button type="button" data-k-filled-in="{{ $sign }}"><b>{{ $itsMeaning }}</b><bdi dir="ltr">{{ $sign }}</bdi></button>
            @endforeach
        </div>
    </div>
</x-k.part>

@if(!in_array('button_content',$template['hide_field']) && (!in_array('button_content_status',$template['hide_field']) || !in_array('button_url',$template['hide_field'])))
    <x-k.part :title="translate('the_button_of_the_letter')">
        @if(!in_array('button_content_status',$template['hide_field']))
            <x-k.line kind="switch" :label="translate('the_letter_has_a_button')" for="k-letter-button">
                <label class="switcher" for="k-letter-button"><input type="checkbox" id="k-letter-button" class="switcher_input change-status" value="1" data-id="button-content" name="button_content_status" {{$template['button_content_status'] ==1 ? 'checked' : '' }}><span class="switcher_control"></span></label>
            </x-k.line>
        @endif
        @if(!in_array('button_url',$template['hide_field']))
            <x-k.line :label="translate('where_the_button_leads')" for="redirect_link" :hint="translate('empty_leads_to_where_this_letter_always_led')">
                <input type="text" id="redirect_link" name="button_url" data-id="button-link" dir="ltr" value="{{$template['button_url']}}" placeholder="https://" class="form-control">
            </x-k.line>
        @endif
    </x-k.part>
@endif

@if(!in_array('product_information',$template['hide_field']) || !in_array('order_information',$template['hide_field']))
    <x-k.part :title="translate('what_the_shop_fills_in')" :lead="translate('it_comes_from_the_order_itself')">
        @if(!in_array('product_information',$template['hide_field']))
            <x-k.line kind="switch" :label="translate('the_products_with_their_prices')" for="k-letter-products">
                <label class="switcher" for="k-letter-products"><input type="checkbox" id="k-letter-products" class="switcher_input change-status" value="1" name="product_information_status" data-id="product-information" {{$template['product_information_status'] ==1 ? 'checked' : '' }}><span class="switcher_control"></span></label>
            </x-k.line>
        @endif
        @if(!in_array('order_information',$template['hide_field']))
            <x-k.line kind="switch" :label="translate('the_sheet_of_the_order')" for="k-letter-order">
                <label class="switcher" for="k-letter-order"><input type="checkbox" id="k-letter-order" class="switcher_input change-status" value="1" name="order_information_status" data-id="order-information" {{ $template['order_information_status'] ==1 ? 'checked' : '' }}><span class="switcher_control"></span></label>
            </x-k.line>
        @endif
    </x-k.part>
@endif

<x-k.part :title="translate('pictures_of_the_letter')" :lead="translate('without_a_picture_of_your_own_the_letter_wears_the_one_you_see_beside')">
    <div class="k-letter-pictures">
        {{-- The letters about an order have one picture and the panel keeps it as their icon: it is their logo. See LetterBrand::logoOf(). --}}
        @if(!in_array('logo',$template['hide_field']))
            <div class="k-field">
                <label class="k-field__label" for="mail-logo">{{ in_array('icon', $template['hide_field']) ? translate('logo_at_the_top') : translate('picture_over_the_heading') }}</label>
                <x-k.drop shape="{{ in_array('icon', $template['hide_field']) ? '3/1' : '1/1' }}" fit="contain" for="mail-logo" src="{{isset($template->image_full_url['path']) ? $template->image_full_url['path'] : ''}}">
                    <input type="file" data-picture="email_icon" class="upload-file__input single_file_input" name="icon" id="mail-logo" data-image-id="{{ in_array('icon', $template['hide_field']) ? 'view-mail-logo' : 'view-mail-icon' }}" data-max-size="{{ min(getFileUploadMaxSize(), 1) }}" accept=".png,.jpg,.jpeg">
                </x-k.drop>
                <x-media-guide for="email_icon" />
            </div>
        @endif
        @if(!in_array('icon',$template['hide_field']))
            <div class="k-field">
                <label class="k-field__label" for="banner">{{ translate('logo_at_the_top') }}</label>
                <x-k.drop shape="3/1" fit="contain" for="banner" src="{{ $template->logo_full_url['path'] ?? '' }}">
                    <input type="file" data-picture="email_logo" name="logo" id="banner" class="upload-file__input single_file_input" data-image-id="view-mail-logo" data-max-size="{{ min(getFileUploadMaxSize(), 1) }}" accept=".png,.jpg,.jpeg">
                </x-k.drop>
                <x-media-guide for="email_logo" />
            </div>
        @endif
        @if(!in_array('banner_image',$template['hide_field']))
            <div class="k-field">
                <label class="k-field__label" for="inputGroupFile01">{{ translate('wide_picture') }}</label>
                <x-k.drop shape="3/1" for="inputGroupFile01">
                    <input type="file" data-picture="email_banner" class="upload-file__input single_file_input" name="banner_image" id="inputGroupFile01" accept=".webp, .jpg, .jpeg, .png">
                </x-k.drop>
                <x-media-guide for="email_banner" />
            </div>
        @endif
    </div>
</x-k.part>

<x-k.part :title="translate('ways_at_the_foot')" :lead="translate('when_all_of_a_row_are_off_the_letter_shows_all_of_them')">
    <x-k.line kind="whole" :label="translate('pages_of_the_shop')">
        <x-slot:ask><a class="k-line__way" href="{{ route('admin.pages-and-media.list') }}">{{ translate('change_the_pages') }}</a></x-slot:ask>
        <div class="k-foot-ways">
            @foreach ($pages as $page => $itsLine)
                <label for="{{ $page }}"><input type="checkbox" class="form-check-input checkbox--input" name="pages[{{ $page }}]" data-from="pages" data-id="{{ $itsLine }}" id="{{ $page }}" {{ empty($template['pages']) || in_array($page, $template['pages']) ? 'checked' : '' }}><span>{{ translate($page) }}</span></label>
            @endforeach
        </div>
    </x-k.line>
    <x-k.line kind="whole" :label="translate('social_media')">
        <x-slot:ask><a class="k-line__way" href="{{ route('admin.pages-and-media.social-media') }}">{{ translate('change_the_links') }}</a></x-slot:ask>
        <div class="k-foot-ways">
            @forelse($socialMedia as $key=>$media)
                <label for="{{ $media['name'] }}"><input type="checkbox" class="form-check-input checkbox--input" name="social_media[{{$media['name']}}]" data-from="social-media" data-id="{{$media['name']}}" id="{{$media['name']}}" {{ empty($template['social_media']) || in_array($media['name'],$template['social_media']) ? 'checked' : '' }}><span>{{ ucfirst($media['name']) }}</span></label>
            @empty
                <span class="k-foot-ways__none">{{ translate('no_link_to_social_media_yet') }}</span>
            @endforelse
        </div>
    </x-k.line>
</x-k.part>
