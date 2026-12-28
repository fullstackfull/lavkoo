<x-k.dialog id="modalForLinkedInInsight" :title="translate('how_to_get_the_linkedin_partner_id')" scene="search_none">
    <div class="modal-body k-guide">
        <p> {{ translate('to_find_your_linkedin_partner_id,_go_to_your_ad_account_in_campaign_manager.') }} {{ translate('in_the_left_menu,_click_data_and_then_sources.') }} {{ translate('next_click_on_insight_tag.') }} {{ translate('after_that,_select_the_i_will_use_a_tag_manager_dropdown_and_copy_your_partner_id_from_the_box_provided.') }} </p>
        <h3>{{ translate('where_to_use_the_linkedin_partner_id') }}</h3>
        <p> {{ translate('open_the_marketing_tools_feature_in_your_admin_panel_and_follow_the_directions:') }} </p>
        <ol class="k-told-steps">
            <li> {{ translate('go_to_the_linkedin_partner_id_section_under_marketing_tools.') }} </li>
            <li> {{ translate('turn_on_the_toggle_button.') }} </li>
            <li> {{ translate('paste_your_linkedin_partner_id_into_the_input_box_and_click_submit.') }} </li>
           
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
