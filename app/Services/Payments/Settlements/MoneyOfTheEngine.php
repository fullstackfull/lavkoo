<?php

namespace App\Services\Payments\Settlements;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\RefundState;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentSettlementItem;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\Settlements\Data\MoneyTaken;
use App\Services\Payments\Settlements\Data\MoneyTakenAway;
use App\Services\Payments\Settlements\Enums\ItemKind;
use Illuminate\Database\Query\Builder;

/**
 * Writes down the payments the engine has proof of, and the refunds a provider confirmed, that are not written down yet.
 *
 * It reads what the engine keeps and is not called by it, so a customer who pays never waits for the books and a fault here cannot undo a payment.
 */
final class MoneyOfTheEngine
{
    /**
     * What a connector keeps beside an attempt when the customer chose the way on the provider's own page and the provider says which it was: a bank inside
     * the page of an aggregator, by our own names for them. The money stays that of the account the attempt was begun at.
     */
    public const PAID_WAY = 'paid_way';
    public const PAID_PROGRAMME = 'paid_programme';

    public function __construct(
        private readonly SettlementSwitches $switches,
        private readonly EngineTables $tables,
        private readonly MoneyOfPayments $money,
    ) {
    }

    /** @return int how many payments and refunds were written down */
    public function read(): int
    {
        if (!$this->switches->areKept() || !$this->tables->has('payment_attempts', 'payment_attempt_refunds')) {
            return 0;
        }

        // A refund hangs on its payment, so the payments go first.
        return $this->collected() + $this->givenBack();
    }

    private function collected(): int
    {
        $written = 0;
        $attempts = PaymentAttempt::query()->whereNotNull('collected_at')
            ->whereNotExists(fn (Builder $items) => $this->itemsOf($items, kind: ItemKind::Collected, attempt: 'payment_attempts.id'));
        foreach ($attempts->lazyById() as $attempt) {
            $this->money->taken(new MoneyTaken(
                attempt: $attempt->toAttempt(),
                at: $attempt->collected_at,
                way: PaymentMethodKind::tryFrom(self::kept($attempt, self::PAID_WAY)),
                orderId: $attempt->order_id,
                programme: ChosenWay::isAProgramme(self::kept($attempt, self::PAID_PROGRAMME)) ? self::kept($attempt, self::PAID_PROGRAMME) : null,
            ));
            $written++;
        }

        return $written;
    }

    /** Only what went through the provider. Of money given back by hand nobody knows whether it was on the provider's own site; if it was, the line of the statement says so and waits for a person. */
    private function givenBack(): int
    {
        $written = 0;
        $refunds = PaymentAttemptRefund::query()->where('state', RefundState::GIVEN_BACK->value)->with('attempt')
            ->whereNotExists(fn (Builder $items) => $this->itemsOf($items, kind: ItemKind::GivenBack, attempt: 'payment_attempt_refunds.attempt_id')
                ->whereRaw('substr(payment_settlement_items.event_key, ?) = payment_attempt_refunds.id', [strlen(ItemKind::GivenBack->value) + 2]));
        foreach ($refunds->lazyById() as $refund) {
            $this->money->takenAway(new MoneyTakenAway(
                attempt: $refund->attempt->toAttempt(),
                kind: ItemKind::GivenBack,
                key: (string) $refund->id,
                amount: (string) $refund->amount,
                at: $refund->heard_at ?? $refund->updated_at,
                reference: $refund->provider_reference,
            ));
            $written++;
        }

        return $written;
    }

    private static function kept(PaymentAttempt $attempt, string $name): string
    {
        return (string) ($attempt->kept[$name] ?? '');
    }

    private function itemsOf(Builder $items, ItemKind $kind, string $attempt): Builder
    {
        return $items->selectRaw('1')->from((new PaymentSettlementItem())->getTable())
            ->whereColumn('payment_settlement_items.attempt_key', $attempt)->where('payment_settlement_items.kind', $kind->value);
    }
}
