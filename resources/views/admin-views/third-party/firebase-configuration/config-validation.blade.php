{{-- What is said in a window when somebody switches on a way to sign in that Firebase cannot carry yet. --}}
<div class="k-not-yet">
    <p>
        {{ translate('it_looks_like_your_'.$data['type'].'_login_configuration_is_not_set_up_yet.') }}
        {{ translate('to_enable_the_'.$data['type'].'_login_option_please_set_up_the_'.$data['type'].'_configuration_first.') }}
    </p>
    <a class="k-btn k-btn--primary k-btn--block" href="{{ route('admin.third-party.firebase-configuration.setup') }}" target="_blank">{{ translate('go_to_Firebase_configuration') }}</a>
    <button type="button" class="k-btn k-btn--ghost k-btn--block" data-bs-dismiss="modal">{{ translate('cancel') }}</button>
</div>
