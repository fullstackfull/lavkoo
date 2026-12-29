{{-- One thing the customer is asked for. The number in the name of its box is the place of the line: offline-payment.js counts them anew when one comes or goes. --}}
<li class="k-lines__line k-lines__line--asked" id="{{ $id }}">
    <input type="text" name="customer_input[]" class="form-control" dir="auto" maxlength="255" value="{{ $line['customer_input'] ?? '' }}" aria-label="{{ translate('what_you_ask_for') }}"
           placeholder="{{ translate('ex') . ': ' . translate('the_number_of_the_transfer') }}" data-required-msg="{{ translate('customer_input_field_is_required') }}" required>
    <input type="text" name="customer_placeholder[]" class="form-control" dir="auto" maxlength="255" value="{{ $line['customer_placeholder'] ?? '' }}" aria-label="{{ translate('the_hint_in_the_empty_place') }}"
           placeholder="{{ translate('ex') . ': ' . translate('you_find_it_on_the_receipt_of_the_bank') }}" data-required-msg="{{ translate('customer_placeholder_is_required') }}" required>
    <label class="k-lines__must"><input type="checkbox" class="form-check-input" value="1" name="is_required[{{ $place }}]" @checked(($line['is_required'] ?? 0) == 1)><span>{{ translate('is_required') }}</span></label>
    <button type="button" class="k-round k-round--small k-lines__out remove-input-fields-group" data-id="{{ $id }}" aria-label="{{ translate('remove_this_line') }}"><x-k.icon name="trash" :size="16" /></button>
</li>
