{{-- The file of one account: whose it is, whether it takes payments, which keys lie in it, and what its provider confirmed. --}}
@php
    $gatewayName = translateIfKnown(str_replace('_', ' ', $account['gateway']));
    $formId = 'gateway-account-' . $account['id'];
    $held = [...$account['secrets_held'], ...($account['has_webhook_secret'] ? [\App\Services\Payments\GatewayAccountSecrets::WEBHOOK_SECRET] : [])];
@endphp
<div class="offcanvas offcanvas-end k-gate-drawer k-account-file" tabindex="-1" id="gateway-account-file-{{ $account['id'] }}" aria-labelledby="gateway-account-file-{{ $account['id'] }}-name">
    <div class="offcanvas-header">
        <h2 id="gateway-account-file-{{ $account['id'] }}-name" class="text-capitalize">{{ $gatewayName }}</h2>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="{{ translate('Close') }}"></button>
    </div>
    <div class="offcanvas-body">
        <section class="k-night k-account-file__cover">
            <img src="{{ dynamicAsset(path: 'public/assets/front-end/img/flags/' . strtolower(substr($account['market'], 0, 2)) . '.png') }}" alt="" width="44" height="44">
            <div>
                <b>{{ \App\Services\Storefront\StorefrontChoice::nameOf(country: $account['market']) }}</b>
                <span dir="auto">{{ $account['company'] ?? translate('company') . ': ' . translate('not_registered') }}</span>
            </div>
            <x-k.badge :tone="$account['environment'] === 'live' ? 'success' : 'warning'" :dot="false">{{ $account['environment'] === 'live' ? translate('live') : translate('test') }}</x-k.badge>
        </section>

        @if ($account['replaced'])
            <p class="k-account-file__old"><x-k.icon name="history" :size="18" />{{ translate('another_merchant_replaced_the_one_of_this_account_which_only_finishes_the_payments_it_took') }}</p>
        @else
            <form action="{{ route('admin.third-party.payment-method.accounts.status', ['account' => $account['id']]) }}" method="post" class="k-account-file__switch {{ $account['active'] ? 'is-on' : '' }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="status" value="{{ $account['active'] ? 0 : 1 }}">
                <p><b>{{ translate('take_payments_into_this_account') }}</b><span>{{ $account['active'] ? translate('active') : translate('inactive') }}</span></p>
                <button type="submit" class="k-btn {{ $account['active'] ? 'k-btn--danger' : 'k-btn--primary' }} k-btn--sm">{{ $account['active'] ? translate('turn_off') : translate('turn_on') }}</button>
                <x-k.step-up :id="'gateway-account-status-' . $account['id']" action="credential_change" class="k-account-file__sure" />
            </form>
        @endif

        <form action="{{ route('admin.third-party.payment-method.accounts.update', ['account' => $account['id']]) }}" method="post">
            @csrf
            @method('PUT')
            <x-k.part :title="translate('keys_of_the_account')" :lead="translate('leave_a_field_empty_to_keep_the_key_that_is_already_saved')" :level="3">
                @include('admin-views.third-party.payment-method.partials._company-account-fields', [
                    'label' => $account['label'],
                    'credentials' => $account['pay_later'] === null
                        ? $credentials
                        : array_intersect_key($credentials, array_flip([...$account['pay_later']['credentials'], ...$held])),
                ])

                @if ($account['secrets_held'] !== [] || $account['has_webhook_secret'] || $account['replaced'])
                    @include('admin-views.third-party.payment-method.partials._whose-credentials-these-are', ['replaced' => $account['replaced']])
                @endif

                @if ($account['company_to_file_under'] !== null)
                    <div class="k-warn k-account-file__company">
                        <x-k.icon name="building" :size="20" />
                        <div>
                            <p>{{ translate('this_gateway_account_is_filed_under_the_company_of_another_country') }}</p>
                            <label for="gateway-account-{{ $account['id'] }}-company">
                                <input type="checkbox" name="company" required value="{{ $account['company_to_file_under'] }}" id="gateway-account-{{ $account['id'] }}-company">
                                {{ translate('these_credentials_are_those_of_the_company_of_this_country_so_file_the_account_under_it') }}
                            </label>
                        </div>
                    </div>
                @endif

                <div class="k-account-file__do">
                    <x-k.step-up :id="$formId" action="credential_change" class="k-account-file__sure" />
                    <button type="submit" class="k-btn k-btn--primary">{{ translate('save') }}</button>
                </div>
            </x-k.part>
        </form>

        @if ($account['webhook_url'] !== null)
            <x-k.part :title="translate('webhook')" :level="3">
                <div class="k-address">
                    <input type="text" dir="ltr" readonly value="{{ $account['webhook_url'] }}" id="{{ $formId }}-address" aria-label="{{ translate('webhook') }}">
                    <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-k-copy="#{{ $formId }}-address" data-k-copied="{{ translate('copied') }}"><x-k.icon name="copy" :size="15" /><span>{{ translate('copy') }}</span></button>
                </div>
            </x-k.part>
        @endif

        @includeWhen($account['currencies'] !== [], 'admin-views.third-party.payment-method.partials._what-the-provider-agreed-to')
    </div>
</div>
