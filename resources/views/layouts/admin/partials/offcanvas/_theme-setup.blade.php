@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Theme_Setup') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseThemeSetup_01" open>
            <summary>{{ translate('Theme_Setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('to_install_a_new_theme_on_the_system') }}</p>
            <ul>
                <li>{{ translate('you_must_first_purchase_the_desired_theme_and_then_upload_its_file_to_the_system_for_setup.') }}</li>
                <li>{{ translate('after_the_theme_file_is_successfully_uploaded,_you_will_be_given_the_option_to_activate_it_immediately') }}</li>
                <li>{{ translate('if_you_wish_to_activate_the_theme_later,_navigate_to_the_available_themes_list,_select_the_desired_theme,_and_click_activate') }}</li>
                <li>{{ translate('theme_activation_requires_your_codecanyon_username_and_the_purchase_code_associated_with_that_theme.') }}</li>
                <li>{{ translate('upon_successful_activation,_a_popup_message_will_inform_you_about_the_visual_changes_implemented_by_the_theme_in_the_relevant_sections_of_the_system.') }}</li>
            </ul>
        </details>
        <details id="collapseThemeSetup_02">
            <summary>{{ translate('Available_Themes') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_available_themes_list_displays_all_uploaded_themes.') }}
            {{ translate('you_can_select_a_theme_from_this_list_to_apply_it_to_the_website.') }}</p>
        </details>
        <details id="collapseThemeSetup_03">
            <summary>{{ translate('explore_other_themes') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('if_you_had_like_to_browse_more_themes_specifically_designed_for_this_system,_the_view_themes_option_will_lead_you_to_a_page_showcasing_them') }}</p>
        </details>
        <details id="collapseThemeSetup_04">
            <summary>{{ translate('Theme_Setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <ul>
                <li>{{ translate('you_can_change_the_websites_theme_by_selecting_a_different_option_from_the_list_of_available_themes.') }}</li>
                <li>{{ translate('if_a_theme_was_not_activated_upon_upload,_activation_is_required_after_selection.') }}</li>
                <li>{{ translate('once_activated,_you_only_need_to_select_the_theme_to_apply_it_to_the_website.') }}</li>
            </ul>
        </details>
    </div>
</div>
