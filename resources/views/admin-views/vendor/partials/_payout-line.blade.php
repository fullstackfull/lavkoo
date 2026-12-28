{{-- One field of the paper form. The number in the name of its box is the place of the line: shops.js counts them anew when one comes or goes, so "required" stays with its line. --}}
<li class="k-asking__line">
    <select class="form-select" name="field_type[]" data-k-name="{{ translate('what_kind_of_answer') }}" aria-label="{{ translate('what_kind_of_answer') }}" data-required-msg="{{ translate('input_field_type_is_required') }}" required>
        @foreach (['string', 'number', 'date', 'password', 'email', 'phone'] as $type)
            <option value="{{ $type }}" @selected(($line['input_type'] ?? 'string') === $type)>{{ ucfirst(translate($type)) }}</option>
        @endforeach
    </select>
    <input type="text" class="form-control" name="field_name[]" dir="auto" maxlength="190" value="{{ str_replace('_', ' ', $line['input_name'] ?? '') }}" data-k-name="{{ translate('what_you_ask_for') }}" aria-label="{{ translate('what_you_ask_for') }}"
           placeholder="{{ translate('ex') . ': ' . translate('number_of_the_account') }}" data-required-msg="{{ translate('field_name_is_required') }}" required>
    <input type="text" class="form-control" name="placeholder_text[]" dir="auto" maxlength="190" value="{{ $line['placeholder'] ?? '' }}" data-k-name="{{ translate('the_hint_in_the_empty_place') }}" aria-label="{{ translate('the_hint_in_the_empty_place') }}"
           placeholder="{{ translate('ex') . ': ' . translate('you_find_it_in_the_app_of_your_bank') }}" data-required-msg="{{ translate('placeholder_field_is_required') }}" required>
    <label class="k-asking__must"><input type="checkbox" class="form-check-input" value="1" name="is_required[{{ $place }}]" @checked($line['is_required'] ?? true)><span>{{ translate('is_required') }}</span></label>
    <button type="button" class="k-round k-round--small remove-field" aria-label="{{ translate('remove_this_line') }}"><x-k.icon name="trash" :size="16" /></button>
</li>
