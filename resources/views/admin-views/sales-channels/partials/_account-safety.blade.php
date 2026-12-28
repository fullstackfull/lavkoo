{{-- The line from our shop to this channel: the two switches of the server and the three of the account, in the order they are checked, and what they add up to at its end.
     Expects $account, $writeState, $globalEnabled, $externalWritesEnabled, $labels. --}}
@php
    $isOpenHere = $globalEnabled;
    $isOpenToTheAccount = $isOpenHere && $account->enabled;
    $isOpenForReal = $isOpenToTheAccount && ! $account->dry_run;
    $isOpenOutside = $isOpenForReal && $externalWritesEnabled;
@endphp
<x-k.part :title="translate('how_this_account_may_talk_to_the_channel')">
    <ol class="k-cable k-cable--down">
        <li class="k-cable__from"><span aria-hidden="true"><x-k.icon name="arch" :size="30" /></span><b>{{ translate('our_shop') }}</b></li>
        <li @class(['k-cable__switch', 'is-on' => $globalEnabled, 'is-live' => $isOpenHere])>
            <i aria-hidden="true"></i>
            <b>{{ translate('channel_integrations') }} <button type="button" class="k-help" data-k-tip="SALES_CHANNELS_ENABLED" aria-label="{{ translate('channel_integrations') }}: SALES_CHANNELS_ENABLED">?</button></b>
            <em>{{ $globalEnabled ? translate('switched_on') : translate('switched_off') }}</em>
            <small>{{ $globalEnabled ? translate('channel_integrations_on_help') : translate('channel_integrations_off_help') }}</small>
        </li>
        <li @class(['k-cable__switch', 'is-on' => $account->enabled, 'is-live' => $isOpenToTheAccount])>
            <i aria-hidden="true"></i>
            <b>{{ translate('account_switch') }}</b>
            <em>{{ $account->enabled ? translate('enabled') : translate('Disabled') }}</em>
            <small>{{ translate('account_switch_help') }}</small>
            <form method="POST" action="{{ route('admin.sales-channels.accounts.toggle', ['account' => $account, 'action' => $account->enabled ? 'disable' : 'enable']) }}">@csrf
                <x-k.step-up id="account-switch" action="integration_switch" />
                <x-k.button type="submit">{{ $account->enabled ? translate('disable_account') : translate('enable_account') }}</x-k.button>
            </form>
        </li>
        <li @class(['k-cable__switch', 'is-on' => ! $account->dry_run, 'is-live' => $isOpenForReal])>
            <i aria-hidden="true"></i>
            <b>{{ translate('dry_run_mode') }}</b>
            <em>{{ $account->dry_run ? translate('rehearsal_only_nothing_is_sent') : translate('dry_run_off_writes_are_real') }}</em>
            <small>{{ translate('dry_run_help') }}</small>
            <form method="POST" action="{{ route('admin.sales-channels.accounts.dry-run', $account) }}">@csrf
                <input type="hidden" name="dry_run" value="{{ $account->dry_run ? 0 : 1 }}">
                @if ($account->dry_run)
                    <label class="k-tickline"><input class="form-check-input" type="checkbox" name="confirm_live" value="1"><span>{{ translate('confirm_that_writes_may_leave_this_host') }}</span></label>
                    @if ($errors->getBag('dry_run')->has('confirm_live'))<p class="k-field__error" role="alert">{{ $errors->getBag('dry_run')->first('confirm_live') }}</p>@endif
                @endif
                <x-k.step-up id="account-dry-run" action="integration_switch" />
                <x-k.button type="submit">{{ $account->dry_run ? translate('turn_dry_run_off') : translate('turn_dry_run_on') }}</x-k.button>
            </form>
        </li>
        <li @class(['k-cable__switch', 'is-on' => $externalWritesEnabled, 'is-live' => $isOpenOutside])>
            <i aria-hidden="true"></i>
            <b>{{ translate('external_writes') }} <button type="button" class="k-help" data-k-tip="SALES_CHANNELS_EXTERNAL_WRITES_ENABLED" aria-label="{{ translate('external_writes') }}: SALES_CHANNELS_EXTERNAL_WRITES_ENABLED">?</button></b>
            <em>{{ $externalWritesEnabled ? translate('switched_on') : translate('switched_off') }}</em>
            <small>{{ $externalWritesEnabled ? translate('external_writes_on_help') : translate('external_writes_off_help') }}</small>
        </li>
        <li @class(['k-cable__switch', 'is-on' => $account->write_enabled, 'is-live' => $isOpenOutside && $account->write_enabled])>
            <i aria-hidden="true"></i>
            <b>{{ translate('writes_on_this_account') }}</b>
            <em>{{ $account->write_enabled ? translate('writes_allowed') : translate('writes_not_allowed') }}</em>
            <small>{{ translate('writes_on_this_account_help') }}</small>
            <form method="POST" action="{{ route('admin.sales-channels.accounts.writes', $account) }}">@csrf
                <input type="hidden" name="allowed" value="{{ $account->write_enabled ? 0 : 1 }}">
                <x-k.step-up id="account-writes" action="integration_switch" />
                <x-k.button type="submit">{{ $account->write_enabled ? translate('forbid_writes') : translate('allow_writes') }}</x-k.button>
            </form>
        </li>
        <li @class(['k-cable__to', 'is-live' => $writeState->sendsForReal()])>
            <span aria-hidden="true"><x-k.icon name="store" :size="26" /></span>
            <b>{{ translate($account->channelCode()?->labelKey() ?? 'channel') }}: {{ translate($writeState->labelKey()) }}</b>
            <small>{{ translate($writeState->helpKey()) }}</small>
        </li>
    </ol>
</x-k.part>
