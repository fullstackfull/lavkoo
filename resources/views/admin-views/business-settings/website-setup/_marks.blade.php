{{-- The marks of the shop, each laid down on the ground it will stand on. --}}
@php
    $kept = static fn (string $which): ?string => ($businessSetting[$which]['path'] ?? '') ? getStorageImages(path: $businessSetting[$which], type: 'backend-placeholder') : null;
@endphp
<section class="k-worns" data-k-part="{{ translate('Logo_&_Loader') }}" aria-labelledby="the-marks">
    <header class="k-worns__head">
        <h2 id="the-marks">{{ translate('the_marks_of_your_shop') }}</h2>
        <p>{{ translate('each_mark_lies_on_the_ground_it_will_stand_on_a_press_changes_it') }} {{ translate('please_use_the_suggested_image_&_gif_size_ratio_for_better_brand_presentation_in_customer_side') }}</p>
    </header>

    <article class="k-worn k-worn--head form-group">
        <div class="k-worn__ground">
            <x-k.drop shape="3.25/1" fit="contain" :src="$kept('web_logo')" :alt="translate('website_header_logo')">
                <input type="file" data-picture="website_logo" name="company_web_logo" class="upload-file__input single_file_input" id="imageInput" aria-label="{{ translate('website_header_logo') }}"
                       accept="{{ getFileUploadFormats(skip: '.svg') }}" {{ !empty($businessSetting['web_logo']) ? '' : 'required' }} data-required-msg="{{ translate('website_header_logo_field_is_required') }}" data-max-size="{{ getFileUploadMaxSize() }}">
            </x-k.drop>
        </div>
        <label class="k-worn__name" for="imageInput">{{ translate('website_header_logo') }} <span class="k-line__must" aria-hidden="true">*</span></label>
        <p class="k-worn__where">{{ translate('at_the_top_of_every_page_of_the_site') }}</p>
        <x-media-guide for="website_logo" />
    </article>

    <article class="k-worn k-worn--foot form-group">
        <div class="k-worn__ground k-night">
            <x-k.drop shape="3.25/1" fit="contain" :src="$kept('footer_logo')" :alt="translate('website_footer_logo')">
                <input type="file" data-picture="footer_logo" name="company_footer_logo" class="upload-file__input single_file_input" id="footer-logo" aria-label="{{ translate('website_footer_logo') }}"
                       accept="{{ getFileUploadFormats(skip: '.svg') }}" {{ !empty($businessSetting['footer_logo']) ? '' : 'required' }} data-max-size="{{ getFileUploadMaxSize() }}" data-required-msg="{{ translate('website_footer_logo_is_required') }}">
            </x-k.drop>
        </div>
        <label class="k-worn__name" for="footer-logo">{{ translate('website_footer_logo') }} <span class="k-line__must" aria-hidden="true">*</span></label>
        <p class="k-worn__where">{{ translate('at_the_foot_of_the_site_on_a_dark_ground_so_choose_a_light_one') }}</p>
        <x-media-guide for="footer_logo" />
    </article>

    <article class="k-worn k-worn--phone form-group">
        <div class="k-worn__ground">
            <x-k.drop shape="3.25/1" fit="contain" :src="$kept('mob_logo')" :alt="translate('website_header_logo')">
                <input type="file" data-picture="phone_logo" name="company_mobile_logo" class="upload-file__input single_file_input" id="phone-logo" {{ ($businessSetting['mob_logo']['path'] ?? '') ? '' : 'required' }} aria-label="{{ translate('website_header_logo') }} ({{ translate('Mobile_View') }})"
                       accept="{{ getFileUploadFormats(skip: '.svg') }}" data-required-msg="{{ translate('website_header_logo_mobile_view_field_is_required') }}" data-max-size="{{ getFileUploadMaxSize() }}">
            </x-k.drop>
        </div>
        <label class="k-worn__name" for="phone-logo">{{ translate('website_header_logo') }} ({{ translate('Mobile_View') }}) <span class="k-line__must" aria-hidden="true">*</span></label>
        <p class="k-worn__where">{{ translate('at_the_top_of_the_site_on_a_phone_so_a_short_one_reads_best') }}</p>
        <x-media-guide for="phone_logo" />
    </article>

    {{-- The look of the site is drawn with a logo of its own. The three above stand there from the moment the owner says so, and choosing one of them says it. --}}
    @php($worn = \App\Services\Theme\UploadedLogos::SETTING)
    <div class="k-worns__say" data-k-worn-instead>
        <x-k.line :label="translate('the_site_shows_these_three_pictures')" :for="$worn" kind="switch"
                  :hint="translate('switched_off_it_shows_the_logo_drawn_with_its_look') . ' ' . translate('by_night_and_on_a_dark_ground_stands_the_logo_of_the_foot') . ' ' . translate('the_letters_the_invoices_and_the_receipts_carry_the_logo_of_the_site')">
            <label class="switcher" for="{{ $worn }}">
                <input class="switcher_input" type="checkbox" value="1" name="{{ $worn }}" id="{{ $worn }}" @checked($businessSetting[$worn])>
                <span class="switcher_control"></span>
            </label>
        </x-k.line>
    </div>

    <article class="k-worn k-worn--tab form-group">
        <div class="k-worn__ground">
            <x-k.drop shape="1/1" fit="contain" :src="$kept('fav_icon')" :alt="translate('Website_Favicon')">
                <input type="file" data-picture="favicon" name="company_fav_icon" class="upload-file__input single_file_input" id="fav-icon" {{ !empty($businessSetting['fav_icon']) ? '' : 'required' }} aria-label="{{ translate('Website_Favicon') }}"
                       accept="{{ getFileUploadFormats(skip: '.svg') }}" data-required-msg="{{ translate('website_favicon_is_required') }}" data-max-size="{{ getFileUploadMaxSize() }}">
            </x-k.drop>
        </div>
        <label class="k-worn__name" for="fav-icon">{{ translate('the_small_icon_of_the_site') }} <span class="k-line__must" aria-hidden="true">*</span></label>
        <p class="k-worn__where">{{ translate('in_the_tab_of_the_browser_and_among_the_bookmarks') }}</p>
        <x-media-guide for="favicon" />
    </article>

    <article class="k-worn k-worn--opening form-group">
        <div class="k-worn__ground">
            <x-k.drop shape="1/1" fit="contain" :src="$kept('loader_gif')" :alt="translate('Loading_GIF')">
                <input type="file" data-picture="loader" name="loader_gif" class="upload-file__input single_file_input" id="loader-gif" {{ !empty($businessSetting['loader_gif']) ? '' : 'required' }} aria-label="{{ translate('Loading_GIF') }}"
                       accept="{{ getFileUploadFormats(skip: '.svg') }}" data-required-msg="{{ translate('website_loader_gif_is_required') }}" data-max-size="{{ getFileUploadMaxSize() }}">
            </x-k.drop>
        </div>
        <label class="k-worn__name" for="loader-gif">{{ translate('the_picture_while_a_page_opens') }} <span class="k-line__must" aria-hidden="true">*</span></label>
        <p class="k-worn__where">{{ translate('for_a_moment_before_each_page_a_moving_gif_is_welcome') }}</p>
        <x-media-guide for="loader" />
    </article>
</section>
