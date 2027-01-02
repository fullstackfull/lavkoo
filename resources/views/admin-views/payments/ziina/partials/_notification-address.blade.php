{{-- Ziina keeps one notification address for an account and has no way to read which one it is, so the address is shown to be copied and never sent from here. --}}
<x-k.part :title="translate('ziina_notification_address')" :lead="translate('ziina_keeps_one_notification_address_for_an_account')" :level="3">
    <x-k.line :label="translate('address_to_copy')" :hint="translate('nothing_here_registers_this_address_at_ziina')" kind="whole">
        <code dir="ltr">{{ $address }}</code>
        <button type="button" class="k-btn k-btn--secondary" data-k-copy="{{ $address }}" data-k-copied="{{ translate('copied_successfully') }}">
            <x-k.icon name="copy" :size="16" /> {{ translate('copy') }}
        </button>
    </x-k.line>
    <ul>
        <li>{{ translate('a_new_address_at_ziina_takes_the_place_of_the_one_the_account_has') }}</li>
        <li>{{ translate('ziina_has_no_way_to_show_the_address_that_is_registered_so_ask_whoever_uses_this_account_first') }}</li>
        <li>{{ translate('register_it_with_the_same_secret_that_is_saved_here') }}</li>
    </ul>
</x-k.part>
