{{-- What the terminal of MTN needs before its first payment: a pair of keys of its own, then its activation. --}}
@php $hasItsKeys = $mtnTerminal && !empty($mtnTerminal->private_key); @endphp
<x-k.part :title="translate('MTN_Terminal_Security')" :level="3">
    <ol class="k-steps k-gate-drawer__steps">
        <li class="{{ $hasItsKeys ? 'is-done' : 'is-now' }}"><span>{{ translate('RSA_Keys') }}<br><small>{{ $hasItsKeys ? translate('generated') : translate('Not_Generated') }}</small></span></li>
        <li class="{{ $mtnTerminal && $mtnTerminal->is_activated ? 'is-done' : ($hasItsKeys ? 'is-now' : '') }}"><span>{{ translate('Terminal_Activation') }}<br><small>{{ $mtnTerminal && $mtnTerminal->is_activated ? translate('Activated') : translate('Not_Activated') }}</small></span></li>
    </ol>
    <div class="k-gate-drawer__do">
        @if(!$mtnTerminal || empty($mtnTerminal->private_key))
            <x-k.step-up id="mtn-generate-keys" action="credential_change" form="mtn-generate-keys-form" />
            <button type="submit" form="mtn-generate-keys-form" class="k-btn k-btn--secondary k-btn--block">{{ translate('Generate_RSA_Keys') }}</button>
            @if($gateway['mtn_key_files_are_there'])
                <x-k.step-up id="mtn-import-original-keys" action="credential_change" form="mtn-import-original-keys-form" />
                <button type="submit" form="mtn-import-original-keys-form" class="k-btn k-btn--secondary k-btn--block">{{ translate('import_the_mtn_keys_kept_on_the_server') }}</button>
            @endif
        @else
            <p class="k-note">{{ translate('RSA_keys_are_safely_stored_for_this_terminal.') }}</p>
            @if($mtnTerminal && !$mtnTerminal->is_activated)
                <x-k.step-up id="mtn-activate" action="credential_change" form="mtn-activate-form" />
                <button type="submit" form="mtn-activate-form" class="k-btn k-btn--primary k-btn--block">{{ translate('Activate_MTN_Terminal') }}</button>
            @endif
        @endif
    </div>
</x-k.part>
