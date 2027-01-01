<?php

namespace App\Services\Payments\Engine\Attempts;

use App\Enums\Payments\PaymentState;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Services\Payments\Engine\EngineTables;
use Illuminate\Container\Attributes\Singleton;

/**
 * An order was cancelled while its payment was open: what the customer holds to pay with is ended at the provider, and money a bank only holds is let go of.
 *
 * Tried when the order is cancelled, and again by whoever follows open payments, because many doors write an order and a provider may be away. An order let
 * go of on a lender's promise is not touched: the ledger that keeps the promise gives it up.
 */
#[Singleton]
final class EndsWhatACancelledOrderLeft
{
    private const MAY_BE_ENDED = [PaymentState::WAITING, PaymentState::AUTHORISED];

    private const OPEN = [PaymentState::SENT, PaymentState::UNKNOWN, ...self::MAY_BE_ENDED];

    public function __construct(
        private readonly EngineTables $tables,
        private readonly CollectedMoney $collected,
        private readonly AsksTheProvider $provider,
        private readonly AttemptRegister $attempts,
    ) {
    }

    /** @return list<string> the open payments of an order, one at a time or for a whole group */
    public function openOf(int $orderId): array
    {
        if (!$this->tables->has('payment_attempts')) {
            return [];
        }
        $group = Order::withoutGlobalScopes()->whereKey($orderId)->value('order_group_id');

        return PaymentAttempt::query()->whereIn('state', self::OPEN)->whereNull('carried_out_at')
            ->where(static fn ($its) => $its->where('order_id', $orderId)->when(filled($group), static fn ($or) => $or->orWhere('order_group_id', $group)))
            ->pluck('id')->map(strval(...))->all();
    }

    /** Answers whether its order was cancelled, and the provider was therefore asked. */
    public function end(PaymentAttempt $attempt): bool
    {
        if ($attempt->carried_out_at !== null || !$this->collected->isForNothing(attempt: $attempt)) {
            return false;
        }
        $id = (string) $attempt->id;
        $state = in_array($attempt->state, self::MAY_BE_ENDED, true) ? $attempt->state : $this->provider->read(attemptId: $id, kind: 'order_cancelled')->state;
        if (in_array($state, self::MAY_BE_ENDED, true)) {
            $this->provider->canEnd(gateway: $attempt->gateway)
                ? $this->provider->end(attemptId: $id, because: 'order_cancelled')
                : $this->provider->read(attemptId: $id, kind: 'order_cancelled');
        }
        if ($this->canStillTakeMoney(attempt: $attempt->refresh())) {
            $this->attempts->stayedOpen(attemptId: $id);
        }

        return true;
    }

    /** A page the customer left is not told of: it takes money only from somebody who is on it. */
    private function canStillTakeMoney(PaymentAttempt $attempt): bool
    {
        return $attempt->state === PaymentState::AUTHORISED || $attempt->mayBePaidElsewhere();
    }
}
