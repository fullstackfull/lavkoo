<x-k.dialog id="modalForFacebookMeta" :title="translate('how_to_get_the_meta_pixel_id')" scene="search_none">
    <div class="modal-body k-guide">
        <p> {{ translate('to_get_your_meta_pixel_id,_log_into_your_meta_business_manager_account.') }} {{ translate('go_to_the_events_manager,_select_your_desired_business_account,_and_find_data_sources.') }} {{ translate('your_pixel_id_will_be_shown_in_the_detailed_section_of_the_property_you_select.') }} {{ translate('simply_copy_the_pixel_id_from_there.') }} </p>
        <h3>{{ translate('where_to_use_the_meta_pixel_id') }}</h3>
        <p> {{ translate('find_the_marketing_tools_feature_from_your_admin_panel_and_follow_the_instructions:') }} </p>
        <ol class="k-told-steps">
            <li> {{ translate('navigate_to_the_meta_pixel_id_section_under_the_marketing_tools_feature.') }} </li>
            <li> {{ translate('turn_on_the_toggle_button.') }} </li>
            <li> {{ translate('paste_your_meta_pixel_id_into_the_input_box_and_click_submit.') }} </li>
           
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
