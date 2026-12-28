{{-- One question and its answer as customers read them; it is changed where it stands. $place: where it is read, counted in the list and not by the number it is sorted with. $open: it stands open. --}}
<li @class(['k-qa', 'is-off' => $help['status'] != 1]) id="data-{{$help->id}}">
    <span class="k-qa__place k-num" data-k-tip="{{ translate('its_place') }}">{{ $place }}</span>
    <details class="k-qa__whole" @if ($open) open @endif>
        <summary>
            <span class="k-qa__asks" dir="auto">{{ $help['question'] }}</span>
            @if($help['status'] != 1)<x-k.badge>{{ ($ofSellers ?? false) ? translate('hidden_from_sellers') : translate('hidden_from_customers') }}</x-k.badge>@endif
            <x-k.icon name="chevron-down" :size="18" />
        </summary>
        <p class="k-qa__answers"><bdi>{{ $help['answer'] }}</bdi></p>
        <div class="k-qa__tools"><div class="k-qa__do">
            <form action="{{ route('admin.helpTopic.status', ['id'=>$help['id']])}}" method="post" id="help-topic-status{{$help['id']}}-form" class="helpTopic_status_form no-reload-form reload-true">
                @csrf
                <label class="switcher" for="help-topic-status{{$help['id']}}">
                    <input
                        class="switcher_input custom-modal-plugin"
                        type="checkbox" value="1" name="status"
                        id="help-topic-status{{$help['id']}}"
                        {{ $help['status'] == 1 ? 'checked':'' }}
                        data-modal-type="input-change-form"
                        data-modal-form="#help-topic-status{{$help['id']}}-form"
                        data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/faq-on.png') }}"
                        data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/faq-off.png') }}"
                        data-on-title = "{{translate('want_to_Turn_ON_This_FAQ').'?'}}"
                        data-off-title = "{{translate('want_to_Turn_OFF_This_FAQ').'?'}}"
                        data-on-message = "<p>{{ ($ofSellers ?? false) ? translate('sellers_read_it_on_the_page_where_they_register') : translate('if_you_enable_this_FAQ_will_be_shown_in_the_user_app_and_website') }}</p>"
                        data-off-message = "<p>{{ ($ofSellers ?? false) ? translate('it_leaves_the_page_where_sellers_register_and_stays_here') : translate('if_you_disable_this_FAQ_will_not_be_shown_in_the_user_app_and_website') }}</p>"
                        data-on-button-text="{{ translate('turn_on') }}"
                        data-off-button-text="{{ translate('turn_off') }}">
                    <span class="switcher_control"></span>
                </label>
                <label for="help-topic-status{{$help['id']}}">{{ ($ofSellers ?? false) ? translate('sellers_see_it') : translate('customers_see_it') }}</label>
            </form>
        </div>
        <details class="k-qa__change" id="offcanvasFaqEdit-{{ $help['id'] }}">
            <summary><x-k.icon name="edit" :size="16" />{{ translate('change_the_question') }}</summary>
            <form action="{{ route('admin.helpTopic.update', ['id'=>$help['id']]) }}" method="post">
                @csrf
                @include('admin-views.pages-and-media.help-topics.partials._words')
                <footer>
                    <button type="reset" class="btn btn-secondary">{{ translate('reset') }}</button>
                    <button type="submit" class="btn btn-primary">{{ translate('update') }}</button>
                </footer>
            </form>
        </details>
        <x-k.button size="sm" icon="trash" class="k-qa__drop" data-bs-toggle="modal" :data-bs-target="'#deleteModal' . $help['id']">{{ translate('Delete') }}</x-k.button></div>
    </details>
</li>
