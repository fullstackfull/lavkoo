{{-- The label and the credentials of one gateway account. `$held` is the list of the NAMES it holds a credential under: a stored value never reaches the
     page, not even a part of it, and a field left empty keeps the one it stands for. `$ofGateway` is the gateway of the account: a field another gateway has
     a use for is not shown, and one that is no secret of this gateway is not printed at all unless the gateway is still to be chosen. --}}
<div class="k-key-fields">
    <div class="k-key-fields__label">
        <label for="{{ $formId }}-label">{{ translate('label') }}</label>
        <input type="text" class="form-control" id="{{ $formId }}-label" name="label" maxlength="191" dir="auto" value="{{ $label }}">
    </div>
    @foreach ($credentials as $credential => $name)
        @php($isHeld = in_array($credential, $held, true))
        @php($isAsked = $isHeld || in_array($ofGateway, $gatewaysOf[$credential] ?? [], true))
        @continue(!$isAsked && $formId !== 'new-gateway-account' && in_array($credential, \App\Services\Payments\GatewayAccountSecrets::DETAILS, true))
        <div class="k-account__key {{ $isAsked ? '' : 'd-none' }}" data-k-key-of="{{ implode(' ', $gatewaysOf[$credential] ?? []) }}">
            <label for="{{ $formId }}-{{ $credential }}">{{ $name }}</label>
            @if ($formId !== 'new-gateway-account')<x-k.badge :tone="$isHeld ? 'success' : 'neutral'">{{ $isHeld ? translate('saved') : translate('missing') }}</x-k.badge>@endif
            <input type="{{ in_array($credential, \App\Services\Payments\GatewayAccountSecrets::DETAILS, true) && $credential !== 'password' ? 'text' : 'password' }}" class="form-control" dir="ltr" id="{{ $formId }}-{{ $credential }}" name="secrets[{{ $credential }}]" maxlength="2000"
                   autocomplete="new-password"
                   placeholder="{{ $isHeld ? translate('stored_leave_blank_to_keep_it') : '' }}">
        </div>
    @endforeach
</div>
