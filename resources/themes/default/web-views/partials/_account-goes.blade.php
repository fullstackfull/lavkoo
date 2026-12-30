{{-- Before an account goes: what is lost with it, and when it cannot go yet. --}}
<x-lk.window id="account-goes" class="lk-goes" :title="translate('shall_your_account_go_for_good')" wide="460">
    <x-lk.scene name="door" :height="120" />
    <p>{{ translate('your_account_and_what_is_in_it_go_for_good') }}</p>
    <small>{{ translate('what_goes_and_what_the_law_keeps_when_an_account_closes') }}</small>
    <small>{{ translate('it_cannot_go_while_an_order_credit_or_points_are_left') }}</small>
    <x-slot:foot>
        <x-lk.button kind="back" data-by-post :href="route('account-delete', [auth('customer')->id()])">{{ translate('delete_my_account') }}</x-lk.button>
        <x-lk.button kind="line" data-lk-shut>{{ translate('keep_my_account') }}</x-lk.button>
    </x-slot:foot>
</x-lk.window>
