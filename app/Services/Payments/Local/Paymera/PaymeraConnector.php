<?php

namespace App\Services\Payments\Local\Paymera;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\KnowsWhatItsTerminalTakes;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Local\ProviderReply;
use App\Services\Payments\Local\TheSameAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;

/**
 * Paymera, through one terminal (docs/payments/local-gateways.md).
 *
 * It is told a terminal and a whole figure, and neither a currency nor a unit. So the account has to say that its terminal takes Syrian pounds, that it
 * counts whole ones, and what proved it; without all three nothing is sent. An amount that is not whole pounds has no figure here and is refused.
 *
 * No description of Paymera's by Paymera was found. What is sent and read is what the integration that stood before sends and reads.
 */
final class PaymeraConnector implements PaymentConnector, KnowsWhatItsTerminalTakes
{
    public const KEY = 'paymera';

    public const CURRENCY = 'SYP';

    /** What the account writes for a terminal that reads 1500 as one thousand five hundred pounds. */
    public const WHOLE_UNITS = 'whole';

    private const TEST_HOST = 'https://egate-t.paymera.cc';

    private const LIVE_HOST = 'https://egate.paymera.cc';

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'paymera',
            standing: GatewayStanding::CONNECTED,
            capabilities: [PaymentCapability::START, PaymentCapability::READ_STATE, PaymentCapability::SEVERAL_ACCOUNTS],
            methods: [PaymentMethodKind::HOSTED_PAGE, PaymentMethodKind::CARD],
            fields: [
                new CredentialField(name: 'terminal_id', words: 'paymera_terminal_number', isSecret: false, help: 'paymera_gives_it_with_the_contract'),
                new CredentialField(name: 'token', words: 'paymera_token', help: 'paymera_gives_it_with_the_contract'),
                new CredentialField(name: 'username', words: 'paymera_user_name', isSecret: false, isRequired: false, help: 'paymera_user_name_where_there_is_no_secret_key'),
                new CredentialField(name: 'secret_key', words: 'secret_key', isRequired: false, help: 'paymera_secret_key_only_where_paymera_gave_one'),
                new CredentialField(name: 'platform', words: 'paymera_platform_name', isSecret: false, isRequired: false, help: 'paymera_platform_name_goes_with_the_secret_key'),
                new CredentialField(name: 'terminal_currency', words: 'the_currency_this_terminal_takes', isSecret: false, help: 'paymera_terminal_currency_must_be_syp'),
                new CredentialField(name: 'terminal_unit', words: 'paymera_terminal_unit', isSecret: false, help: 'paymera_terminal_unit_is_whole_when_a_test_payment_showed_it'),
                new CredentialField(name: 'unit_proof', words: 'paymera_unit_proof', isSecret: false, help: 'paymera_unit_proof_is_the_number_of_that_test_payment'),
            ],
            currencies: [self::CURRENCY => ['places' => 0, 'step' => 1]],
            referenceScope: 'merchant',
            limit: 'paymera_takes_whole_syrian_pounds_only_and_gives_nothing_back_by_itself',
            namesNoCurrency: true,
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        return strtoupper($currency) === self::CURRENCY
            ? ExactAmount::of(amount: $amount, currency: $currency, places: 0)
            : throw new AmountNotExact(amount: $amount, currency: $currency);
    }

    /** Paymera cannot be asked under our own reference, so an answer that is lost here stays unknown and a person looks for it by the attempt in its notes. */
    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        if (!in_array($attempt->state, [PaymentState::CREATED, PaymentState::SENT], true) || $attempt->providerReference !== null) {
            return $this->read(account: $account, attempt: $attempt);
        }

        $refusal = TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? $this->gapIn(account: $account);

        if ($refusal !== null) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_' . $refusal);
        }

        try {
            $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        } catch (AmountNotExact) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_amount_not_exact');
        }

        if ($amount->units < 1 || !in_array($attempt->route->units, [null, $amount->units], true)) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_amount');
        }

        $reply = ProviderReply::to(fn (PendingRequest $http): Response => $http
            ->withHeaders($this->headersOf(account: $account))
            ->post($this->hostOf(account: $account) . '/api/create-payment', [
                'lang' => LanguageOfAFolder::isArabic(app()->getLocale()) ? 'ar' : 'en',
                'terminalId' => (string) $account->secret('terminal_id'),
                'amount' => $amount->units,
                'callbackURL' => $returnTo,
                // Paymera signs nothing, so what it calls here is only a reason to ask it, exactly as a browser that came back is.
                'triggerURL' => $returnTo,
                'notes' => 'Payment ' . $attempt->id,
            ]));
        $reference = $reply->text('Data.paymentId');
        $page = $reply->text('Data.url');

        return match (true) {
            $reply->isTurnedDown() || ($reply->isGood() && !in_array($reply->text('ErrorCode'), ['', '0'], true)) => new ProviderAnswer(state: PaymentState::FAILED, said: $this->refusalIn(reply: $reply, call: 'create')),
            !$reply->isGood() || $reply->text('ErrorCode') !== '0' => new ProviderAnswer(state: PaymentState::UNKNOWN, said: $reply->said('create')),
            // Without its number the payment could never be asked about, so nobody is sent to pay it.
            $reference === '' || !str_starts_with($page, 'https://') => new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $reference ?: null, said: 'create_not_readable'),
            default => new ProviderAnswer(state: PaymentState::WAITING, reference: $reference, ourReference: $attempt->id, redirectTo: $page),
        };
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $reference = (string) $attempt->providerReference;
        $obstacle = TheSameAccount::differenceBetween(account: $account, attempt: $attempt)
            ?? ($reference === '' ? 'no_reference' : null)
            ?? ($this->canBeAsked(account: $account) ? null : 'keys_missing');

        if ($obstacle !== null) {
            return new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $attempt->providerReference, said: $obstacle);
        }

        $reply = ProviderReply::to(fn (PendingRequest $http): Response => $http
            ->withHeaders($this->headersOf(account: $account))
            ->get($this->hostOf(account: $account) . '/api/get-payment-status/' . rawurlencode($reference)));

        if (!$reply->isGood() || $reply->text('ErrorCode') !== '0') {
            return new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $reference, said: $reply->isGood() ? $this->refusalIn(reply: $reply, call: 'status') : $reply->said('status'));
        }

        $state = match ($reply->text('Data.status')) {
            'A' => PaymentState::COLLECTED,
            'P' => PaymentState::WAITING,
            'F' => PaymentState::FAILED,
            'C' => PaymentState::CANCELLED,
            default => PaymentState::UNKNOWN,
        };
        $doubt = $state === PaymentState::COLLECTED ? $this->whatIsInDoubt(reply: $reply, account: $account, attempt: $attempt) : null;

        return new ProviderAnswer(
            state: $doubt === null ? $state : PaymentState::IN_REVIEW,
            // The number it was asked by, always: the bank's own may come later than the acceptance, and one payment must not get two names.
            reference: $reference,
            units: $reply->whole('Data.amount'),
            // No currency is known to be in its answer, so none is given: the engine then leaves the money to a person (docs/payments/local-gateways.md).
            externalMerchant: $reply->text('Data.terminalId') ?: null,
            ourReference: $attempt->id,
            said: $doubt,
            keep: array_filter(['paymera_rrn' => $reply->text('Data.rrn')]),
        );
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->read(account: $account, attempt: $attempt);
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::BY_HAND, said: 'no_way_to_give_back_is_known');
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::BY_HAND, reference: $refundReference, said: 'no_way_to_give_back_is_known');
    }

    /** Paymera signs nothing it sends. */
    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        return false;
    }

    public function noticeOf(Request $notification): ?Notice
    {
        return null;
    }

    /** No question is known that would prove the keys without making a payment, so only the shape is looked at and that is said. */
    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = $this->gapIn(account: $account);

        return new ConnectionCheck(
            asked: false,
            passed: $gap === null,
            words: $gap === null ? 'paymera_check_fields_are_complete_paymera_was_not_asked' : 'paymera_check_' . $gap,
            externalMerchant: $account->secret('terminal_id'),
        );
    }

    /** Why nothing may be sent through this terminal yet. */
    private function gapIn(AccountInUse $account): ?string
    {
        return $this->canBeAsked(account: $account) ? $this->whatItsTerminalLacks(account: $account) : 'keys_missing';
    }

    public function isItsTerminalRecorded(AccountInUse $account): bool
    {
        return $this->whatItsTerminalLacks(account: $account) === null;
    }

    private function whatItsTerminalLacks(AccountInUse $account): ?string
    {
        return match (true) {
            strtoupper(trim((string) $account->secret('terminal_currency'))) !== self::CURRENCY => 'terminal_currency_not_recorded_as_syp',
            trim((string) $account->secret('terminal_unit')) !== self::WHOLE_UNITS, trim((string) $account->secret('unit_proof')) === '' => 'terminal_unit_not_proven',
            default => null,
        };
    }

    private function canBeAsked(AccountInUse $account): bool
    {
        return ($account->secret('terminal_id') ?? '') !== '' && ($account->secret('token') ?? '') !== ''
            && (($account->secret('secret_key') ?? '') !== '' || ($account->secret('username') ?? '') !== '');
    }

    private function whatIsInDoubt(ProviderReply $reply, AccountInUse $account, Attempt $attempt): ?string
    {
        $terminal = $reply->text('Data.terminalId');
        $stated = $reply->field('Data.amount');

        return match (true) {
            $terminal !== '' && $terminal !== $account->secret('terminal_id') => 'accepted_at_another_terminal',
            $stated !== null && $reply->whole('Data.amount') !== $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency)->units => 'accepted_at_another_figure',
            $stated === null && $reply->text('Data.rrn') === '' => 'accepted_without_a_proof',
            default => null,
        };
    }

    /** @return array<string, string> a shop with a secret key signs in with it, one without with its user name */
    private function headersOf(AccountInUse $account): array
    {
        $token = (string) $account->secret('token');
        $secretKey = (string) $account->secret('secret_key');

        return $secretKey === ''
            ? ['Authorization' => 'Basic ' . base64_encode($account->secret('username') . ':' . $token)]
            : array_filter(['username' => $token, 'Authorization' => 'Bearer ' . $token, 'X-Secret-Key' => $secretKey, 'X-Platform' => (string) $account->secret('platform')]);
    }

    private function hostOf(AccountInUse $account): string
    {
        return $account->isTest() ? self::TEST_HOST : self::LIVE_HOST;
    }

    private function refusalIn(ProviderReply $reply, string $call): string
    {
        return $reply->said($call) . '_code_' . (preg_replace('/\W+/', '', $reply->text('ErrorCode')) ?: 'none');
    }
}
