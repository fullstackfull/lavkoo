{{-- A write-only secret. The field is always empty: the page says only WHETHER a secret is stored. Blank keeps it; the box clears it.
     Expects $name (the secret's key), $label, $isSet (bool). --}}
<div @class(['k-secret', 'is-set' => $isSet])>
    <span class="k-secret__key" aria-hidden="true"><x-k.icon name="key" :size="20" /></span>
    <label for="secret-{{ $name }}">{{ $label }}</label>
    <input class="form-control" type="password" id="secret-{{ $name }}" name="secrets[{{ $name }}]" value="" autocomplete="new-password" spellcheck="false" dir="ltr"
           placeholder="{{ $isSet ? '••••••••' : '' }}" aria-describedby="secret-{{ $name }}-state">
    <div id="secret-{{ $name }}-state">
        <p>{{ $isSet ? translate('secret_is_set') : translate('secret_is_not_set') }}@if ($isSet). {{ translate('leave_blank_to_keep_the_stored_value') }}@endif</p>
        @if ($isSet)
            <label class="k-tickline"><input class="form-check-input" type="checkbox" name="clear_secrets[]" value="{{ $name }}"><span>{{ translate('clear_stored_value') }}</span></label>
        @endif
    </div>
    @error('secrets.' . $name)<p class="k-field__error" role="alert">{{ $message }}</p>@enderror
</div>
