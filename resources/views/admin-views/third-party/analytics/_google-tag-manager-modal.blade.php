<x-k.dialog id="modalForGoogleTagManager" :title="translate('how_to_get_the_google_tag_manager_container_id')" scene="search_none">
    <div class="modal-body k-guide">
        <p> {{ translate('log_into_google_tag_manager') }} {{ translate('open_the_container_you_wish_to_use.') }} {{ translate('the_container_id_will_be_displayed_in_the_top_section_of_the_container_page_after_you_open_the_admin_tab.') }} {{ translate('typically_it_comes_in_the_format_gtm-xxxxxx.') }} {{ translate('copy_it.') }} </p>
        <h3>{{ translate('where_to_use_the_google_tag_manager_container_id') }}</h3>
        <p> {{ translate('go_to_the_marketing_tools_section_in_your_admin_panel_and_complete_the_steps:') }} </p>
        <ol class="k-told-steps">
            <li> {{ translate('navigate_to_the_google_tag_manager_container_id_section_under_marketing_tools.') }} </li>
            <li> {{ translate('turn_on_the_toggle_button.') }} </li>
            <li> {{ translate('paste_your_google_tag_manager_container_id_into_the_input_box_and_click_submit.') }} </li>
           
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
