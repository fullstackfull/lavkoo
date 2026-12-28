<x-k.dialog id="getInformationModal" :title="translate('step_by_step_guide')" scene="search_none">
    <div class="modal-body">
        <ol class="k-told-steps">
            <li>{{ translate('open_the_advertising_manager_or_platform_you_want_to_integrate_(e.g.,_meta_ads,_snapchat_ads,_google_analytics).') }}</li>
            <li>{{ translate('locate_and_copy_the_necessary_tracking_ids_from_their_respective_settings.') }}</li>
            <li>{{ translate('turn_on_the_toggle_for_the_platform_you_want_to_activate.') }}</li>
            <li>{{ translate('paste_the_code_into_the_input_box_and_click_submit.') }}</li>
            <li>{{ translate('if_you_no_longer_want_to_track_a_platforms_analytics_turn_the_toggle_off_anytime.') }}</li>
        </ol>
    </div>
    <footer class="modal-footer"><button type="button" class="k-btn k-btn--primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></footer>
</x-k.dialog>
