@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('FAQs') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapseVendorRegFaq_01" open>
            <summary>{{ translate('FAQ_Setup') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('to_add_a_new_frequently_asked_question_(faq)_to_the_list_in_order_to_fulfill_user_requirements,_please_follow_these_steps:') }}</p>
            <ul>
            <li>
            {{ translate('enter_the_question.') }}
            </li>
            <li>
            {{ translate('provide_a_concise_and_relevant_answer_within_the_specified_character_limit.') }}
            </li>
            <li>
            {{ translate('set_the_priority_of_this_faq_by_assigning_a_value_between_1_(highest)_and_10_(lowest).') }}
            </li>
            </ul>
        </details>
        <details id="collapseVendorRegFaq_02">
            <summary>{{ translate('List_of_FAQ') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('once_faqs_have_been_added,_they_will_be_displayed_in_the_list_of_faqs.') }} {{ translate('this_section_allows_you_to_modify_the_status,_update_the_information_and_priority_of_each_faq._additionally,_you_can_delete_faqs_from_the_list_if_necessary.') }}</p>
        </details>
    </div>
</div>
