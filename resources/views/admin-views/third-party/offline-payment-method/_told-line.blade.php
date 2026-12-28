{{-- One line of what we tell the customer. --}}
<li class="k-lines__line" id="{{ $id }}">
    <input type="text" name="input_name[]" class="form-control" dir="auto" maxlength="255" value="{{ $line['input_name'] ?? '' }}" aria-label="{{ translate('what_the_line_is_called') }}"
           placeholder="{{ translate('ex') . ': ' . translate('bank_Name') }}" data-required-msg="{{ translate('input_field_name_is_required') }}" required>
    <input type="text" name="input_data[]" class="form-control" dir="auto" maxlength="255" value="{{ $line['input_data'] ?? '' }}" aria-label="{{ translate('what_stands_in_the_line') }}"
           placeholder="{{ translate('ex') . ': ' . translate('the_name_of_your_bank') }}" data-required-msg="{{ translate('input_data_is_required') }}" required>
    <button type="button" class="k-round k-round--small k-lines__out remove-input-fields-group" data-id="{{ $id }}" aria-label="{{ translate('remove_this_line') }}"><x-k.icon name="trash" :size="16" /></button>
</li>
