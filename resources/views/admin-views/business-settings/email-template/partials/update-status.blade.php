@use('App\Services\Notification\WhatALetterIsFor')
{{-- Whether this letter leaves at all. --}}
<form action="{{route('admin.system-setup.email-templates.update-status', [$template['template_name'], $template['user_type']])}}"
      method="post" id="email-template-status-form" enctype="multipart/form-data" class="no-reload-form k-pane k-leaves">
    @csrf
    <span class="k-leaves__seal" aria-hidden="true"><x-k.icon name="send" :size="22" /></span>
    <div>
        <h2>{{ WhatALetterIsFor::nameOf(letter: $template['template_name']) }}</h2>
        <p>{{ WhatALetterIsFor::leavesWhen(letter: $template['template_name']) }}</p>
    </div>
    <div class="k-leaves__turn"><label class="k-leaves__said" for="email-template-status">{{ translate('this_letter_is_sent') }}</label><label class="switcher" for="email-template-status">
        <input class="switcher_input custom-modal-plugin" type="checkbox" value="1" name="status" id="email-template-status"
               {{ $template['status'] == 1 ? 'checked':'' }}
               data-modal-type="input-change-form" data-modal-form="#email-template-status-form"
               data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/email-verification-on.png') }}"
               data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/email-verification-off.png') }}"
               data-on-title="{{ translate('send_this_letter_from_now_on') }}"
               data-off-title="{{ translate('stop_sending_this_letter') }}"
               data-on-message="<p>{{ WhatALetterIsFor::leavesWhen(letter: $template['template_name']) }}</p>"
               data-off-message="<p>{{ translate('nobody_gets_this_letter_until_you_switch_it_on_again_its_words_stay') }}</p>"
               data-on-button-text="{{ translate('turn_on') }}"
               data-off-button-text="{{ translate('turn_off') }}">
        <span class="switcher_control"></span></label></div>
</form>
