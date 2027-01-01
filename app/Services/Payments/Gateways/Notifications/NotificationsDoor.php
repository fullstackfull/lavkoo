<?php

namespace App\Services\Payments\Gateways\Notifications;

use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentNotice;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\GatewayAccountRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The one door the connectors' notifications come in by. The address names the account; the account's own secret says whether the delivery is authentic; the
 * connector says what it is about; and the engine is told what the provider answers when it is asked, about a payment or about a refund. In any order and any number of times: what was said is
 * kept first, and hearing the same thing again changes nothing, because the engine settles an attempt once.
 *
 * It answers nobody until a gateway has a connector that declares notifications and there is an account with an address of its own. Whose payment it is, what
 * its reference is and what the provider answers is the engine's ({@see AsksTheProvider::hearANotice()}), which looks among the payments of this account alone.
 */
final class NotificationsDoor
{
    private const MOST_BYTES = 65536;

    /** With the quarter of an hour between two tries, that is a little over two days. */
    private const MOST_TRIES = 200;

    private const MINUTES_BETWEEN_TRIES = 15;

    public function __construct(
        private readonly PaymentConnectors $connectors,
        private readonly GatewayAccountRegistry $registry,
        private readonly MerchantAccounts $accounts,
        private readonly AsksTheProvider $provider,
        private readonly GivesMoneyBack $refunds,
        private readonly PaymentNotices $notices,
        private readonly EngineTables $tables,
    ) {
    }

    public function isOpen(): bool
    {
        return $this->tables->has('payment_attempts', 'payment_attempt_refunds', 'payment_notices');
    }

    /** Throws only where the notice could not be kept, so that the provider sends it again. */
    public function receive(string $gateway, string $token, Request $delivery): Delivery
    {
        $connector = $this->connectorOf(gateway: $gateway);
        $account = $connector === null || !$this->isOpen() ? null : $this->registry->byWebhookToken(token: $token);
        if ($connector === null || $account?->gateway !== $gateway) {
            return Delivery::REFUSED;
        }
        if (strlen($delivery->getContent()) > self::MOST_BYTES) {
            return Delivery::TOO_LARGE;
        }
        if (!$this->isAuthentic(connector: $connector, account: $account, delivery: $delivery)) {
            return Delivery::REFUSED;
        }
        $notice = $connector->noticeOf(notification: $delivery);

        return $notice === null
            ? Delivery::ABOUT_NO_PAYMENT
            : $this->hear(account: $account, kept: $this->notices->keep(account: $account, notice: $notice));
    }

    /** Hears again what came too early or was cut off. @return array{heard: int, kept: int} */
    public function hearAgain(int $limit, int $minutesSinceTheLastTry = self::MINUTES_BETWEEN_TRIES): array
    {
        $done = ['heard' => 0, 'kept' => 0];
        if (!$this->isOpen()) {
            return $done;
        }
        foreach ($this->notices->waiting(limit: $limit, minutesSinceTheLastTry: $minutesSinceTheLastTry) as $kept) {
            $account = $this->registry->ofRecord(id: $kept->payment_gateway_account_id);
            if ($account === null || $this->connectorOf(gateway: $kept->gateway) === null) {
                $this->notices->waits(kept: $kept, reason: 'account_cannot_be_used', mostTries: self::MOST_TRIES);
                $done['kept']++;
                continue;
            }
            $done[$this->hear(account: $account, kept: $kept) === Delivery::HEARD ? 'heard' : 'kept']++;
        }

        return $done;
    }

    private function connectorOf(string $gateway): ?PaymentConnector
    {
        $connector = $this->connectors->connector(key: $gateway);

        return $connector?->describe()->can(PaymentCapability::NOTIFICATION) === true ? $connector : null;
    }

    /** A connector that stumbles over a forged body has not vouched for it. */
    private function isAuthentic(PaymentConnector $connector, PaymentGatewayAccount $account, Request $delivery): bool
    {
        try {
            return $connector->vouchesFor(account: $this->accounts->open(account: $account), notification: $delivery);
        } catch (Throwable $failure) {
            Log::warning('payments.notification_not_vouched_for', ['account' => $account->id, 'exception' => $failure::class]);

            return false;
        }
    }

    private function hear(PaymentGatewayAccount $account, PaymentNotice $kept): Delivery
    {
        try {
            $reason = $kept->refund_reference === null ? $this->whyAPaymentWaits(account: $account, kept: $kept) : $this->whyARefundWaits(account: $account, kept: $kept);
        } catch (Throwable $failure) {
            Log::error('payments.notification_not_heard', ['notice' => $kept->id, 'account' => $account->id, 'exception' => $failure::class]);
            $reason = 'failed';
        }
        if ($reason !== null) {
            $this->notices->waits(kept: $kept, reason: $reason, mostTries: self::MOST_TRIES);

            return Delivery::KEPT;
        }
        $this->notices->heard(kept: $kept);

        return Delivery::HEARD;
    }

    private function whyAPaymentWaits(PaymentGatewayAccount $account, PaymentNotice $kept): ?string
    {
        $attempt = $this->provider->hearANotice(account: $account, notice: $this->notices->asNotice(kept: $kept));

        return match (true) {
            $attempt === null => 'no_attempt_yet',
            $attempt->state === PaymentState::UNKNOWN => 'not_known_yet',
            default => null,
        };
    }

    /** A refund that was made at the provider's own site is none of ours to read, and is left for a person. */
    private function whyARefundWaits(PaymentGatewayAccount $account, PaymentNotice $kept): ?string
    {
        $refund = PaymentAttemptRefund::query()
            ->where('provider_reference', $kept->refund_reference)
            ->whereHas('attempt', static fn (Builder $attempts): Builder => $attempts->where('account_id', $account->id))
            ->first();

        return match (true) {
            $refund === null => 'no_refund_yet',
            in_array($this->refunds->read(refund: $refund)->state, [RefundState::ASKED, RefundState::WAITING, RefundState::UNKNOWN], true) => 'not_known_yet',
            default => null,
        };
    }
}
