{{-- The fields its provider asks for, as the connector describes them. A field of some regions alone waits until the region is chosen. A key that is held is named and never shown. --}}
@foreach ($gateway->fields as $field)
    @continue($region !== null && !$field->isOf(region: $region))
    @php($isHeld = in_array($field->name, $held, true))
    @if ($region === null && $field->regions !== [])<div data-k-of-region="{{ implode(' ', $field->regions) }}">@endif
    <x-k.field :label="\App\Services\Payments\Panel\WordsOfPaying::named($field->words)" for="{{ $formId }}-{{ $field->name }}" :required="$field->isRequired && !$isHeld"
               :hint="$isHeld ? translate('it_is_saved_leave_it_empty_to_keep_it') : ($field->help ? \App\Services\Payments\Panel\WordsOfPaying::named($field->help) : null)">
        <input class="form-control" id="{{ $formId }}-{{ $field->name }}" name="keys[{{ $field->name }}]" type="{{ $field->isSecret ? 'password' : 'text' }}" dir="ltr" maxlength="2000"
               autocomplete="{{ $field->isSecret ? 'new-password' : 'off' }}" spellcheck="false" @required($field->isRequired && $field->isOf(region: $region) && $held === [] && !$isHeld) placeholder="{{ $isHeld ? '••••••••' : '' }}">
    </x-k.field>
    @if ($region === null && $field->regions !== [])</div>@endif
@endforeach
