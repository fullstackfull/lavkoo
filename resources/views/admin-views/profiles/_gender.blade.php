<x-k.line :label="translate('how_the_type_is_written')" for="gender" :hint="translate('arabic_and_spanish_write_it_another_way_for_a_woman_and_for_a_man')">
    <select class="form-select" id="gender" name="gender">
        <option value="">{{ translate('for_nobody_in_particular') }}</option>
        <option value="f" @selected(old('gender', $profile?->gender) === 'f')>{{ translate('for_a_woman') }}</option>
        <option value="m" @selected(old('gender', $profile?->gender) === 'm')>{{ translate('for_a_man') }}</option>
    </select>
</x-k.line>
