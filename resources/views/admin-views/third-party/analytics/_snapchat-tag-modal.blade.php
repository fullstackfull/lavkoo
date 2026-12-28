<x-k.dialog id="modalForSnapchatPixel" :title="translate('how_to_get_the_snapchat_pixel_id')" scene="search_none">
    <div class="modal-body k-guide">
        <p> {{ translate('to_get_your_snapchat_pixel_id,_log_in_to_your_snapchat_ads_manager.') }} {{ translate('click_on_business_in_the_top_bar_and_select_business_details_from_the_dropdown_menu.') }} {{ translate('from_the_left_hand_menu,_go_to_the_pixels_section.') }} {{ translate('if_you_have_already_created_a_pixel,_select_it_from_the_available_list') }} {{ translate('your_pixel_id_will_be_displayed_at_the_top_of_the_page,_copy_it_by_clicking_on_it.') }} </p>
        <h3>{{ translate('where_to_use_the_snapchat_pixel_id') }}</h3>
        <p> {{ translate('open_the_marketing_tools_feature_in_your_admin_panel_and_follow_the_steps:') }} </p>
        <ol class="k-told-steps">
            <li> {{ translate('go_to_the_snapchat_pixel_id_section_under_marketing_tools.') }} </li>
            <li> {{ translate('turn_on_the_toggle_button.') }} </li>
            <li> {{ translate('paste_your_snapchat_pixel_id_into_the_input_box_and_click_submit.') }} </li>
           
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
