<x-k.dialog id="sign-out-modal" size="narrow" scene="door" :title="asked(translate('do_you_want_to_logout'))" :lead="translate('You_will_be_logout_from_your_panel.')">
    <div class="k-arrived__ways">
        <a href="{{ route('admin.logout') }}" class="k-btn k-btn--danger">{{ translate('logout') }}</a>
        <button type="button" class="k-btn k-btn--ghost" data-bs-dismiss="modal">{{ translate('No') }}</button>
    </div>
</x-k.dialog>
