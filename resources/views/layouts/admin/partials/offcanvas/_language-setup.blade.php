@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Language') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseLangSetup_01" open>
            <summary>{{ translate('setup_languages') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_section_allows_you_to_manage_the_language_list_and_add_new_languages.') }}</p>
            <p>{{ translate('to_add_a_new_language_to_the_list,_you_will_need_to_provide_its_name,_choose_the_country_code,_and_set_the_text_direction.') }}</p>
        </details>
        <details id="collapseLangSetup_02">
            <summary>{{ translate('language_list') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('the_language_list_provides_functionalities_to_view_language_translation_&_update_the_data_of_translation,_make_a_language_the_default,_and_update_the_requisite_information_for_each_language.') }}</p>
        </details>
        <details id="collapseLangSetup_03">
            <summary>{{ translate('view_translations') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('on_this_page,_you_can_see_the_translated_values_for_the_selected_language_based_on_the_current_default_language.') }}
            {{ translate('you_can_edit_these_translations_directly_or_choose_to_auto-translate_them.') }}
            {{ translate('to_automatically_translate_all_values_at_once,_click_translate_all,_and_the_translations_will_be_updated_shortly.') }}</p>
        </details>
    </div>
</div>
