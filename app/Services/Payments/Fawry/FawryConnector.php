<?php

namespace App\Services\Payments\Fawry;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Contracts\EndsWhatWaits;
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
use Illuminate\Http\Request;
use RuntimeException;

/**
 * FawryPay in Egypt (docs/payments/fawrypay.md): a number paid at an outlet, a wallet by its picture, the app myFawry, and cards and lenders on a page of
 * Fawry that is opened with one way alone.
 *
 * Nothing Fawry answers when something is made settles anything, whatever state it writes there. The state is asked for under our own reference, and a
 * notification says only when to ask.
 */
final class FawryConnector implements EndsWhatWaits, PaymentConnector
{
    public const KEY = 'fawrypay';

    public const CURRENCY = 'EGP';

    public const PLACES = 2;

    private const DONE = 200;

    private const NOT_FOUND = 9938;

    /** Codes with which Fawry says that it read the request and did not act on it. */
    private const REFUSALS = [9901, 9935, 9938, 9946, 9954, 21004, 21010];

    private const STATES = [
        'NEW' => PaymentState::WAITING,
        'UNPAID' => PaymentState::WAITING,
        'PAID' => PaymentState::COLLECTED,
        'AUTHORIZED' => PaymentState::AUTHORISED,
        'CANCELED' => PaymentState::CANCELLED,
        'CANCELLED' => PaymentState::CANCELLED,
        'EXPIRED' => PaymentState::EXPIRED,
        'FAILED' => PaymentState::FAILED,
    ];

    /** The number of an order on a page of Fawry that took no money yet: good for cancelling it, and never the reference of the payment. */
    private const OPEN_ON_ITS_PAGE = 'fawry_open_on_its_page';

    private const GIVEN_BACK = ['REFUNDED', 'PARTIAL_REFUNDED'];

    public function __construct(private readonly FawryClient $fawry, private readonly FawryCharge $charges)
    {
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'fawrypay',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::FIND_BY_OUR_REFERENCE,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::REFUND,
                PaymentCapability::PARTIAL_REFUND,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            methods: [PaymentMethodKind::PAY_CODE, PaymentMethodKind::MOBILE_WALLET, PaymentMethodKind::PROVIDER_APP, PaymentMethodKind::CARD, PaymentMethodKind::PAY_LATER],
            fields: [
                new CredentialField(name: 'merchant_code', words: 'fawry_merchant_code', isSecret: false, help: 'fawry_gives_it_when_the_account_is_set_up'),
                new CredentialField(name: 'secure_key', words: 'fawry_secure_key', help: 'fawry_secure_key_signs_every_request_and_notification'),
                new CredentialField(name: 'number_valid_minutes', words: 'fawry_minutes_a_number_can_be_paid', isSecret: false, isRequired: false, help: 'fawry_a_number_never_lives_longer_than_the_goods_are_kept'),
            ],
            currencies: [self::CURRENCY => ['places' => self::PLACES, 'step' => 1]],
            referenceScope: 'merchant',
            tellsOurReference: true,
            documentation: 'https://developers.fawrystaging.com',
            limit: 'fawry_page_of_cards_cannot_be_narrowed_to_one_bank_or_network',
            // No page of Fawry says that money of a lender goes back through it.
            givesNothingBack: [PaymentMethodKind::PAY_LATER->value],
            // "The transaction currency: EGP" ("E-Wallet Payments", read 1 January 2027); every example of the other ways writes EGP as well. To be confirmed
            // with the contract, as docs/payments/fawrypay.md says.
            onlyCurrency: self::CURRENCY,
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        return strtoupper($currency) === self::CURRENCY
            ? ExactAmount::of(amount: $amount, currency: $currency, places: self::PLACES)
            : throw new AmountNotExact(amount: $amount, currency: $currency);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        // A second press, or a try after an answer was lost: what was made is looked for and no second number is asked for.
        if (!in_array($attempt->state, [PaymentState::CREATED, PaymentState::SENT], true) || $attempt->providerReference !== null) {
            return $this->read(account: $account, attempt: $attempt);
        }
        $way = FawryWay::of(way: $attempt->route->way);
        $refusal = TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? self::gapIn(account: $account) ?? ($way === null ? 'way_not_carried' : null);
        if ($refusal !== null) {
            return self::notSent($refusal);
        }
        try {
            $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        } catch (AmountNotExact) {
            return self::notSent('amount_not_exact');
        }
        if ($amount->units < 1 || !in_array($attempt->route->units, [null, $amount->units], true)) {
            return self::notSent('amount');
        }
        $purchase = $this->charges->purchaseOf(attempt: $attempt, amount: $amount);
        if (is_string($purchase)) {
            return self::notSent($purchase);
        }
        $end = $this->charges->endOf(account: $account, attempt: $attempt);
        if ($end?->isPast()) {
            return self::notSent('goods_no_longer_held');
        }

        // Kept also where the answer is lost: what is found later is shown as what was asked for.
        $asked = array_filter([FawryShown::END => $end?->getTimestampMs()]);

        if ($way->isPaidOnItsPage()) {
            [$reply, $page] = $this->fawry->page(account: $account, charge: $this->charges->paidOnItsPage($account, $attempt, $way, $purchase, $end, returnTo: $returnTo, notifyAt: $notifyAt));

            return $page === null ? self::notMade(reply: $reply)->keeping($asked) : new ProviderAnswer(
                state: PaymentState::WAITING,
                ourReference: $attempt->id,
                redirectTo: $page,
                keep: $asked,
            );
        }
        if ($attempt->paysFrom !== null && ($way !== FawryWay::WALLET || FawryCharge::mobileOf(phone: $attempt->paysFrom->address) === null)) {
            return self::notSent($way === FawryWay::WALLET ? 'wallet_number_not_egyptian' : 'no_request_by_this_way');
        }
        $reply = $this->fawry->charge(account: $account, way: $way, charge: $this->charges->askedByTheServer($account, $attempt, $way, $purchase, $end, notifyAt: $notifyAt));
        $answer = self::madeBy(reply: $reply, attempt: $attempt)->keeping($asked);

        if ($answer->reference === null) {
            return $answer;
        }
        // What is shown is kept once, so an end only Fawry knows is asked for before.
        $shown = ($way === FawryWay::NUMBER && $end === null ? $this->read(account: $account, attempt: $attempt)->shown : null)
            ?? FawryShown::of(said: $reply, way: $way, attempt: $attempt, endsAtMs: $end?->getTimestampMs());

        return new ProviderAnswer(...[...get_object_vars($answer), 'shown' => $shown]);
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $obstacle = TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? self::gapIn(account: $account);
        if ($obstacle !== null) {
            return self::notKnown($obstacle);
        }
        $reply = $this->fawry->status(account: $account, reference: FawryReference::of(attemptId: $attempt->id));

        return $reply->text('orderStatus') === ''
            ? self::notKnown(self::saidBy(reply: $reply, call: 'status'))
            : self::judged(said: $reply, attempt: $attempt);
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->read(account: $account, attempt: $attempt);
    }

    /**
     * A number nobody paid is cancelled and money a bank only holds is let go of: two calls of Fawry, and giving money back is a third that is never made
     * here. Whatever it answers, the state is asked for afterwards and is the answer, because a number may be paid in the moment it is cancelled.
     */
    public function end(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $before = $this->stateOrThrow(account: $account, attempt: $attempt);
        $number = $before->reference ?? $attempt->providerReference ?? $before->keep[self::OPEN_ON_ITS_PAGE] ?? null;

        if ($before->state === PaymentState::AUTHORISED) {
            $this->fawry->voidAuthorisation(account: $account, reference: FawryReference::of(attemptId: $attempt->id));
        } elseif ($before->state === PaymentState::WAITING && $number !== null) {
            $this->fawry->cancelUnpaid(account: $account, number: $number, language: FawryCharge::language());
        } else {
            return $before;
        }

        return $this->stateOrThrow(account: $account, attempt: $attempt);
    }

    private function stateOrThrow(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $answer = $this->read(account: $account, attempt: $attempt);

        return $answer->state === PaymentState::UNKNOWN ? throw new RuntimeException('fawry: ' . $answer->said) : $answer;
    }

    /**
     * Fawry takes no idempotency key for this and names no single refund in its answers, so a call whose answer was lost is `UNKNOWN`, is not sent again
     * and is left to a person. Nothing written by Fawry says that money of a lender can be given back this way, so that is not tried.
     */
    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $refusal = match (true) {
            TheSameAccount::differenceBetween(account: $account, attempt: $attempt) !== null => TheSameAccount::differenceBetween(account: $account, attempt: $attempt),
            self::gapIn(account: $account) !== null => self::gapIn(account: $account),
            FawryReference::numberIn(said: (string) $attempt->providerReference) === null => 'no_number',
            FawryWay::of(way: $attempt->route->way)?->isALoan() !== false => 'refund_of_a_loan_needs_the_contract',
            $amount->currency !== self::CURRENCY => 'another_currency',
            $amount->units < 1 || $amount->units > $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency)->units => 'amount',
            default => null,
        };
        if ($refusal !== null) {
            return new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $refusal);
        }
        $reply = $this->fawry->refund(account: $account, number: $attempt->providerReference, amount: FawryCharge::text(units: $amount->units));

        return new RefundAnswer(
            state: match (true) {
                $reply->isGood() && self::codeIn(reply: $reply) === self::DONE => RefundState::GIVEN_BACK,
                self::isRefused(reply: $reply) => RefundState::REFUSED,
                default => RefundState::UNKNOWN,
            },
            said: self::saidBy(reply: $reply, call: 'refund'),
        );
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        return new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: 'fawry_names_no_single_refund');
    }

    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        return FawrySignature::holds(notification: self::toldBy(notification: $notification), secureKey: $account->secret('secure_key'));
    }

    public function noticeOf(Request $notification): ?Notice
    {
        $said = self::toldBy(notification: $notification);
        $signed = FawrySignature::signedTextOf(notification: $said);
        if ($signed === null) {
            return null;
        }
        $ours = FawryReference::attemptIn(reference: $said->text('merchantRefNumber'));

        return new Notice(
            event: strtolower($said->text('orderStatus')),
            eventId: hash('sha256', $signed),
            // Under our reference the attempt is found and then asked about; a payment another system made with this account is found under neither.
            providerReference: $ours === null ? FawryReference::numberIn(said: $said->text('fawryRefNumber')) : null,
            ourReference: $ours,
        );
    }

    /** Asks about a payment nobody has. That Fawry did not find it is the good answer: it read the merchant code and the signature, and nothing was made. */
    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = self::gapIn(account: $account);
        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'fawry_check_' . $gap);
        }
        $reply = $this->fawry->status(account: $account, reference: FawryReference::NOBODYS);
        $code = self::codeIn(reply: $reply);

        return new ConnectionCheck(
            asked: true,
            passed: $code === self::NOT_FOUND,
            words: match (true) {
                $code === self::NOT_FOUND => 'fawry_check_passed_ways_are_proven_by_the_first_payment',
                self::isRefused(reply: $reply) => 'fawry_check_keys_refused',
                default => 'fawry_check_no_answer',
            },
            externalMerchant: $code === self::NOT_FOUND ? $account->secret('merchant_code') : null,
        );
    }

    private static function madeBy(ProviderReply $reply, Attempt $attempt): ProviderAnswer
    {
        $number = FawryReference::numberIn(said: $reply->text('referenceNumber'));
        if (self::codeIn(reply: $reply) !== self::DONE || $number === null) {
            return self::notMade(reply: $reply);
        }
        $ours = FawryReference::attemptIn(reference: $reply->text('merchantRefNumber'));

        return $ours === $attempt->id
            ? new ProviderAnswer(state: PaymentState::WAITING, reference: $number, units: self::unitsIn(said: $reply), ourReference: $ours)
            : self::notKnown('answer_about_another_payment');
    }

    private static function judged(ProviderReply $said, Attempt $attempt): ProviderAnswer
    {
        $reference = $said->text('merchantRefNumber');
        // The short answer on the page of myFawry names no reference. What it says of money then waits for a person, because it names no amount either.
        if ($reference !== '' && FawryReference::attemptIn(reference: $reference) !== $attempt->id) {
            return self::notKnown('answer_about_another_payment');
        }
        $status = strtoupper($said->text('orderStatus'));
        $isGivenBack = in_array($status, self::GIVEN_BACK, true);
        $state = $isGivenBack ? PaymentState::COLLECTED : self::STATES[$status] ?? PaymentState::UNKNOWN;
        $doubt = match (true) {
            $isGivenBack && $attempt->state !== PaymentState::COLLECTED => 'given_back_before_it_was_counted',
            $state === PaymentState::COLLECTED && strtoupper($said->text('paymentMethod')) === 'CASHONDELIVERY' => 'paid_to_a_courier_of_fawry',
            default => null,
        };
        $way = FawryWay::of(way: $attempt->route->way);
        $isShownByUs = $way?->isPaidOnItsPage() === false;
        $number = FawryReference::numberIn(said: $said->text('fawryRefNumber'));
        $isTaken = $state === PaymentState::COLLECTED;

        return new ProviderAnswer(
            state: $doubt === null ? $state : PaymentState::IN_REVIEW,
            // On its page the customer may try twice, and only the number that took the money is the payment's.
            reference: $isShownByUs || $isTaken ? $number : null,
            units: self::unitsIn(said: $said),
            // Fawry names no currency here, so none is given and nothing is supposed (docs/payments/fawrypay.md).
            currency: $said->text('currencyCode') ?: null,
            ourReference: $attempt->id,
            said: $doubt,
            keep: array_filter(
                $isTaken ? self::whatItCost(said: $said) : [self::OPEN_ON_ITS_PAGE => $isShownByUs ? null : $number],
                static fn (?string $one): bool => $one !== null && $one !== '',
            ),
            // A number whose own answer was lost is found here and shown; a picture or a link is told once only.
            shown: $way === FawryWay::NUMBER ? FawryShown::number(number: $number, endsAtMs: self::endIn(said: $said, attempt: $attempt)) : null,
        );
    }

    /** The table says hours and the example writes a moment; only a moment is taken, and else the end that was asked for. */
    private static function endIn(ProviderReply $said, Attempt $attempt): ?int
    {
        $ends = $said->whole('orderExpiryDate');
        $asked = $attempt->kept[FawryShown::END] ?? null;

        return $ends !== null && $ends > 1_000_000_000_000 ? $ends : ($asked === null ? null : (int) $asked);
    }

    /** @return array<string, string> the fees and interest beside the amount of the order, for the statement and for whoever gives money back */
    private static function whatItCost(ProviderReply $said): array
    {
        return [
            'fawry_paid_by' => $said->text('paymentMethod'),
            'fawry_paid_amount' => $said->text('paymentAmount'),
            'fawry_fees' => $said->text('fawryFees'),
            'fawry_interest' => $said->text('installmentInterestAmount'),
            'fawry_months' => $said->text('installmentMonths'),
        ];
    }

    /** The amount of the order, which is ours; what the customer paid has the fees in it. */
    private static function unitsIn(ProviderReply $said): ?int
    {
        $amount = $said->text('orderAmount');
        if (preg_match('/^\d{1,12}(\.\d+)?$/D', $amount) !== 1) {
            return null;
        }
        try {
            return ExactAmount::of(amount: $amount, currency: self::CURRENCY, places: self::PLACES)->units;
        } catch (AmountNotExact) {
            return null;
        }
    }

    private static function gapIn(AccountInUse $account): ?string
    {
        $merchant = (string) $account->secret('merchant_code');

        return match (true) {
            $merchant === '', (string) $account->secret('secure_key') === '' => 'keys_missing',
            $account->externalMerchant !== null && $account->externalMerchant !== $merchant => 'another_merchant',
            default => null,
        };
    }

    private static function codeIn(ProviderReply $reply): ?int
    {
        return $reply->whole('statusCode') ?? $reply->whole('code');
    }

    /** The HTTP status that goes with a refusal is not written down, so Fawry's own code is enough. */
    private static function isRefused(ProviderReply $reply): bool
    {
        return in_array(self::codeIn(reply: $reply), self::REFUSALS, true) || $reply->isTurnedDown();
    }

    private static function saidBy(ProviderReply $reply, string $call): string
    {
        $code = self::codeIn(reply: $reply);

        return $reply->said($call) . ($code === null ? '' : '_code_' . $code);
    }

    private static function toldBy(Request $notification): ProviderReply
    {
        $body = json_decode($notification->getContent(), true);

        return ProviderReply::holding(fields: is_array($body) ? $body : []);
    }

    private static function notMade(ProviderReply $reply): ProviderAnswer
    {
        return self::isRefused(reply: $reply)
            ? new ProviderAnswer(state: PaymentState::FAILED, said: self::saidBy(reply: $reply, call: 'charge'))
            : self::notKnown(self::saidBy(reply: $reply, call: 'charge'));
    }

    private static function notSent(string $why): ProviderAnswer
    {
        return new ProviderAnswer(state: PaymentState::FAILED, said: 'not_sent_' . $why);
    }

    private static function notKnown(string $why): ProviderAnswer
    {
        return new ProviderAnswer(state: PaymentState::UNKNOWN, said: $why);
    }
}
