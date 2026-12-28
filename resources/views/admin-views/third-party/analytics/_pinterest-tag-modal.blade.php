<x-k.dialog id="modalForPinterestPixel" :title="translate('how_to_get_the_pinterest_tag_id')" scene="search_none">
    <div class="modal-body k-guide">
        <p> {{ translate('to_get_your_pinterest_tag_id,_log_in_to_your_pinterest_ads_manager.') }} {{ translate('go_to_conversions_management_interface_and_then_click_tag_manager_from_the_left_navigation_bar,_where_you_will_find_your_tag_id.') }} {{ translate('copy_it_from_there.') }} </p>
        <h3>{{ translate('where_to_use_the_pinterest_tag_id') }}</h3>
        <p> {{ translate('open_the_marketing_tools_feature_in_your_admin_panel_and_follow_the_steps:') }} </p>
        <ol class="k-told-steps">
            <li> {{ translate('go_to_the_pinterest_tag_id_section_under_marketing_tools.') }} </li>
            <li> {{ translate('turn_on_the_toggle_button.') }} </li>
            <li> {{ translate('paste_your_pinterest_tag_id_into_the_input_box_and_click_submit.') }} </li>
           
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
