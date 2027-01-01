<?php

namespace Tests\Support\Payments;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentState;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\GatewayAccountSecrets;
use Closure;
use Illuminate\Http\Request;
use LogicException;

/** A made-up provider that signs the raw body with the secret of the account, and is asked about a payment by its reference. */
final class ProviderThatWrites implements PaymentConnector
{
    /** @var list<array{account: int|null, reference: string|null}> */
    public array $asked = [];

    /** @param list<PaymentCapability> $capabilities */
    public function __construct(
        private readonly string $gateway,
        public array $capabilities = [PaymentCapability::NOTIFICATION, PaymentCapability::READ_STATE],
        public ?Closure $answers = null,
    ) {
    }

    public static function signature(string $body, string $secret): string
    {
        return hash_hmac('sha256', $body, $secret);
    }

    public function describe(): GatewayDescription
    {
        return new GatewayDescription(key: $this->gateway, words: $this->gateway, standing: GatewayStanding::CONNECTED, capabilities: $this->capabilities);
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        $this->asked[] = ['account' => $account->id, 'reference' => $attempt->providerReference];

        return $this->answers === null
            ? new ProviderAnswer(state: PaymentState::COLLECTED, reference: $attempt->providerReference, units: $attempt->route->units, currency: $attempt->route->currency)
            : ($this->answers)($attempt);
    }

    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        $secret = $account->secret(GatewayAccountSecrets::WEBHOOK_SECRET);

        return $secret !== null && hash_equals(self::signature(body: $notification->getContent(), secret: $secret), (string) $notification->header('X-Signature'));
    }

    public function noticeOf(Request $notification): ?Notice
    {
        $said = json_decode($notification->getContent(), true);
        if (!isset($said['event'])) {
            return null;
        }

        return new Notice(
            event: $said['event'],
            eventId: $said['id'] ?? null,
            providerReference: $said['payment'] ?? null,
            ourReference: $said['ours'] ?? null,
            refundReference: $said['refund'] ?? null,
            says: !isset($said['state']) ? null : new ProviderAnswer(
                state: PaymentState::from($said['state']),
                reference: $said['payment'] ?? null,
                units: $said['units'] ?? null,
                currency: $said['currency'] ?? null,
                said: $said['words'] ?? null,
                keep: ['fee' => $said['fee'] ?? null],
            ),
        );
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        throw new LogicException('not asked here');
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        throw new LogicException('A notification starts no payment.');
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        throw new LogicException('not asked here');
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        throw new LogicException('A notification gives nothing back.');
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        throw new LogicException('not asked here');
    }

    public function check(AccountInUse $account): ConnectionCheck
    {
        throw new LogicException('not asked here');
    }
}
