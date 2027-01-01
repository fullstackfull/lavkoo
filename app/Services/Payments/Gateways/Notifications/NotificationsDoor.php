<?php

namespace App\Services\Payments\Gateways\Notifications;

use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentNotice;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Gateways\FindsAttempts;
use App\Services\Payments\Gateways\OpensAccounts;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The one door the connectors' notifications come in by. The address names the account; the account's own secret says whether the delivery is authentic; the
 * connector says what it is about; and the engine is told what the provider answers when it is asked. In any order and any number of times: what was said is
 * kept first, and hearing the same thing again changes nothing, because the engine settles an attempt once.
 *
 * It answers nobody until the engine is bound, a gateway has a connector that declares notifications, and a company has an account with an address of its own.
 */
final class NotificationsDoor
{
    private const MOST_BYTES = 65536;

    /** With the quarter of an hour between two tries, that is a little over two days. */
    private const MOST_TRIES = 200;

    private const MINUTES_BETWEEN_TRIES = 15;

    public function __construct(
        private readonly Container $container,
        private readonly OpensAccounts $accounts,
        private readonly PaymentNotices $notices,
    ) {
    }

    public function isOpen(): bool
    {
        return $this->container->bound(PaymentConnectors::class)
            && $this->container->bound(PaymentAttempts::class)
            && $this->container->bound(FindsAttempts::class)
            && $this->notices->isReady();
    }

    /** Throws only where the notice could not be kept, so that the provider sends it again. */
    public function receive(string $gateway, string $token, Request $delivery): Delivery
    {
        $connector = $this->isOpen() ? $this->connectorOf(gateway: $gateway) : null;
        $account = $connector === null ? null : $this->accounts->ofNotificationToken(gateway: $gateway, token: $token);
        if ($connector === null || $account?->id === null) {
            return Delivery::REFUSED;
        }
        if (strlen($delivery->getContent()) > self::MOST_BYTES) {
            return Delivery::TOO_LARGE;
        }
        if (!$this->isAuthentic(connector: $connector, account: $account, delivery: $delivery)) {
            return Delivery::REFUSED;
        }
        $notice = $connector->noticeOf($delivery);
        if ($notice === null) {
            return Delivery::ABOUT_NO_PAYMENT;
        }
        if ($this->isAboutAnotherAccount(account: $account, notice: $notice)) {
            return Delivery::REFUSED;
        }

        return $this->hear(connector: $connector, account: $account, kept: $this->notices->keep(account: $account, notice: $notice));
    }

    /** Hears again what came too early or was cut off. @return array{heard: int, kept: int} */
    public function hearAgain(int $limit, int $minutesSinceTheLastTry = self::MINUTES_BETWEEN_TRIES): array
    {
        $done = ['heard' => 0, 'kept' => 0];
        if (!$this->isOpen()) {
            return $done;
        }
        foreach ($this->notices->waiting(limit: $limit, minutesSinceTheLastTry: $minutesSinceTheLastTry) as $kept) {
            $connector = $this->connectorOf(gateway: $kept->gateway);
            $account = $this->accounts->ofRecord(id: $kept->payment_gateway_account_id);
            if ($connector === null || $account === null || $account->gateway !== $kept->gateway) {
                $this->notices->waits(kept: $kept, reason: 'account_cannot_be_used', mostTries: self::MOST_TRIES);
                $done['kept']++;
                continue;
            }
            $done[$this->hear(connector: $connector, account: $account, kept: $kept) === Delivery::HEARD ? 'heard' : 'kept']++;
        }

        return $done;
    }

    private function connectorOf(string $gateway): ?PaymentConnector
    {
        $connector = $this->container->make(PaymentConnectors::class)->connector($gateway);

        return $connector?->describe()->can(PaymentCapability::NOTIFICATION) === true ? $connector : null;
    }

    /** A connector that stumbles over a forged body has not vouched for it. */
    private function isAuthentic(PaymentConnector $connector, AccountInUse $account, Request $delivery): bool
    {
        try {
            return $connector->vouchesFor($account, $delivery);
        } catch (Throwable $failure) {
            Log::warning('payments.notification_not_vouched_for', ['account' => $account->id, 'exception' => $failure::class]);

            return false;
        }
    }

    private function hear(PaymentConnector $connector, AccountInUse $account, PaymentNotice $kept): Delivery
    {
        if ($kept->state === PaymentNotice::WAITING_FOR_REFUNDS) {
            return Delivery::KEPT;
        }
        try {
            $reason = $this->whyItWaits(connector: $connector, account: $account, notice: $this->notices->asNotice(kept: $kept));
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

    /** Tells the engine, and answers null; or the reason why there is nothing to tell it yet. */
    private function whyItWaits(PaymentConnector $connector, AccountInUse $account, Notice $notice): ?string
    {
        $attempt = $this->attemptOf(account: $account, notice: $notice);
        if ($attempt === null) {
            return 'no_attempt_yet';
        }
        if (!$this->isOf(attempt: $attempt, account: $account)) {
            return 'another_account';
        }
        $answer = $connector->describe()->can(PaymentCapability::READ_STATE)
            ? $connector->read($account, $this->withTheReference(attempt: $attempt, notice: $notice))
            : $notice->says;
        if ($answer === null) {
            return 'nothing_was_said';
        }
        $this->container->make(PaymentAttempts::class)->hear($attempt, $answer);

        return $answer->state === PaymentState::UNKNOWN ? 'not_known_yet' : null;
    }

    private function attemptOf(AccountInUse $account, Notice $notice): ?Attempt
    {
        $attempts = $this->container->make(FindsAttempts::class);
        $byTheirs = $notice->providerReference === null ? null : $attempts->ofReference((int) $account->id, $notice->providerReference);

        return $byTheirs ?? ($notice->ourReference === null ? null : $attempts->ofId($notice->ourReference));
    }

    private function isOf(Attempt $attempt, AccountInUse $account): bool
    {
        return $attempt->route->accountId === $account->id && $attempt->route->gateway === $account->gateway;
    }

    /** An authentic delivery of one company about a payment of another is refused before anything is written. */
    private function isAboutAnotherAccount(AccountInUse $account, Notice $notice): bool
    {
        $attempt = $this->attemptOf(account: $account, notice: $notice);

        return $attempt !== null && !$this->isOf(attempt: $attempt, account: $account);
    }

    /** An attempt whose start was cut off has no reference yet; it is asked about by the one the provider gives now. One it has is never replaced. */
    private function withTheReference(Attempt $attempt, Notice $notice): Attempt
    {
        return $attempt->providerReference !== null || $notice->providerReference === null ? $attempt : new Attempt(
            id: $attempt->id,
            paymentRequestId: $attempt->paymentRequestId,
            orderGroupId: $attempt->orderGroupId,
            route: $attempt->route,
            state: $attempt->state,
            providerReference: $notice->providerReference,
            idempotencyKey: $attempt->idempotencyKey,
            kept: $attempt->kept,
        );
    }
}
