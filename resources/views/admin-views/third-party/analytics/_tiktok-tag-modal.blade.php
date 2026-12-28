<x-k.dialog id="modalForTikTokPixel" :title="translate('how_to_get_the_tiktok_pixel_id')" scene="search_none">
    <div class="modal-body k-guide">
        <p> {{ translate('from_the_tiktok_business_account_click_on_tools_in_the_menu_and_select_events.') }} {{ translate('access_the_events_manager_by_clicking_on_connect_data_sources_in_the_top_right_corner.') }} {{ translate('from_the_popup,_choose_the_web_option_and_click_next.') }} {{ translate('now,_create_your_pixel_by_selecting_manual_setup.') }} {{ translate('to_find_your_pixel_id,_go_to_data_sources_in_the_left-hand_menu,_where_you_can_view_and_copy_your_pixel_id.') }} </p>
        <h3>{{ translate('where_to_use_the_tiktok_pixel_id') }}</h3>
        <p> {{ translate('go_to_the_marketing_tools_section_in_your_admin_panel_and_complete_the_steps:') }} </p>
        <ol class="k-told-steps">
            <li> {{ translate('navigate_to_the_tiktok_pixel_id_section_under_marketing_tools.') }} </li>
            <li> {{ translate('turn_on_the_toggle_button.') }} </li>
            <li> {{ translate('paste_your_tiktok_pixel_id_into_the_input_box_and_click_submit.') }} </li>
           
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
