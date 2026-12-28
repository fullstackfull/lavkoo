{{-- What one reason is made of. $reason is null for a new one. --}}
@php
    $of = $reason['id'] ?? 'new';
    $places = max(15, (int) ($reason['priority'] ?? 1));
@endphp
<div class="k-qa__words">
    <x-k.field :label="translate('reason_title')" :for="'reason-title-' . $of" required :error="$reason ? null : $errors->first('title')">
        <input type="text" name="title" class="form-control" id="reason-title-{{ $of }}" dir="auto" maxlength="50" value="{{ $reason['title'] ?? '' }}"
               data-required-msg="{{ translate('reason_title_is_required') }}" placeholder="{{translate('enter_title')}}" required>
    </x-k.field>
    <x-k.field :label="translate('its_place')" :for="'reason-priority-' . $of" :help="translate('place_1_is_read_first_two_of_one_place_stand_in_the_order_they_were_written')">
        <select name="priority" class="form-select" id="reason-priority-{{ $of }}">
            @for($index = 1; $index <= $places; $index++)
                <option value="{{ $index }}" {{ ($reason['priority'] ?? 1) == $index ? 'selected' : '' }}>{{ $index }}</option>
            @endfor
        </select>
    </x-k.field>
    <x-k.field class="is-whole" :label="translate('Reason_Description')" :for="'reason-description-' . $of" required :error="$reason ? null : $errors->first('description')">
        <textarea class="form-control" name="description" id="reason-description-{{ $of }}" rows="3" dir="auto" maxlength="150" placeholder="{{translate('write_description').'...'}}"
                  data-required-msg="{{ translate('Description_is_required') }}" required>{{ $reason['description'] ?? '' }}</textarea>
    </x-k.field>
</div>
