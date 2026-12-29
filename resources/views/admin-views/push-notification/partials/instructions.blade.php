{{-- How the shop gets the file that lets it send to phones: three steps, all of them to be seen at once. --}}
@php $comma = Session::get('direction') === 'rtl' ? '، ' : ', '; @endphp
<x-k.dialog id="getInformationModal" :title="translate('three_steps_to_the_file_of_firebase')" size="wide" data-bs-backdrop="static">
    <div class="modal-body"><ol class="k-threes">
        <li>
            <img height="56" src="{{dynamicAsset(path: 'public/assets/back-end/img/firebase-console.png')}}" loading="lazy" alt="">
            <h3>{{translate('go_to_firebase')}}</h3>
            <p>{{translate('go_to_Firebase_and_create_a_project') . $comma . trim(translate('_there_are_three_steps_to_create_a_project')) . '. ' . translate('after_completing_the_project') . $comma . trim(translate('_you_can_proceed_further.'))}}</p>
        </li>
        <li>
            <img height="56" src="{{dynamicAsset(path: 'public/assets/back-end/img/firebase-settings.png')}}" loading="lazy" alt="">
            <h3>{{translate('check_settings')}}</h3>
            <p>{{translate('after_completing_the_project') . $comma . translate('you_will_see_the_project_settings') . '. ' . translate('in_the_project_settings') . $comma . translate('please_ensure_that_cloud_messaging_is_enabled') . '.'}}</p>
        </li>
        <li>
            <img height="56" src="{{dynamicAsset(path: 'public/assets/back-end/img/json-file.png')}}" loading="lazy" alt="">
            <h3>{{translate('how_to_get_JSON_file')}}</h3>
            <p>{{translate('in_project_ settings') . $comma . trim(translate('_click_on_generate_new_private_key')) . '. ' . translate('then_you_will_get_a_JSON_file') . $comma . translate('copy_the_JSON_file_and_paste_it_into_the_Firebase_configuration_field') . $comma . trim(translate('_then_submit.'))}}</p>
        </li>
    </ol></div>
    <div class="modal-footer"><button type="button" class="btn btn-primary" data-bs-dismiss="modal">{{ translate('got_it') }}</button></div>
</x-k.dialog>
