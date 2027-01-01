{{-- The fields its provider asks for, as the connector describes them. A key that is held is named and never shown. --}}
@foreach ($gateway->fields as $field)
    @php($isHeld = in_array($field->name, $held, true))
    <x-k.field :label="\App\Services\Payments\Panel\WordsOfPaying::named($field->words)" for="{{ $formId }}-{{ $field->name }}" :required="$field->isRequired && !$isHeld"
               :hint="$isHeld ? translate('it_is_saved_leave_it_empty_to_keep_it') : ($field->help ? \App\Services\Payments\Panel\WordsOfPaying::named($field->help) : null)">
        <input class="form-control" id="{{ $formId }}-{{ $field->name }}" name="keys[{{ $field->name }}]" type="{{ $field->isSecret ? 'password' : 'text' }}" dir="ltr" maxlength="2000"
               autocomplete="{{ $field->isSecret ? 'new-password' : 'off' }}" spellcheck="false" @required($field->isRequired && $held === [] && !$isHeld) placeholder="{{ $isHeld ? '••••••••' : '' }}">
    </x-k.field>
@endforeach
