<?php

namespace Tests\Support\Payments;

use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\FrozenRoute;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Data\Notice;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Engine\Data\RefundAnswer;
use App\Services\Payments\Kashier\KashierConnector;
use Illuminate\Http\Request;

/** The real connector behind a route that names the way, until the register of the engine stores the way with the attempt itself. It adds nothing else. */
final class KashierWithAChosenWay implements PaymentConnector
{
    /** @var array<string, ChosenWay> by attempt */
    public array $ways = [];

    public function __construct(public readonly KashierConnector $kashier)
    {
    }

    public function describe(): GatewayDescription
    {
        return $this->kashier->describe();
    }

    public function amount(string $amount, string $currency): ExactAmount
    {
        return $this->kashier->amount(amount: $amount, currency: $currency);
    }

    public function start(AccountInUse $account, Attempt $attempt, string $returnTo, string $notifyAt): ProviderAnswer
    {
        return $this->kashier->start(account: $account, attempt: $this->withItsWay($attempt), returnTo: $returnTo, notifyAt: $notifyAt);
    }

    public function read(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->kashier->read(account: $account, attempt: $this->withItsWay($attempt));
    }

    public function find(AccountInUse $account, Attempt $attempt): ProviderAnswer
    {
        return $this->kashier->find(account: $account, attempt: $this->withItsWay($attempt));
    }

    public function refund(AccountInUse $account, Attempt $attempt, ExactAmount $amount, string $idempotencyKey, ?string $reason = null): RefundAnswer
    {
        return $this->kashier->refund(account: $account, attempt: $this->withItsWay($attempt), amount: $amount, idempotencyKey: $idempotencyKey, reason: $reason);
    }

    public function readRefund(AccountInUse $account, Attempt $attempt, string $refundReference): RefundAnswer
    {
        return $this->kashier->readRefund(account: $account, attempt: $this->withItsWay($attempt), refundReference: $refundReference);
    }

    public function vouchesFor(AccountInUse $account, Request $notification): bool
    {
        return $this->kashier->vouchesFor(account: $account, notification: $notification);
    }

    public function noticeOf(Request $notification): ?Notice
    {
        return $this->kashier->noticeOf(notification: $notification);
    }

    public function check(AccountInUse $account): ConnectionCheck
    {
        return $this->kashier->check(account: $account);
    }

    private function withItsWay(Attempt $attempt): Attempt
    {
        $route = new FrozenRoute(...[...get_object_vars($attempt->route), 'way' => $this->ways[$attempt->id] ?? null]);

        return new Attempt(...[...get_object_vars($attempt), 'route' => $route]);
    }
}
