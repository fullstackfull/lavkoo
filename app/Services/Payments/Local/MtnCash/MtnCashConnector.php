<?php

namespace App\Services\Payments\Local\MtnCash;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Payments\AddressOfAProvider;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\CountsAsItsAccount;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\StandsAtHostsOfItsProvider;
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
use Illuminate\Http\Request;

/**
 * MTN Cash, through one terminal (docs/payments/local-gateways.md): an invoice, a code sent to the wallet's phone, and the invoice again.
 *
 * Making the invoice is `start`. The phone and the code are two steps of our own page ({@see MtnCashPhoneStep}). Whatever those steps answer, only the
 * invoice says whether it was paid.
 *
 * How many of its smallest coins make a pound is what MTN answered when the terminal was activated (`Currency.Fractional`). It is written on the account
 * and never supposed. A figure is counted in the coins of its terminal, in what the engine keeps of an attempt as in what the invoice answers, and a
 * terminal without a coin for an amount is not offered for it.
 */
final class MtnCashConnector implements PaymentConnector, CountsAsItsAccount, StandsAtHostsOfItsProvider
{
    public const KEY = 'mtn_cash';

    public const CURRENCY = 'SYP';

    public const KEPT_RETURN = 'mtn_return';

    /** What the invoice was asked at, in the terminal's coins, so that a terminal set up anew changes nothing about it. */
    private const KEPT_COINS = 'mtn_coins';

    private const PLACES = 2;

    /** MTN closes an invoice nobody paid after this many minutes. */
    private const MINUTES = 15;

    /** How many decimals a terminal counts, by how many of its coins make a pound. */
    private const DECIMALS = ['1' => 0, '10' => 1, '100' => 2, '1000' => 3];

    private const STATES = [
        0 => PaymentState::CANCELLED,
        1 => PaymentState::WAITING,
        5 => PaymentState::WAITING,
        8 => PaymentState::FAILED,
        9 => PaymentState::COLLECTED,
    ];

    /** The number MTN is asked about when only the connection is looked at. No invoice of this shop has it. */
    private const NOBODYS_INVOICE = 999_999_999_999;

    public function __construct(private readonly MtnCashClient $mtn)
    {
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'mtn_cash',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::FIND_BY_OUR_REFERENCE,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::MOBILE_WALLET],
            fields: [
                new CredentialField(name: 'terminal_id', words: 'mtn_terminal_number', isSecret: false, help: 'mtn_gives_it_with_the_contract'),
                new CredentialField(name: 'serial', words: 'mtn_terminal_serial', isSecret: false, isRequired: false, help: 'mtn_gives_it_with_the_contract'),
                new CredentialField(name: 'api_url', words: 'mtn_address_of_the_service', isSecret: false, help: 'mtn_gives_one_address_for_trying_and_one_for_real'),
                new CredentialField(name: 'private_key', words: 'mtn_private_key', help: 'mtn_private_key_is_the_one_the_terminal_was_activated_with'),
                new CredentialField(name: 'currency_fractional', words: 'mtn_coins_in_one_pound', isSecret: false, help: 'mtn_coins_in_one_pound_is_currency_fractional_in_the_answer_to_the_activation'),
            ],
            currencies: [self::CURRENCY => ['places' => self::PLACES, 'step' => 1]],
            referenceScope: 'merchant',
            limit: 'mtn_cash_asks_for_a_code_by_sms_and_gives_nothing_back_by_itself',
            namesNoCurrency: true,
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        return strtoupper($currency) === self::CURRENCY
            ? ExactAmount::of(amount: $amount, currency: $currency, places: self::PLACES)
            : throw new AmountNotExact(amount: $amount, currency: $currency);
    }

    public function amountFor(AccountInUse $account, string $amount, string $currency): ExactAmount
    {
        $this->amount(amount: $amount, currency: $currency);
        $decimals = self::DECIMALS[(string) $account->secret('currency_fractional')] ?? throw new AmountNotExact(amount: $amount, currency: $currency);

        return ExactAmount::of(amount: $amount, currency: $currency, places: $decimals);
    }

    /** The invoice is looked for before it is made, also the first time: two presses of one button come here with the same attempt. */
    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        $refusal = TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? $this->gapIn(account: $account);

        if ($refusal !== null) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_' . $refusal);
        }

        try {
            $coins = $this->coinsAskedFor(account: $account, attempt: $attempt);
        } catch (AmountNotExact) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_amount_not_exact');
        }

        if ($coins < 1) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_amount');
        }

        $number = MtnCashInvoice::numberOf(attempt: $attempt);
        $standing = $this->mtn->invoice(account: $account, number: $number);

        if ($standing === null || $standing->status === null || (!$standing->isGood() && !$standing->isTurnedDown())) {
            return new ProviderAnswer(state: PaymentState::UNKNOWN, reference: (string) $number, said: 'mtn_did_not_answer');
        }

        if (!$this->isAnInvoice(said: $standing)) {
            $made = $this->mtn->ask(account: $account, name: 'pos_web/invoice/create', body: ['Amount' => $coins, 'Invoice' => $number, 'TTL' => self::MINUTES]);

            if ($made?->isGood() !== true || !in_array($made->text('Errno'), ['', '0'], true)) {
                // Refused, or its answer lost: the other press may have made it in the meantime, so it is looked for once more.
                $standing = $this->mtn->invoice(account: $account, number: $number);

                if ($standing?->isGood() !== true || !$this->isAnInvoice(said: $standing)) {
                    $isRefused = $made !== null && $made->status !== null && $standing?->status !== null && ($made->isGood() || $made->isTurnedDown());

                    return new ProviderAnswer(
                        state: $isRefused ? PaymentState::FAILED : PaymentState::UNKNOWN,
                        reference: $isRefused ? null : (string) $number,
                        said: $isRefused ? self::errnoIn(said: $made) : 'mtn_did_not_answer',
                    );
                }
            } else {
                $standing = null;
            }
        }

        $answer = $standing === null
            ? new ProviderAnswer(state: PaymentState::WAITING, reference: (string) $number, ourReference: $attempt->id)
            : $this->judged(said: $standing, account: $account, attempt: $attempt);

        // Paid before anybody was sent to pay it: the number was somebody else's.
        if ($answer->state === PaymentState::COLLECTED && in_array($attempt->state, [PaymentState::CREATED, PaymentState::SENT], true)) {
            return new ProviderAnswer(state: PaymentState::IN_REVIEW, reference: $answer->reference, said: 'invoice_was_paid_before_it_was_shown');
        }

        return $answer->state !== PaymentState::WAITING ? $answer : new ProviderAnswer(
            state: PaymentState::WAITING,
            reference: (string) $number,
            ourReference: $attempt->id,
            redirectTo: route('mtn-cash.code', ['payment' => $attempt->paymentRequestId]),
            keep: [self::KEPT_RETURN => $returnTo, self::KEPT_COINS => $coins],
        );
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $number = (string) MtnCashInvoice::numberOf(attempt: $attempt);
        $obstacle = TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? $this->whyItCannotBeAsked(account: $account);

        if ($obstacle !== null) {
            return new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $attempt->providerReference, said: $obstacle);
        }

        $said = $this->mtn->invoice(account: $account, number: (int) $number);

        return $said?->isGood() === true && $this->isAnInvoice(said: $said)
            ? $this->judged(said: $said, account: $account, attempt: $attempt)
            : new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $number, said: $said?->isGood() === true ? self::errnoIn(said: $said) : 'mtn_did_not_answer');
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

    /** MTN Cash calls nobody back. */
    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        return false;
    }

    public function noticeOf(Request $notification): ?Notice
    {
        return null;
    }

    /** Asks about an invoice nobody has. An answer in MTN's own words proves the address, the terminal and the key together, and makes nothing. */
    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = $this->gapIn(account: $account);

        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'mtn_check_' . $gap);
        }

        $said = $this->mtn->invoice(account: $account, number: self::NOBODYS_INVOICE);

        return new ConnectionCheck(
            asked: true,
            passed: false,
            words: $said?->text('Errno') ? 'mtn_check_answered_a_first_payment_must_prove_the_rest' : 'mtn_check_no_answer',
            externalMerchant: $account->secret('terminal_id'),
        );
    }

    public function isAtItsProvider(AccountInUse $account): bool
    {
        return AddressOfAProvider::isOneOf(address: (string) $account->secret('api_url'), hosts: config('mtn_cash.hosts'));
    }

    private function gapIn(AccountInUse $account): ?string
    {
        return $this->whyItCannotBeAsked(account: $account)
            ?? (array_key_exists((string) $account->secret('currency_fractional'), self::DECIMALS) ? null : 'coins_not_recorded');
    }

    private function whyItCannotBeAsked(AccountInUse $account): ?string
    {
        return match (true) {
            ($account->secret('terminal_id') ?? '') === '', openssl_pkey_get_private((string) $account->secret('private_key')) === false => 'keys_missing',
            !$this->isAtItsProvider(account: $account) => config('mtn_cash.hosts') === [] ? 'address_of_the_contract_missing' : 'address_is_not_theirs',
            default => null,
        };
    }

    /** @throws AmountNotExact where the terminal has no coin small enough */
    private function coinsAskedFor(AccountInUse $account, Attempt $attempt): int
    {
        $kept = $attempt->kept[self::KEPT_COINS] ?? null;

        return $kept !== null
            ? (int) $kept
            : $this->amountFor(account: $account, amount: $attempt->route->amount, currency: $attempt->route->currency)->units;
    }

    /** Null, which equals no figure, where neither the attempt nor the account says how the terminal counted. */
    private function coinsToCompare(AccountInUse $account, Attempt $attempt): ?int
    {
        return isset($attempt->kept[self::KEPT_COINS]) || $this->gapIn(account: $account) === null
            ? $this->coinsAskedFor(account: $account, attempt: $attempt)
            : null;
    }

    private function isAnInvoice(ProviderReply $said): bool
    {
        return $said->isGood() && in_array($said->text('Errno'), ['', '0'], true) && $said->whole('Status') !== null;
    }

    private function judged(ProviderReply $said, AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $number = (string) MtnCashInvoice::numberOf(attempt: $attempt);
        $state = self::STATES[$said->whole('Status')] ?? PaymentState::UNKNOWN;
        $statedNumber = $said->text('Invoice');
        $isStated = $said->field('Amount') !== null;

        $doubt = match (true) {
            $statedNumber !== '' && $statedNumber !== $number => 'answer_about_another_invoice',
            $isStated && $said->whole('Amount') !== $this->coinsToCompare(account: $account, attempt: $attempt) => 'invoice_at_another_figure',
            default => null,
        };

        return new ProviderAnswer(
            state: $doubt === null ? $state : PaymentState::IN_REVIEW,
            reference: $number,
            units: $doubt === null ? $said->whole('Amount') : null,
            // No currency is known to be in its answer, so none is given: the engine then leaves the money to a person (docs/payments/local-gateways.md).
            ourReference: $attempt->id,
            said: $doubt,
            keep: array_filter(['mtn_transaction' => $said->text('Transaction')]),
        );
    }

    private static function errnoIn(ProviderReply $said): string
    {
        return 'mtn_errno_' . (preg_replace('/\D+/', '', $said->text('Errno')) ?: 'none');
    }
}
