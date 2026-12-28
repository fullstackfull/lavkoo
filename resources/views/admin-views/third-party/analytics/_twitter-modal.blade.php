<x-k.dialog id="modalForTwitterPixel" :title="translate('how_to_get_the_x_(twitter)_pixel_id')" scene="search_none">
    <div class="modal-body k-guide">
        <p> {{ translate('to_get_your_x_(twitter)_pixel_id,_log_in_to_your_twitter_ads_account.') }} {{ translate('from_the_top_navigation,_click_on_tools_and_select_events_manager.') }} {{ translate('once_in_the_events_manager,_create_your_pixel_id_by_clicking_on_add_event_source.') }} {{ translate('choose_the_install_with_pixel_code_option_and_press_save.') }} {{ translate('your_pixel_id_will_then_be_generated,_and_you_can_copy_it_from_the_interface.') }} </p>
        <h3>{{ translate('where_to_use_the_x_(twitter)_pixel_id') }}</h3>
        <p> {{ translate('go_to_the_marketing_tools_section_in_your_admin_panel_and_complete_the_steps:') }} </p>
        <ol class="k-told-steps">
            <li> {{ translate('navigate_to_the_x_(twitter)_pixel_id_section_under_marketing_tools.') }} </li>
            <li> {{ translate('turn_on_the_toggle_button.') }} </li>
            <li> {{ translate('paste_your_x_(twitter)_pixel_id_into_the_input_box_and_click_submit.') }} </li>
           
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
