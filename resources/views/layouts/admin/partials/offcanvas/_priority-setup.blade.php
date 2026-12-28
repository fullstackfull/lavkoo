@include("layouts.admin.partials.offcanvas._view-guideline-button")

<div class="offcanvas offcanvas-end k-tells" tabindex="-1" id="offcanvasSetupGuide" aria-labelledby="offcanvasSetupGuideLabel"
     data-status="{{ request('offcanvasShow') && request('offcanvasShow') == 'offcanvasSetupGuide' ? 'show' : '' }}">
    <div class="offcanvas-header">
        <h2 id="offcanvasSetupGuideLabel">{{ translate('Priority_Setup') }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <details id="collapsePrioritySetup_01" open>
            <summary>{{ translate('Priority_Setup_List_Sorting') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('this_priority_setup_list_allows_you_to_determine_the_display_sequence_of_products,_categories,_brands,_and_stores_according_to_the_selected_criteria.') }}</p>
        </details>
        <details id="collapsePrioritySetup_02">
            <summary>{{ translate('default_sorting_list') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('during_the_list_arrangement_process,_one_option_will_be_automatically_selected.') }}
            {{ translate('the_default_display_order_of_products,_categories,_brands,_and_stores_will_then_be_determined_by_this_selection.') }}</p>
        </details>
        <details id="collapsePrioritySetup_03">
            <summary>{{ translate('custom_sorting_list') }}<x-k.icon name="chevron-down" :size="18" /></summary>
            <p>{{ translate('to_customize_the_display_order_of_products,_categories,_brands,_and_stores_on_the_customer_website,_select_the_custom_sorting_list_option_and_arrange_them_as_per_your_choice.') }}</p>
        </details>
    </div>
</div>
