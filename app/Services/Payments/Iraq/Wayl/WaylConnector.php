<?php

namespace App\Services\Payments\Iraq\Wayl;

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
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Local\ProviderReply;
use App\Services\Payments\Local\TheSameAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Wayl Checkout, by wayl.io/docs and its interface v1.0.0 as they stood on 2027-01-01 (docs/payments/iraq-asia-wayl.md says what each choice rests on and
 * what only a contract answers).
 *
 * A page of Wayl may take a card, a wallet or a bank. Whichever it was, the payment, its settlement and its refund are Wayl's: the way is written down
 * beside the payment once Wayl says it, and no direct account of that bank or wallet is ever touched.
 */
final class WaylConnector implements PaymentConnector, EndsWhatWaits
{
    public const KEY = 'wayl';

    /** Kept with the attempt: what the customer really paid with, empty until Wayl says so. */
    public const PAID_WITH = 'wayl_paid_with';

    public function __construct(private readonly WaylClient $wayl, private readonly GivesBackThroughWayl $refunds)
    {
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(
            key: self::KEY,
            words: 'pay_through_wayl',
            standing: GatewayStanding::CONNECTED,
            capabilities: [
                PaymentCapability::START,
                PaymentCapability::READ_STATE,
                PaymentCapability::FIND_BY_OUR_REFERENCE,
                PaymentCapability::NOTIFICATION,
                PaymentCapability::REFUND,
                PaymentCapability::PARTIAL_REFUND,
                PaymentCapability::READ_REFUND,
                PaymentCapability::CHECK_WITHOUT_WRITING,
                PaymentCapability::SEVERAL_ACCOUNTS,
            ],
            // One choice. Which ways its page shows is decided by Wayl, and none of them can be promised or hidden, so none is named.
            methods: [PaymentMethodKind::HOSTED_PAGE],
            fields: [
                new CredentialField(name: WaylAccount::KEY, words: 'wayl_api_key', help: 'wayl_api_key_is_made_in_its_dashboard'),
                new CredentialField(name: WaylAccount::SIGNS_WITH, words: 'wayl_notification_secret', help: 'wayl_notification_secret_is_chosen_by_you'),
            ],
            currencies: [WaylMoney::CURRENCY => ['places' => 0, 'step' => 1, 'least' => (string) WaylMoney::least()]],
            documentation: 'https://wayl.io/docs',
            limit: 'wayl_limits_in_words',
            tellsOurReference: true,
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        return WaylMoney::of(amount: $amount, currency: $currency);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt) ?? self::wayNotCarried(attempt: $attempt);
        if ($gap !== null) {
            return self::notSent($gap);
        }
        try {
            $amount = $this->amount(amount: $attempt->route->amount, currency: $attempt->route->currency);
        } catch (AmountNotExact) {
            return self::notSent('amount_not_exact');
        }
        if ($amount->units < WaylMoney::least() || !in_array($attempt->route->units, [null, $amount->units], true)) {
            return self::notSent('amount');
        }
        $minutes = (int) config('wayl.link_minutes');
        $endsAt = now()->addMinutes($minutes)->toIso8601ZuluString();
        $reply = $this->wayl->makeLink(account: $account, link: [
            'env' => $account->isTest() ? 'test' : 'live',
            'referenceId' => $attempt->id,
            'total' => $amount->units,
            'currency' => WaylMoney::CURRENCY,
            // The order is counted already, with its discounts, delivery and tax. One line says the same figure, and nothing is counted again.
            'lineItem' => [['label' => translate('order_total'), 'amount' => $amount->units, 'type' => 'increase']],
            'redirectionUrl' => $returnTo,
            'linkExpiresIn' => $minutes . 'm',
            'apiAddressOptional' => true,
            ...($notifyAt === '' ? [] : ['webhookUrl' => $notifyAt, 'webhookSecret' => (string) $account->secret(WaylAccount::SIGNS_WITH)]),
        ]);
        if ($reply->isTurnedDown()) {
            return new ProviderAnswer(state: PaymentState::FAILED, said: $reply->said('link'));
        }
        $answer = self::answerOf(reply: $reply, attempt: $attempt, call: 'link');
        $page = $reply->text('data.url');

        return match (true) {
            $answer->state !== PaymentState::WAITING => $answer,
            !self::isItsPage(page: $page) => new ProviderAnswer(state: PaymentState::UNKNOWN, reference: $answer->reference, said: 'page_is_not_of_wayl'),
            default => new ProviderAnswer(...[
                ...get_object_vars($answer),
                'redirectTo' => $page,
                // Held as something to pay with, so that no other way opens before this one is ended at Wayl.
                'shown' => new ShownToPay(as: ShownToPay::LINK, text: $page, endsAt: $endsAt),
            ]),
        };
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt);

        return $gap === null
            ? self::answerOf(reply: $this->wayl->link(account: $account, reference: $attempt->id), attempt: $attempt, call: 'read')
            : self::notKnown($gap);
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->read(account: $account, attempt: $attempt);
    }

    /** A link nobody paid is ended. Whatever Wayl answers to that, its state is asked for afterwards: it may be paid in the moment it is ended. */
    public function end(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $now = $this->readOrThrow(account: $account, attempt: $attempt);
        if ($now->state !== PaymentState::WAITING) {
            return $now;
        }
        $this->wayl->invalidate(account: $account, reference: $attempt->id);

        return $this->readOrThrow(account: $account, attempt: $attempt);
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt);

        return $gap === null
            ? $this->refunds->give(account: $account, attempt: $attempt, amount: $amount, number: $idempotencyKey)
            : new RefundAnswer(state: RefundState::REFUSED, said: 'not_sent_' . $gap);
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        $gap = self::gapBetween(account: $account, attempt: $attempt);

        return $gap === null
            ? $this->refunds->read(account: $account, attempt: $attempt, id: $refundReference)
            : new RefundAnswer(state: RefundState::UNKNOWN, reference: $refundReference, said: $gap);
    }

    /** HMAC-SHA256 in hex over the body exactly as it came. */
    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        $secret = (string) $account->secret(WaylAccount::SIGNS_WITH);
        $signature = (string) $notification->headers->get('x-wayl-signature-256');

        return $secret !== ''
            && preg_match('/^[0-9a-f]{64}$/Di', $signature) === 1
            && hash_equals(hash_hmac('sha256', $notification->getContent(), $secret), strtolower($signature));
    }

    /** Says where to look and nothing of money. Its `id` is not explained and may be of the order, so it is not taken for the payment's. */
    public function noticeOf(Request $notification): ?Notice
    {
        $told = json_decode($notification->getContent(), true);
        $told = ProviderReply::holding(fields: is_array($told) ? $told : []);
        $ours = $told->text('referenceId');

        return Str::isUuid($ours) ? new Notice(
            event: substr(Str::slug($told->text('paymentStatus') ?: $told->text('event'), '_'), 0, 40) ?: 'nothing',
            eventId: hash('sha256', $notification->getContent()),
            providerReference: null,
            ourReference: strtolower($ours),
        ) : null;
    }

    public function check(AccountInUse $account): ConnectionCheck
    {
        $gap = WaylAccount::gapIn(account: $account);
        if ($gap !== null) {
            return new ConnectionCheck(asked: false, passed: false, words: 'wayl_check_' . $gap);
        }
        $reply = $this->wayl->proveTheKey(account: $account);

        return match (true) {
            $reply->isGood() => new ConnectionCheck(asked: true, passed: true, words: 'wayl_check_passed_the_first_payment_proves_the_rest'),
            $reply->isTurnedDown() => new ConnectionCheck(asked: true, passed: false, words: 'wayl_check_key_refused'),
            default => new ConnectionCheck(asked: true, passed: false, words: 'wayl_check_no_answer'),
        };
    }

    private function readOrThrow(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $answer = $this->read(account: $account, attempt: $attempt);

        return $answer->state === PaymentState::UNKNOWN ? throw new RuntimeException('wayl: ' . $answer->said) : $answer;
    }

    private static function answerOf(ProviderReply $reply, Attempt $attempt, string $call): ProviderAnswer
    {
        $data = $reply->field('data');
        $link = ProviderReply::holding(fields: $reply->isGood() && is_array($data) ? $data : []);
        $status = $link->text('status');
        if ($status === '' || $link->text('referenceId') !== $attempt->id) {
            return self::notKnown($status === '' ? $reply->said($call) : 'answer_about_another_payment');
        }

        return new ProviderAnswer(
            state: WaylLinkState::of(link: $link),
            reference: $link->text('id') ?: null,
            units: $link->whole('total'),
            currency: $link->text('currency') ?: null,
            ourReference: $attempt->id,
            said: $call . '_' . substr(Str::slug($status, '_'), 0, 40),
            keep: array_filter([self::PAID_WITH => substr($link->text('paymentMethod'), 0, 60)]),
        );
    }

    private static function isItsPage(string $page): bool
    {
        $parts = parse_url($page);

        return is_array($parts)
            && strtolower($parts['scheme'] ?? '') === 'https'
            && strtolower($parts['host'] ?? '') === config('wayl.page_host')
            && !isset($parts['user'])
            && !isset($parts['port'])
            && preg_match('/[\s\\\\\x00-\x1f]/', $page) === 0;
    }

    private static function gapBetween(AccountInUse $account, Attempt $attempt): ?string
    {
        return TheSameAccount::differenceBetween(account: $account, attempt: $attempt) ?? WaylAccount::gapIn(account: $account);
    }

    /** Asked for a card or for one wallet, the page could show others beside it: nothing is sent rather than that. */
    private static function wayNotCarried(Attempt $attempt): ?string
    {
        return in_array($attempt->route->way?->kind, [null, PaymentMethodKind::HOSTED_PAGE], true) ? null : 'way_cannot_be_promised';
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
