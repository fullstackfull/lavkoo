{{-- What the provider confirmed for this account (D2-05, D2-09): the currencies on record, a button that takes one off it, and the form that records one.
     The amounts are asked of a pay-later provider alone, because that is the one method the checkout offers by the amount of the order. --}}
@php
    use App\Services\Payments\Bnpl\BnplAccountCard;
    use App\Services\Payments\Bnpl\BnplEligibility;

    $payLater = $account['pay_later'];
    $agreementId = 'gateway-account-agreement-' . $account['id'];
@endphp
<x-k.part class="k-agreement" :title="translate('what_the_provider_confirmed_for_this_account')" :lead="translate('record_only_what_the_provider_confirmed_in_writing_and_once_a_currency_is_on_record_the_account_takes_no_other')" :level="3">
    @if ($payLater !== null)
        <p class="k-agreement__offered {{ $payLater['refusal'] === null ? 'is-good' : 'is-bad' }}">
            <span>{{ translate('offered_at_the_checkout_of_this_country') }}</span>
            <b>
                {{ match ($payLater['refusal']) {
                    null => translate('yes_for_orders_within_the_recorded_amounts'),
                    BnplEligibility::NOT_SWITCHED_ON => translate('no_because_paying_later_is_switched_off_on_the_server'),
                    BnplAccountCard::OF_THE_OTHER_MODE => translate('no_because_the_server_takes_pay_later_payments_in_the_other_mode'),
                    BnplEligibility::NO_ACCOUNT => translate('no_because_this_account_is_switched_off'),
                    BnplEligibility::NO_ADAPTER => translate('no_because_this_platform_does_not_speak_to_the_provider_yet'),
                    BnplEligibility::DECIMALS_NOT_VERIFIED => translate('no_because_nobody_has_verified_this_gateway_for_a_currency_of_three_decimals'),
                    default => translate('no_because_what_the_provider_confirmed_in_the_currency_of_this_country_is_not_on_record'),
                } }}
            </b>
        </p>
        <x-k.field :label="translate('address_the_provider_sends_its_notifications_to')" :for="$agreementId . '-address'">
            <div class="k-address">
                <input type="text" dir="ltr" readonly value="{{ $payLater['notified_at'] }}" id="{{ $agreementId }}-address">
                <button type="button" class="k-btn k-btn--secondary k-btn--sm" data-k-copy="#{{ $agreementId }}-address" data-k-copied="{{ translate('copied') }}"><x-k.icon name="copy" :size="15" /><span>{{ translate('copy') }}</span></button>
            </div>
        </x-k.field>
        @if ($payLater['secret_travels_in'] !== null)
            <p class="k-agreement__header">{{ translate('header_the_provider_sends_the_webhook_secret_in') }}: <code>{{ $payLater['secret_travels_in'] }}</code></p>
        @endif
    @endif

    @if ($account['agreed'] !== [])
        <ul class="k-agreement__all">
            @foreach ($account['agreed'] as $currency => $agreed)
                <li>
                    <b>{{ $currency }}</b>
                    <div>
                        @if ($agreed['minimum'] !== null)<span class="k-num" dir="ltr">({{ $agreed['minimum'] }} – {{ $agreed['maximum'] }})</span>@endif
                        <span>{{ translate('confirmed_by') }}: <bdi>{{ $agreed['confirmed_by'] }}</bdi></span>
                        <time dir="ltr">{{ $agreed['confirmed_on'] }}</time>
                        @if ($agreed['reference'] !== null)<span>{{ translate('reference') }}: <bdi>{{ $agreed['reference'] }}</bdi></span>@endif
                    </div>
                    <form action="{{ route('admin.third-party.payment-method.accounts.agreement', ['account' => $account['id']]) }}" method="post">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="status" value="0">
                        <input type="hidden" name="currency" value="{{ $currency }}">
                        <x-k.step-up :id="$agreementId . '-' . $currency" action="credential_change" class="k-account-file__sure" />
                        <button type="submit" class="k-btn k-btn--ghost k-btn--sm">{{ translate('remove') }}</button>
                    </form>
                </li>
            @endforeach
        </ul>
    @endif

    <form action="{{ route('admin.third-party.payment-method.accounts.agreement', ['account' => $account['id']]) }}" method="post" class="k-agreement__new">
        @csrf
        @method('PUT')
        <input type="hidden" name="status" value="1">
        <x-k.field :label="translate('Currency')" :for="$agreementId . '-currency'" required>
            <select class="form-select" id="{{ $agreementId }}-currency" name="currency" required>
                @foreach ($account['currencies'] as $currency)
                    <option value="{{ $currency }}">{{ $currency }}</option>
                @endforeach
            </select>
        </x-k.field>
        <x-k.field :label="translate('confirmed_on')" :for="$agreementId . '-confirmed-on'" required>
            <input type="date" class="form-control" id="{{ $agreementId }}-confirmed-on" name="confirmed_on" max="{{ now()->toDateString() }}" required>
        </x-k.field>
        <x-k.field :label="translate('confirmed_by')" :for="$agreementId . '-confirmed-by'" required>
            <input type="text" class="form-control" id="{{ $agreementId }}-confirmed-by" name="confirmed_by" dir="auto" maxlength="191" required>
        </x-k.field>
        <x-k.field :label="translate('reference')" :for="$agreementId . '-reference'">
            <input type="text" class="form-control" id="{{ $agreementId }}-reference" name="reference" dir="auto" maxlength="191">
        </x-k.field>
        @if ($payLater !== null)
            <x-k.field :label="translate('minimum_amount')" :for="$agreementId . '-minimum'" required>
                <input type="number" class="form-control" id="{{ $agreementId }}-minimum" name="minimum_amount" min="0" step="any" required>
            </x-k.field>
            <x-k.field :label="translate('maximum_amount')" :for="$agreementId . '-maximum'" required>
                <input type="number" class="form-control" id="{{ $agreementId }}-maximum" name="maximum_amount" min="0" step="any" required>
            </x-k.field>
        @endif
        <div class="k-account-file__do">
            <x-k.step-up :id="$agreementId" action="credential_change" class="k-account-file__sure" />
            <button type="submit" class="k-btn k-btn--secondary">{{ translate('record_what_was_confirmed') }}</button>
        </div>
    </form>
</x-k.part>
