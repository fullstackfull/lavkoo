{{-- What can be done with one card. $method: VendorWithdrawMethodInfo --}}
<div class="k-paykeys">
    <form action="{{ route('vendor.shop.payment-information.update-status') }}" method="post" enctype="multipart/form-data" id="status-change-form-{{ $method->id }}">
        @csrf
        <input name="id" type="hidden" value="{{ $method->id }}">
        <label class="switcher"@if ($method->is_default == 1) data-k-tip="{{ translate('the_first_choice_is_always_offered') }}"@endif>
            <input type="checkbox" value="1" name="status" class="switcher_input custom-modal-plugin" data-id="{{ $method->id }}" aria-label="{{ translate('offered_when_you_ask_for_your_money') }}: {{ $method->method_name }}"
                {{ $method->is_active ? 'checked' : '' }}
                {{ $method->is_default == 1 ? 'disabled' : '' }}
                data-modal-type="input-change-form"
                data-modal-form="#status-change-form-{{ $method->id }}"
                data-on-title="{{ asked(translate('offer_this_way_again')) }}"
                data-off-title="{{ asked(translate('put_this_way_aside')) }}"
                data-on-message="<p>{{ translate('you_can_choose_it_when_you_ask_for_your_money') }}</p>"
                data-off-message="<p>{{ translate('it_stays_written_here_but_cannot_be_chosen_when_you_ask_for_your_money') }}</p>">
            <span class="switcher_control"></span>
        </label>
        <span>{{ $method->is_active ? translate('offered_when_you_ask_for_your_money') : translate('put_aside') }}</span>
    </form>
    <div>
        @if (!$method['is_default'] === true)
            <x-k.button size="sm" icon="star" data-toggle="modal" data-target="#methodDefaultModal{{ $method['id'] }}">{{ translate('make_it_the_first_choice') }}</x-k.button>
        @endif
        <button type="button" class="k-round" data-toggle="offcanvas" data-target=".edit-payment-offcanvas-{{ $method->id }}" aria-label="{{ translate('Edit') }}: {{ $method->method_name }}" data-k-tip="{{ translate('Edit') }}"><x-k.icon name="edit" :size="17" /></button>
        @if (!$method['is_default'] === true)
            <button type="button" class="k-round" data-toggle="modal" data-target="#methodDeleteModal{{ $method['id'] }}" aria-label="{{ translate('Delete') }}: {{ $method->method_name }}" data-k-tip="{{ translate('Delete') }}"><x-k.icon name="trash" :size="17" /></button>
        @endif
    </div>
</div>
