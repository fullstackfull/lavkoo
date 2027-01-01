{{-- One account: its keys, what it may be used for, and how it sends. Expects $account, $config, $secrets, $abilities, $bound, $companies, $addresses, $statuses. --}}
@php
    use App\Models\OtoAccountBinding;
    use App\Models\OtoParcel;
    use App\Services\Fulfillment\Decision\Accounts\VerifiedForCash;
    use App\Services\Fulfillment\Providers\Oto\OtoAbilities;
    use App\Services\Fulfillment\Providers\Oto\OtoOffer;
    use App\Services\Fulfillment\Providers\Oto\OtoSwitch;

    $works = $account->enabled && $account->checked_at && $account->last_error_message === null;
    $paysOutItsCash = app(VerifiedForCash::class)->isVerified(account: $config);
    $open = (array) $config->get('switches', []);
    $sorts = [OtoAbilities::AVAILABLE => 'success', OtoAbilities::NEEDS_SETUP => 'warning', OtoAbilities::NEEDS_PLAN => 'warning', OtoAbilities::NOT_TESTED => 'neutral', OtoAbilities::NOT_SUPPORTED => 'neutral'];
    $contracts = $config->list('contracts') ?: [OtoOffer::OF_OTO, OtoOffer::OWN];
@endphp
<section class="k-pane k-night k-stage k-dock__stands">
    @include('admin-views.fulfillment.partials._rings', ['joined' => $works])
    <div>
        <h2>{{ translate($works ? 'it_is_linked' : ($secrets['refresh_token'] ?? false ? 'it_is_ready_and_switched_off' : 'a_step_is_missing')) }}</h2>
        <p>{{ $account->last_error_message ?? ($account->checked_at ? translate('last_checked') . ': ' . $account->checked_at->diffForHumans() : translate('oto_was_never_checked')) }}</p>
    </div>
    <div class="k-dock__do">
        <form method="POST" action="{{ route('admin.fulfillment-providers.oto.check', $account->id) }}">@csrf<button class="k-btn k-btn--primary" type="submit"><x-k.icon name="pulse" :size="17" />{{ translate('test_connection') }}</button></form>
    </div>
</section>

<x-k.bench>
    <form method="POST" action="{{ route('admin.fulfillment-providers.oto.update', $account->id) }}" autocomplete="off" class="k-pane k-sheet">@csrf
        <x-k.part :title="translate('connection')">
            <x-k.line :label="translate('name')" for="name" required><input class="form-control" id="name" name="name" maxlength="120" required value="{{ old('name', $account->name) }}"></x-k.line>
            <x-k.line :label="translate('integration_enabled')" for="enabled" :hint="translate('oto_enabled_help')" kind="switch"><input type="hidden" name="enabled" value="0"><input class="k-switch" type="checkbox" role="switch" id="enabled" name="enabled" value="1" @checked(old('enabled', $account->enabled))></x-k.line>
            @foreach (['refresh_token', 'webhook_secret', 'webhook_authorization'] as $secret)
                <x-k.line :label="translate('oto_' . $secret)" :for="$secret" :hint="translate('oto_' . $secret . '_help')">
                    <input class="form-control" type="password" dir="ltr" id="{{ $secret }}" name="secrets[{{ $secret }}]" autocomplete="new-password" placeholder="{{ ($secrets[$secret] ?? false) ? '•••••••• (' . translate('configured') . ')' : '' }}">
                    @if ($secrets[$secret] ?? false)<label class="k-dock__forget"><input class="form-check-input" type="checkbox" name="forget[]" value="{{ $secret }}">{{ translate('oto_forget_this_key') }}</label>@endif
                </x-k.line>
            @endforeach
        </x-k.part>

        <x-k.part :title="translate('oto_what_it_may_do')" :lead="translate('oto_what_it_may_do_help')">
            @foreach (OtoSwitch::cases() as $switch)
                <x-k.line :label="translate($switch->labelKey())" :for="'switch-' . $switch->value" :hint="translate($switch->helpKey())" kind="switch"><input type="hidden" name="switches[{{ $switch->value }}]" value="0"><input class="k-switch" type="checkbox" role="switch" id="switch-{{ $switch->value }}" name="switches[{{ $switch->value }}]" value="1" @checked(old('switches.' . $switch->value, $open[$switch->value] ?? false))></x-k.line>
            @endforeach
        </x-k.part>

        <x-k.part :title="translate('dispatch_controls')">
            @foreach ([
                ['dry_run', translate('dry_run_mode'), translate('dry_run_help'), true],
                ['auto_dispatch', translate('send_automatically'), translate('send_automatically_help'), false],
                ['cod_supported', translate('cash_on_delivery_supported'), null, false],
            ] as [$field, $label, $hint, $atFirst])
                <x-k.line :label="$label" :for="$field" :hint="$hint" kind="switch"><input type="hidden" name="{{ $field }}" value="0"><input class="k-switch" type="checkbox" role="switch" id="{{ $field }}" name="{{ $field }}" value="1" @checked(old($field, $config->bool($field, $atFirst)))></x-k.line>
            @endforeach
            <x-k.line :label="translate('cod_settlement_verified')" :hint="translate('the_proof_of_cash_at_the_door_answers_this')">
                <x-k.badge :tone="$paysOutItsCash ? 'success' : 'neutral'">{{ translate($paysOutItsCash ? 'yes' : 'no') }}</x-k.badge>
                <a class="k-link" href="{{ route('admin.fulfillment-providers.who-ships.work', [$config->provider->code(), $config->accountId]) }}">{{ translate('what_it_does') }}</a>
            </x-k.line>
            <x-k.line :label="translate('dispatch_when_order_status_is')" :hint="translate('dispatch_statuses_help')">
                <div class="k-dock__ticks">@foreach ($statuses as $status)<label><input class="form-check-input" type="checkbox" name="dispatch_order_statuses[]" value="{{ $status }}" @checked(in_array($status, $config->list('dispatch_order_statuses'), true))>{{ translate($status) }}</label>@endforeach</div>
            </x-k.line>
            <x-k.line :label="translate('oto_way_of_booking')" for="booking_way" :hint="translate('oto_way_of_booking_help')">
                <select class="form-control" id="booking_way" name="booking_way">@foreach ([OtoParcel::TWO_STEPS, OtoParcel::WITH_THE_ORDER] as $way)<option value="{{ $way }}" @selected(old('booking_way', $config->string('booking_way')) === $way)>{{ translate('oto_way_' . $way) }}</option>@endforeach</select>
            </x-k.line>
            <x-k.line :label="translate('oto_order_prefix')" for="order_prefix" :hint="translate('oto_order_prefix_help')"><input class="form-control" dir="ltr" id="order_prefix" name="order_prefix" maxlength="12" value="{{ old('order_prefix', $config->string('order_prefix')) }}"></x-k.line>
            <x-k.line :label="translate('oto_contracts')" :hint="translate('oto_contracts_help')">
                <div class="k-dock__ticks">@foreach ([OtoOffer::OF_OTO, OtoOffer::OWN] as $contract)<label><input class="form-check-input" type="checkbox" name="contracts[]" value="{{ $contract }}" @checked(in_array($contract, $contracts, true))>{{ translate('oto_contract_' . $contract) }}</label>@endforeach</div>
            </x-k.line>
            <x-k.line :label="translate('oto_price_minutes')" for="price_minutes" :hint="translate('oto_price_minutes_help')"><input class="form-control" type="number" min="1" max="1440" id="price_minutes" name="price_minutes" value="{{ old('price_minutes', $config->int('price_minutes', 30)) }}"></x-k.line>
            <x-k.line :label="translate('oto_volume_divisor')" for="volume_divisor" :hint="translate('oto_volume_divisor_help')"><input class="form-control" type="number" min="1000" max="10000" id="volume_divisor" name="volume_divisor" value="{{ old('volume_divisor', $config->int('volume_divisor', 5000)) }}"></x-k.line>
        </x-k.part>

        <x-k.part :title="translate('oto_whom_it_serves')" :lead="translate('oto_whom_it_serves_help')">
            @if ($companies->isNotEmpty())
                <x-k.line :label="translate('oto_bound_to_company')"><div class="k-dock__ticks">@foreach ($companies as $company)<label><input class="form-check-input" type="checkbox" name="bindings[company][]" value="{{ $company->id }}" @checked(in_array((string) $company->id, $bound['company'] ?? [], true))><bdi>{{ $company->trade_name ?: $company->legal_name }}</bdi></label>@endforeach</div></x-k.line>
            @endif
            @foreach (array_diff(OtoAccountBinding::KINDS, [OtoAccountBinding::COMPANY]) as $kind)
                <x-k.line :label="translate('oto_bound_to_' . $kind)" :for="'bound-' . $kind"><input class="form-control" dir="auto" id="bound-{{ $kind }}" name="bindings[{{ $kind }}]" value="{{ implode(', ', $bound[$kind] ?? []) }}" placeholder="{{ translate('oto_several_with_a_comma') }}"></x-k.line>
            @endforeach
        </x-k.part>

        <x-k.step-up id="oto-account" action="credential_change" />
        <x-k.save><button class="btn btn-primary" type="submit">{{ translate('save_settings') }}</button></x-k.save>
    </form>

    <x-slot:side>
        <section class="k-dock__beside">
            <h2 class="k-title">{{ translate('capabilities') }}</h2>
            @foreach ($sorts as $state => $tone)
                @continue(!$abilities->has($state))
                <details @if ($state === OtoAbilities::AVAILABLE) open @endif><summary><x-k.badge :tone="$tone">{{ translate('oto_ability_' . $state) }}</x-k.badge><span class="k-num">{{ $abilities[$state]->count() }}</span></summary>
                    <ul>@foreach ($abilities[$state] as $name => $ability)<li>{{ translate('oto_can_' . $name) }} @if ($ability['plan'] !== '' && $ability['plan'] !== 'Free')<small>{{ translate('oto_from_the_plan') }} <bdi>{{ $ability['plan'] }}</bdi></small>@endif</li>@endforeach</ul></details>
            @endforeach
            <h2 class="k-title">{{ translate('oto_addresses_of_messages') }}</h2>
            <p>{{ translate('oto_addresses_of_messages_help') }}</p>
            @foreach ($addresses as $kind => $address)<p><b dir="ltr">{{ $kind }}</b><code class="k-oto__address" dir="ltr">{{ $address }}</code></p>@endforeach
        </section>
    </x-slot:side>
</x-k.bench>
