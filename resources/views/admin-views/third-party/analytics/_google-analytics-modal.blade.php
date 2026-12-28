<x-k.dialog id="modalForGoogleAnalytics" :title="translate('how_to_get_the_google_analytics_measurement_id')" scene="search_none">
    <div class="modal-body k-guide">
        <p> {{ translate('to_find_your_google_analytics_measurement_id,_log_into_your_google_analytics_account.') }} {{ translate('go_to_admin_and_then_data_streams.') }} {{ translate('select_your_web_data_stream_and_your_measurement_id_will_be_displayed.') }} {{ translate('copy_it.') }} </p>
        <h3>{{ translate('where_to_use_the_google_analytics_measurement_id') }}</h3>
        <p> {{ translate('open_the_marketing_tools_feature_in_your_admin_panel_and_follow_the_steps:') }} </p>
        <ol class="k-told-steps">
            <li> {{ translate('navigate_to_the_google_analytics_measurement_id_section_under_marketing_tools.') }} </li>
            <li> {{ translate('turn_on_the_toggle_button.') }} </li>
            <li> {{ translate('paste_your_google_analytics_measurement_id_into_the_input_box_and_click_submit.') }} </li>
           
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
