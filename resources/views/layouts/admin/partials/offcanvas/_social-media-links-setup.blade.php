@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Social_Media') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseSocialMediaLinks_01" open>
            <summary>{{ translate('setup_social_media_link') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('in_the_setup_social_media_link_you_can_select_social_media_name_and_add_social_media_link._save_the_social_media_link_and_name.') }}</p>
        </details>
        <details id="collapseSocialMediaLinks_02">
            <summary>{{ translate('social_media_link_list') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_social_media_link_list_provides_a_clear_overview_of_all_the_social_media_profiles._for_each_link,_you_will_see:') }}</p>
            <ul>
            <li>
            {{ translate('name') }}: {{ translate('the_platform_name_(e.g.,_facebook,_instagram,_twitter).') }}
            </li>
            <li>
            {{ translate('social_media_link') }}: {{ translate('he_direct_url_to_your_profile_on_that_platform.') }}
            </li>
            <li>
            {{ translate('status') }}: {{ translate('indicates_whether_the_link_is_currently_enabled_or_disabled.') }}
            </li>
            <li>
            {{ translate('actions') }}: {{ translate('options_to_edit_the_link_details_or_delete_the_link_from_your_list.') }}
            </li>
            </ul>
        </details>
        <details id="collapseSocialMediaLinks_03">
            <summary>{{ translate('edit_social_media_link') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('after_clicking_the_edit_button,_you_can_change_the_Social_Media_name_and_Social_Media_Link_fields.') }}</p>
        </details>
    </div>
</div>
