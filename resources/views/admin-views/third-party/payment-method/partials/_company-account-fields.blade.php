{{-- The label and the credentials of one gateway account. `$held` is the list of the NAMES it holds a credential under: a stored value never reaches the
     page, not even a part of it, and a field left empty keeps the one it stands for. --}}
<div class="row g-3">
    <div class="col-12">
        <label class="form-label" for="{{ $formId }}-label">{{ translate('label') }}</label>
        <input type="text" class="form-control" id="{{ $formId }}-label" name="label" maxlength="191" value="{{ $label }}">
    </div>
    @foreach ($credentials as $credential => $name)
        <div class="col-sm-6">
            <label class="form-label" for="{{ $formId }}-{{ $credential }}">
                {{ $name }}
                <span class="{{ in_array($credential, $held, true) ? 'text-success' : 'text-muted' }}">
                    ({{ in_array($credential, $held, true) ? translate('saved') : translate('missing') }})
                </span>
            </label>
            <input type="password" class="form-control" id="{{ $formId }}-{{ $credential }}" name="secrets[{{ $credential }}]" maxlength="2000"
                   autocomplete="new-password"
                   placeholder="{{ in_array($credential, $held, true) ? translate('stored_leave_blank_to_keep_it') : '' }}">
        </div>
    @endforeach
</div>
