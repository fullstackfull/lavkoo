@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Page_Setup') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapsePageSetup_01" open>
            <summary>{{ translate('business_page_list') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_provides_information_regarding_the_existing_business_pages_within_the_system.') }} {{ translate('furthermore,_you_have_the_option_to_create_additional_pages_to_meet_specific_system_requirements.') }}</p>
            <p>{{ translate('please_note_that_certain_essential_system_pages_cannot_be_deactivated_or_deleted,_and_only_their_content_is_editable.') }}</p>
        </details>
        <details id="collapsePageSetup_02">
            <summary>{{ translate('new_business_page_setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('to_create_new_business_pages_that_meet_specific_system_requirements,_follow_the_below_procedure:') }}</p>
            <ul>
            <li>
            {{ translate('go_to_the_add_new_page_section.') }}
            </li>
            <li>
            {{ translate('set_the_page_availability_status_to_on.') }}
            </li>
            <li>
            {{ translate('upload_the_desired_title_background_image.') }}
            </li>
            <li>
            {{ translate('input_the_page_title_and_description_content_using_the_provided_text_editor.') }}
            </li>
            <li>
            {{ translate('finally,_save_all_the_information_to_add_the_new_page_to_the_list,_making_it_accessible_on_the_website.') }}
            </li>
            </ul>
        </details>
    </div>
</div>
