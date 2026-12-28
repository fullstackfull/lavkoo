<div class="k-pane k-dress">
    <section class="k-dress__colours" data-k-part="{{ translate('Color_Settings') }}">
        <h2>{{ translate('Color_Settings') }}</h2>
        <p>{{ translate('a_look_published_in_theme_studio_has_colours_of_its_own_and_goes_before_these') }}</p>
        <div class="k-dyes">
            <div class="k-dye form-group">
                <input type="color" name="primary" id="primary-color" value="{{ $businessSetting['primary_color'] }}" class="form-control form-control_color color-code-preview">
                <span class="k-dye__code color-code color-code-selection" dir="ltr">{{ $businessSetting['primary_color'] }}</span>
                <label for="primary-color">{{ translate('Primary_Color') }}</label>
                <p>{{ translate('the_head_of_the_site_its_sections_and_its_buttons') }}</p>
            </div>
            <div class="k-dye form-group">
                <input type="color" name="secondary" id="secondary-color" value="{{ $businessSetting['secondary_color'] }}" class="form-control form-control_color color-code-preview">
                <span class="k-dye__code color-code color-code-selection" dir="ltr">{{ $businessSetting['secondary_color'] }}</span>
                <label for="secondary-color">{{ translate('Secondary_Color') }}</label>
                <p>{{ translate('the_second_button_beside_the_first') }}</p>
            </div>
        </div>
    </section>

    <section class="k-dress__apps" data-k-part="{{ translate('footer_app_download_button') }}">
        <h2>{{ translate('your_app_at_the_foot_of_the_site') }}</h2>
        <p>{{ translate('a_button_stands_there_once_its_switch_is_on_and_its_link_is_filled_in') }}</p>
        @php($appStoreDownload = getWebConfig('download_app_apple_store'))
        <div class="k-badge-line form-group">
            <span class="k-badge-line__badge" data-k-follows="app_store_download_status" aria-hidden="true"><x-k.icon name="smartphone" :size="20" />App Store</span>
            <label class="switcher" for="app-store-download-status">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="app_store_download_status" id="app-store-download-status" aria-label="App Store" data-k-name="App Store"
                       {{ isset($appStoreDownload['status']) && $appStoreDownload['status'] == 1 ? 'checked' : '' }}
                       data-modal-type="input-change"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/app-store-download-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/app-store-download-off.png') }}"
                       data-on-title="{{ translate('want_to_Turn_ON_the_App_Store_button') }}"
                       data-off-title="{{ translate('want_to_Turn_OFF_the_App_Store_button') }}"
                       data-on-message="<p>{{ translate('if_disabled_the_App_Store_button_will_be_hidden_from_the_website_footer') }}</p>"
                       data-off-message="<p>{{ translate('if_enabled_everyone_can_see_the_App_Store_button_in_the_website_footer') }}</p>">
                <span class="switcher_control"></span>
            </label>
            <label class="visually-hidden" for="app-store-link">{{ translate('apple_store_download_link') }}</label>
            <input type="url" name="app_store_download_url" id="app-store-link" class="form-control" dir="ltr" {{ isset($appStoreDownload['status']) && $appStoreDownload['status'] == 1 ? 'required' : '' }}
                   value="{{ $appStoreDownload['link'] ?? '' }}" placeholder="{{ 'https://www.apple.com/app-store/' }}">
        </div>
        @php($playStoreDownload = getWebConfig('download_app_google_store'))
        <div class="k-badge-line form-group">
            <span class="k-badge-line__badge" data-k-follows="play_store_download_status" aria-hidden="true"><x-k.icon name="play" :size="20" />Google Play</span>
            <label class="switcher" for="play-store-download-status">
                <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="play_store_download_status" id="play-store-download-status" aria-label="Google Play" data-k-name="Google Play"
                       {{ isset($playStoreDownload['status']) && $playStoreDownload['status'] == 1 ? 'checked' : '' }}
                       data-modal-type="input-change"
                       data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/play-store-download-on.png') }}"
                       data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/play-store-download-off.png') }}"
                       data-on-title="{{ translate('want_to_Turn_ON_the_Google_Play_Store_button') }}"
                       data-off-title="{{ translate('want_to_Turn_OFF_the_Google_Play_Store_button') }}"
                       data-on-message="<p>{{ translate('if_disabled_the_Google_Play_Store_button_will_be_hidden_from_the_website_footer') }}</p>"
                       data-off-message="<p>{{ translate('if_enabled_everyone_can_see_the_Google_Play_Store_button_in_the_website_footer') }}</p>">
                <span class="switcher_control"></span>
            </label>
            <label class="visually-hidden" for="play-store-link">{{ translate('google_play_store_download_link') }}</label>
            <input type="url" name="play_store_download_url" id="play-store-link" class="form-control" dir="ltr" {{ isset($playStoreDownload['status']) && $playStoreDownload['status'] == 1 ? 'required' : '' }}
                   value="{{ $playStoreDownload['link'] ?? '' }}" placeholder="{{ 'https://play.google.com/store/apps' }}">
        </div>
    </section>

    <x-k.save class="k-dress__save">
        <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
        <button type="submit" class="btn btn-primary">{{ translate('save_information') }}</button>
    </x-k.save>
</div>
