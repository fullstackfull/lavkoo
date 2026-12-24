{{-- What the provider confirmed for this account (D2-05, D2-09): the currencies on record, a button that takes one off it, and the form that records one.
     The amounts are asked of a pay-later provider alone, because that is the one method the checkout offers by the amount of the order. --}}
@php($payLater = $account['pay_later'])
@php($formId = 'gateway-account-agreement-' . $account['id'])
<hr>
<h4 class="mb-1">{{ translate('what_the_provider_confirmed_for_this_account') }}</h4>
<p class="fs-12">{{ translate('record_only_what_the_provider_confirmed_in_writing_and_once_a_currency_is_on_record_the_account_takes_no_other') }}</p>

@if ($payLater !== null)
    <p class="fs-12 mb-1">
        <strong>{{ translate('offered_at_the_checkout_of_this_country') }}:</strong>
        <span class="{{ $payLater['refusal'] === null ? 'text-success' : 'text-danger' }}">
            {{ match ($payLater['refusal']) {
                null => translate('yes_for_orders_within_the_recorded_amounts'),
                \App\Services\Payments\Bnpl\BnplEligibility::NOT_SWITCHED_ON => translate('no_because_paying_later_is_switched_off_on_the_server'),
                \App\Services\Payments\Bnpl\BnplAccountCard::OF_THE_OTHER_MODE => translate('no_because_the_server_takes_pay_later_payments_in_the_other_mode'),
                \App\Services\Payments\Bnpl\BnplEligibility::NO_ACCOUNT => translate('no_because_this_account_is_switched_off'),
                \App\Services\Payments\Bnpl\BnplEligibility::NO_ADAPTER => translate('no_because_this_platform_does_not_speak_to_the_provider_yet'),
                \App\Services\Payments\Bnpl\BnplEligibility::DECIMALS_NOT_VERIFIED => translate('no_because_nobody_has_verified_this_gateway_for_a_currency_of_three_decimals'),
                default => translate('no_because_what_the_provider_confirmed_in_the_currency_of_this_country_is_not_on_record'),
            } }}
        </span>
    </p>
    <p class="fs-12 mb-1 text-break">{{ translate('address_the_provider_sends_its_notifications_to') }}: {{ $payLater['notified_at'] }}</p>
    @if ($payLater['secret_travels_in'] !== null)
        <p class="fs-12">{{ translate('header_the_provider_sends_the_webhook_secret_in') }}: <code>{{ $payLater['secret_travels_in'] }}</code></p>
    @endif
@endif

@foreach ($account['agreed'] as $currency => $agreed)
    <div class="d-flex justify-content-between align-items-start gap-3 mb-2">
        <div class="fs-12">
            <strong>{{ $currency }}</strong>
            @if ($agreed['minimum'] !== null)
                <span dir="ltr">({{ $agreed['minimum'] }} – {{ $agreed['maximum'] }})</span>
            @endif
            <div>{{ translate('confirmed_by') }}: {{ $agreed['confirmed_by'] }}, <span dir="ltr">{{ $agreed['confirmed_on'] }}</span></div>
            @if ($agreed['reference'] !== null)
                <div>{{ translate('reference') }}: {{ $agreed['reference'] }}</div>
            @endif
        </div>
        <form action="{{ route('admin.third-party.payment-method.accounts.agreement', ['account' => $account['id']]) }}" method="post">
            @csrf
            @method('PUT')
            <input type="hidden" name="status" value="0">
            <input type="hidden" name="currency" value="{{ $currency }}">
            <x-k.step-up :id="$formId . '-' . $currency" action="credential_change" />
            <button type="submit" class="btn btn-outline-danger btn-sm">{{ translate('remove') }}</button>
        </form>
    </div>
@endforeach

<form action="{{ route('admin.third-party.payment-method.accounts.agreement', ['account' => $account['id']]) }}" method="post">
    @csrf
    @method('PUT')
    <input type="hidden" name="status" value="1">
    <div class="row g-3">
        <div class="col-sm-4">
            <label class="form-label" for="{{ $formId }}-currency">{{ translate('Currency') }}</label>
            <select class="form-control" id="{{ $formId }}-currency" name="currency" required>
                @foreach ($account['currencies'] as $currency)
                    <option value="{{ $currency }}">{{ $currency }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-4">
            <label class="form-label" for="{{ $formId }}-confirmed-by">{{ translate('confirmed_by') }}</label>
            <input type="text" class="form-control" id="{{ $formId }}-confirmed-by" name="confirmed_by" maxlength="191" required>
        </div>
        <div class="col-sm-4">
            <label class="form-label" for="{{ $formId }}-confirmed-on">{{ translate('confirmed_on') }}</label>
            <input type="date" class="form-control" id="{{ $formId }}-confirmed-on" name="confirmed_on" max="{{ now()->toDateString() }}" required>
        </div>
        @if ($payLater !== null)
            <div class="col-sm-4">
                <label class="form-label" for="{{ $formId }}-minimum">{{ translate('minimum_amount') }}</label>
                <input type="number" class="form-control" id="{{ $formId }}-minimum" name="minimum_amount" min="0" step="any" required>
            </div>
            <div class="col-sm-4">
                <label class="form-label" for="{{ $formId }}-maximum">{{ translate('maximum_amount') }}</label>
                <input type="number" class="form-control" id="{{ $formId }}-maximum" name="maximum_amount" min="0" step="any" required>
            </div>
        @endif
        <div class="col-sm-4">
            <label class="form-label" for="{{ $formId }}-reference">{{ translate('reference') }}</label>
            <input type="text" class="form-control" id="{{ $formId }}-reference" name="reference" maxlength="191">
        </div>
    </div>
    <div class="mt-3">
        <x-k.step-up :id="$formId" action="credential_change" />
        <button type="submit" class="btn btn-outline-primary">{{ translate('save') }}</button>
    </div>
</form>
