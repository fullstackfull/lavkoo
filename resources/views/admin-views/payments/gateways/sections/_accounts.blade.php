@php
    use App\Services\Payments\Panel\PaymentPanelPermissionService as May;

    $checks = $row->checks;
    $mayTurn = static fn (array $among): bool => May::canIn(permission: May::ORDER_AND_SWITCH, markets: $among);
@endphp
@forelse ($accounts as $id => $account)
    @php($isOn = $draft->content->accounts[$id]['on'] ?? false)
    <article @class(['k-pane', 'k-account', 'is-off' => !$isOn])>
        <header class="k-account__head">
            <div>
                <h2><bdi>{{ $account->label }}</bdi></h2>
                <p>{{ sideBySide([$account->companyName, $account->externalMerchant, $account->region]) }}</p>
            </div>
            <x-k.badge :tone="$account->isTest() ? 'warning' : 'accent'" :dot="false">{{ translate($account->isTest() ? 'test' : 'live') }}</x-k.badge>
            @if ($account->isGoverned && !$account->isVerified)<x-k.badge tone="warning">{{ translate('waits_for_a_check') }}</x-k.badge>@endif
            <x-k.badge :tone="$isOn ? 'success' : 'neutral'">{{ translate($isOn ? 'it_is_on' : 'it_is_off') }}</x-k.badge>
        </header>

        @if (count($served[$id]) > 1)
            <p class="k-pay-note"><x-k.icon name="alert" :size="17" /><span>{{ translate('markets_that_share_this_account') }}: <b class="k-num">{{ count($served[$id]) }}</b>. {{ translate('its_keys_and_its_switch_are_felt_in_all_of_them') }}</span></p>
        @endif

        <dl class="k-account__facts">
            <div><dt>{{ translate('keys_it_holds') }}</dt><dd>{{ $account->keysHeld === [] ? translate('none') : sideBySide(array_map(static fn (string $name): string => \App\Services\Payments\Panel\WordsOfPaying::named(collect($gateway->fields)->firstWhere('name', $name)->words ?? $name), $account->keysHeld)) }}</dd></div>
            <div><dt>{{ translate('last_check') }}</dt><dd>
                @if ($check = $checks[$id] ?? null)
                    <span @class(['is-good' => $check->passed && $check->asked, 'is-bad' => !$check->passed])>{{ \App\Services\Payments\Panel\WordsOfPaying::named($check->words) }}</span>
                    <small>{{ sideBySide([translate($check->asked ? 'the_provider_was_asked' : 'the_provider_was_not_asked'), dateForItsReaders($check->updated_at, 'j M، H:i')]) }}</small>
                @else
                    {{ translate('never_checked') }}
                @endif
            </dd></div>
        </dl>

        @foreach (array_filter(['address_for_notifications' => view()->exists('admin-views.payments.' . $gateway->key . '.partials._notification-address') ? null : $account->notifyAt, 'address_of_return' => $account->returnTo]) as $words => $address)
            <div class="k-pay-address">
                <label for="address-{{ $id }}-{{ $loop->index }}">{{ \App\Services\Payments\Panel\WordsOfPaying::named($words) }}</label>
                <input class="form-control" id="address-{{ $id }}-{{ $loop->index }}" value="{{ $address }}" dir="ltr" readonly>
                <x-k.button size="sm" icon="copy" data-k-copies="#address-{{ $id }}-{{ $loop->index }}" data-k-copied="{{ translate('Copied') }}"><span>{{ translate('copy') }}</span></x-k.button>
            </div>
        @endforeach
        {{-- What a gateway has to say of its own about that address: its part writes the piece, this page shows it. --}}
        @if ($account->notifyAt) @includeIf('admin-views.payments.' . $gateway->key . '.partials._notification-address', ['address' => $account->notifyAt])
        @elseif ($account->isGoverned) <p class="k-pay-note"><x-k.icon name="info" :size="17" /><span>{{ translate('this_account_has_no_address_for_notifications_yet') }}</span></p> @endif

        <div class="k-account__do">
            <form action="{{ route('admin.payments.gateways.accounts.check', ['account' => $id]) }}" method="post">@csrf<x-k.button type="submit" size="sm" icon="refresh">{{ translate('check_the_connection') }}</x-k.button></form>
            @if ($account->isGoverned && !$isOn && $mayTurn($feltIn[$id]))
                <form action="{{ route('admin.payments.gateways.save', ['gateway' => $gateway->key, 'section' => 'accounts']) }}" method="post">
                    @csrf<input type="hidden" name="rows[{{ $id }}]" value="1"><x-k.button type="submit" size="sm">{{ translate('switch_it_on_in_the_draft') }}</x-k.button>
                </form>
            @endif
            @foreach ($served[$id] as $market)
                @continue(!isset($markets[$market]) || !$isOn || !$mayTurn([$market]))
                <x-k.button size="sm" variant="ghost" :href="route('admin.payments.gateways.accounts.stopping', ['account' => $id, 'market' => $market])">{{ translate('stop_in_this_market') }}: {{ $markets[$market]->name }}</x-k.button>
            @endforeach
            @if ($isOn && $account->isGoverned && $mayTurn($feltIn[$id]))
                <x-k.button size="sm" variant="danger" :href="route('admin.payments.gateways.accounts.stopping', ['account' => $id])">{{ translate('stop_this_account_in_every_market') }}</x-k.button>
            @endif
        </div>

        @if ($account->isGoverned && !$account->isVerified)
            <p class="k-pay-note"><x-k.icon name="alert" :size="17" /><span>{{ translate('it_takes_no_payment_until_its_provider_or_a_person_says_that_these_keys_are_of_this_merchant') }}</span></p>
            @if ($mayConfirm[$id])
                <details class="k-account__keys">
                    <summary>{{ translate('confirm_it_yourself') }}</summary>
                    <form action="{{ route('admin.payments.gateways.accounts.confirm', ['account' => $id]) }}" method="post" autocomplete="off">
                        @csrf
                        <p class="k-pay-quiet">{{ translate('do_this_only_after_you_saw_this_merchant_in_the_page_of_the_provider') }}</p>
                        <x-k.step-up id="confirm-{{ $id }}" class="k-pay-sure" />
                        <x-k.button type="submit" variant="primary">{{ translate('these_keys_are_of_this_merchant') }}</x-k.button>
                    </form>
                </details>
            @endif
        @endif

        @if ($mayWriteKeys[$id])
            <details class="k-account__keys">
                <summary>{{ translate('change_the_name_or_the_keys') }}</summary>
                <form action="{{ route('admin.payments.gateways.accounts.update', ['account' => $id]) }}" method="post" autocomplete="off">
                    @csrf
                    <div class="k-pay-fields">
                        <x-k.field :label="translate('name_of_the_account')" for="account-{{ $id }}-label" required><input class="form-control" id="account-{{ $id }}-label" name="label" maxlength="120" required value="{{ $account->label }}"></x-k.field>
                        @include('admin-views.payments.gateways.sections._keys', ['formId' => "account-$id", 'held' => $account->keysHeld])
                        <label class="k-pay-tick"><input class="form-check-input" type="checkbox" name="is_shared_outside" value="1" @checked($account->isSharedOutside)><span>{{ translate('this_account_also_takes_payments_for_another_shop_or_program') }}</span></label>
                    </div>
                    <x-k.step-up id="account-{{ $id }}" action="credential_change" class="k-pay-sure" />
                    <x-k.button type="submit" variant="primary">{{ translate('save_the_keys_now') }}</x-k.button>
                </form>
            </details>
        @elseif (count($feltIn[$id]) > 1)
            <p class="k-pay-quiet">{{ translate('its_keys_are_changed_by_who_answers_for_every_market_it_serves') }}</p>
        @endif
    </article>
@empty
    <x-k.empty scene="rings_apart" :title="translate('no_merchant_account_yet')" :text="translate('open_one_with_what_the_provider_gave_you')" />
@endforelse

@if ($mayOpen)
    <details class="k-pane k-sheet k-account-new" @if ($errors->any() || $accounts === []) open @endif>
        <summary><x-k.icon name="plus" :size="17" />{{ translate('open_an_account') }}</summary>
        <form action="{{ route('admin.payments.gateways.accounts.store') }}" method="post" autocomplete="off">
            @csrf
            <input type="hidden" name="gateway" value="{{ $gateway->key }}">
            <div class="k-pay-fields">
                <x-k.field :label="translate('name_of_the_account')" for="new-label" required><input class="form-control" id="new-label" name="label" maxlength="120" required value="{{ old('label') }}"></x-k.field>
                @if ($isOneMarket)
                    <input type="hidden" name="market" value="{{ array_key_first($markets) }}">
                @else
                    <x-k.field :label="translate('company_it_belongs_to')" for="new-market" required>
                        <select class="form-select" id="new-market" name="market" required>
                            @foreach ($markets as $market)<option value="{{ $market->key }}" @disabled($market->companyId === null) @selected(old('market') === $market->key)>{{ sideBySide([$market->companyName ?? translate('no_company'), $market->name]) }}</option>@endforeach
                        </select>
                    </x-k.field>
                @endif
                <x-k.field :label="translate('mode')" for="new-environment" required>
                    <select class="form-select" id="new-environment" name="environment" required>
                        <option value="test">{{ translate('test') }}</option>
                        <option value="live" @selected(old('environment') === 'live')>{{ translate('live') }}</option>
                    </select>
                </x-k.field>
                @if ($gateway->regions !== [])
                    <x-k.field :label="translate('region_at_the_provider')" for="new-region" required>
                        <select class="form-select" id="new-region" name="region" required>
                            @foreach ($gateway->regions as $region => $host)<option value="{{ $region }}" @selected(old('region') === $region)>{{ strtoupper($region) }} — {{ parse_url($host, PHP_URL_HOST) ?: $host }}</option>@endforeach
                        </select>
                    </x-k.field>
                @endif
                <x-k.field :label="translate('number_of_the_merchant_at_the_provider')" for="new-merchant" :hint="translate('leave_it_empty_where_the_provider_tells_it_by_itself')"><input class="form-control" id="new-merchant" name="external_merchant" maxlength="120" dir="ltr" value="{{ old('external_merchant') }}"></x-k.field>
                @include('admin-views.payments.gateways.sections._keys', ['formId' => 'new', 'held' => []])
                        <label class="k-pay-tick"><input class="form-check-input" type="checkbox" name="is_shared_outside" value="1" @checked(old('is_shared_outside'))><span>{{ translate('this_account_also_takes_payments_for_another_shop_or_program') }}</span></label>
            </div>
            <x-k.step-up id="new-account" action="credential_change" class="k-pay-sure" />
            <div class="k-pay-keep"><p>{{ translate('a_new_account_is_off_and_serves_no_market') }}</p><x-k.button type="submit" variant="primary">{{ translate('open_an_account') }}</x-k.button></div>
        </form>
    </details>
@endif
