{{-- One reason as sellers read it; it is changed where it stands. --}}
<li @class(['k-reason', 'is-off' => $vendorRegistrationReason['status'] != 1])>
    <span class="k-qa__place k-num" data-k-tip="{{ translate('its_place') }}">{{ $vendorRegistrationReason['priority'] }}</span>
    <div>
        <h3 dir="auto">{{ $vendorRegistrationReason['title'] }}</h3>
        <p dir="auto">{{ $vendorRegistrationReason['description'] ?? '' }}</p>
        <div class="k-qa__tools"><div class="k-qa__do">
            <form action="{{route('admin.pages-and-media.vendor-registration-reason.update-status')}}"
                  id="update-reason-status{{$vendorRegistrationReason['id']}}-form"
                  class="no-reload-form reload-true" method="post" enctype="multipart/form-data">
                @csrf
                <input name="id" value="{{$vendorRegistrationReason['id']}}" hidden>
                <label class="switcher" for="with-us-reason-status-{{ $vendorRegistrationReason->id }}">
                    <input
                        class="switcher_input custom-modal-plugin"
                        type="checkbox" value="1" name="status"
                        id="with-us-reason-status-{{ $vendorRegistrationReason->id }}"
                        {{$vendorRegistrationReason['status'] == 1 ? 'checked' : ''}}
                        data-modal-type="input-change-form"
                        data-modal-form="#update-reason-status{{$vendorRegistrationReason['id']}}-form"
                        data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-status-on.png') }}"
                        data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/category-status-off.png') }}"
                        data-on-title="{{ translate('show_this_reason') }}"
                        data-off-title="{{ translate('hide_this_reason') }}"
                        data-on-message="<p>{{ translate('sellers_read_it_on_the_page_where_they_register') }}</p>"
                        data-off-message="<p>{{ translate('it_leaves_the_page_where_sellers_register_and_stays_here') }}</p>"
                        data-on-button-text="{{ translate('turn_on') }}"
                        data-off-button-text="{{ translate('turn_off') }}">
                    <span class="switcher_control"></span>
                </label>
                <label for="with-us-reason-status-{{ $vendorRegistrationReason->id }}">{{ translate('sellers_see_it') }}</label>
            </form>
        </div>
        <details class="k-qa__change" id="offcanvasReasonEdit-{{$vendorRegistrationReason['id']}}">
            <summary><x-k.icon name="edit" :size="16" />{{ translate('edit_reason') }}</summary>
            <form action="{{ route('admin.pages-and-media.vendor-registration-reason.update', ['id'=>$vendorRegistrationReason['id']]) }}" method="post">
                @csrf
                @include('admin-views.business-settings.vendor-registration-setting.partial._reason-words', ['reason' => $vendorRegistrationReason])
                <footer>
                    <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary">{{ translate('update') }}</button>
                </footer>
            </form>
        </details>
        <x-k.button size="sm" icon="trash" class="k-qa__drop" data-bs-toggle="modal" :data-bs-target="'#deleteModal' . $vendorRegistrationReason['id']">{{ translate('Delete') }}</x-k.button></div>
    </div>
</li>
@push('dialogs-of-the-reasons')
    <x-k.dialog :id="'deleteModal' . $vendorRegistrationReason['id']" :title="translate('want_to_delete_this_reason') . (Session::get('direction') === 'rtl' ? '؟' : '?')" size="narrow" :lead="translate('it_is_gone_for_good_to_keep_it_turn_it_off_instead')">
        <form action="{{ route('admin.pages-and-media.vendor-registration-reason.delete') }}" method="post">
            <input type="hidden" name="id" value="{{ $vendorRegistrationReason['id'] }}">
            @csrf
            <div class="modal-body"><p class="k-folio__going" dir="auto">{{ $vendorRegistrationReason['title'] }}</p></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">{{ translate('No') }}</button>
                <button type="submit" class="btn btn-danger" data-bs-dismiss="modal">{{ translate('Yes_Delete') }}</button>
            </div>
        </form>
    </x-k.dialog>
@endpush
