{{-- The label and the credentials of one gateway account. `$held` is the list of the NAMES it holds a credential under: a stored value never reaches the
     page, not even a part of it, and a field left empty keeps the one it stands for. --}}
<div class="k-key-fields">
    <div class="k-key-fields__label">
        <label for="{{ $formId }}-label">{{ translate('label') }}</label>
        <input type="text" class="form-control" id="{{ $formId }}-label" name="label" maxlength="191" dir="auto" value="{{ $label }}">
    </div>
    @foreach ($credentials as $credential => $name)
        @php($isHeld = in_array($credential, $held, true))
        <div class="k-account__key">
            <label for="{{ $formId }}-{{ $credential }}">{{ $name }}</label>
            @if ($formId !== 'new-gateway-account')<x-k.badge :tone="$isHeld ? 'success' : 'neutral'">{{ $isHeld ? translate('saved') : translate('missing') }}</x-k.badge>@endif
            <input type="password" class="form-control" dir="ltr" id="{{ $formId }}-{{ $credential }}" name="secrets[{{ $credential }}]" maxlength="2000"
                   autocomplete="new-password"
                   placeholder="{{ $isHeld ? translate('stored_leave_blank_to_keep_it') : '' }}">
        </div>
    @endforeach
</div>
