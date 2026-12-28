{{-- Closes a ticket or opens it again, after one question. Expects `ticket`; `at` names the place it stands in, for the open ticket is also a line of the list. --}}
@php
    $isOpen = $ticket['status'] === 'open';
    $form = "support-ticket-{$ticket['id']}-$at";
@endphp
<form action="{{route('admin.support-ticket.status')}}" method="post" id="{{ $form }}" class="no-reload-form {{ $class ?? '' }}" data-k-ticket-form="{{ $ticket['id'] }}">
    @csrf
    <input type="hidden" name="id" value="{{ $ticket['id'] }}">
    <label class="k-ticked" title="{{ translate('close_the_ticket') }}">
        <input class="switcher_input custom-modal-plugin" type="checkbox" name="status" value="{{ $isOpen ? 'close' : 'open' }}" {{ $isOpen ? 'checked' : '' }}
               data-modal-type="input-change-form" data-modal-form="#{{ $form }}"
               data-on-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/support-ticket-on.png') }}"
               data-off-image="{{ dynamicAsset(path: 'public/assets/new/back-end/img/modal/support-ticket-off.png') }}"
               data-on-title="{{ translate('open_this_ticket_again_now') }}" data-off-title="{{ translate('close_this_ticket_now') }}"
               data-on-message="<p>{{ translate('what_opening_a_ticket_again_does') }}</p>" data-off-message="<p>{{ translate('what_closing_a_ticket_does') }}</p>"
               data-on-confirm-text="{{ translate('open') }}" data-off-confirm-text="{{ translate('close') }}">
        <span class="k-ticked__mark" aria-hidden="true"><x-k.icon name="check" :size="16" /></span>
        <span class="k-ticked__word" data-k-when="open">{{ translate('close_the_ticket') }}</span>
        <span class="k-ticked__word" data-k-when="close">{{ translate('open_the_ticket_again') }}</span>
    </label>
</form>
