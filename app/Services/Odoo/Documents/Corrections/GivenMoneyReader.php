<?php

namespace App\Services\Odoo\Documents\Corrections;

use App\Enums\Bnpl\Operation;
use App\Models\BnplAttemptOperation;
use App\Models\MyFatoorahRefund;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Documents\Data\GivenMoney;
use App\Services\Odoo\Documents\Data\PaidOrder;
use App\Services\Odoo\Documents\DocumentWaits;
use App\Services\Odoo\Documents\Payments\TakenMoneyReader;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\Bnpl\BnplOrderDesk;
use App\Services\Payments\WhatAPaymentCovered;
use App\Services\Refund\GivenBack;
use App\Services\Refund\MoneyOwedAfterACancellation;
use App\Services\Refund\WhatAnOrderGaveBack;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What was given back of an order, the oldest first. The shop's one account of it is asked; only the line, the pieces and the day are added here. */
class GivenMoneyReader
{
    private const CASH = 'cash';

    private const BANK_TRANSFER = 'bank_transfer';

    private const CARRIED_OUT = 'carried_out';

    private const NOT_ANSWERED = 'not_answered';

    private const REFUSED = 'refused';

    public function __construct(private readonly WhatAPaymentCovered $covered, private readonly RefundsNobodyNamed $unnamed, private readonly RefundsOfTheEngine $engine)
    {
    }

    /** @return list<GivenMoney> */
    public function of(PaidOrder $order): array
    {
        $given = [];
        foreach (WhatAnOrderGaveBack::eachTimeOn(orderId: $order->id, customerId: $order->customerId) as $time) {
            $amount = $time['stored']->times($order->rate)->round($order->decimals);
            if (!$amount->isPositive()) {
                continue;
            }
            $given[] = match ($time['what']->type) {
                GivenBack::BY_THE_DESK => $this->byTheDesk(order: $order, id: $time['what']->id, amount: $amount, by: $time['by']),
                GivenBack::ON_CANCELLATION => $this->onCancellation(order: $order, amount: $amount),
                GivenBack::ON_AN_EDIT => $this->onAnEdit(order: $order, id: $time['what']->id, amount: $amount, by: $time['by']),
            };
        }
        $given = $this->withWhatTheGatewaySent(order: $order, given: $given);
        usort($given, static fn (GivenMoney $one, GivenMoney $other): int => [$one->line === null, $one->givenAt, (int) $one->ref->id] <=> [$other->line === null, $other->givenAt, (int) $other->ref->id]);

        return $given;
    }

    /**
     * What a gateway sent without naming a refund is the money of one of these where one of the same amount is not known to have gone another way. Where none is, it
     * went back beside them; where one of another amount might be it, a person has to say, or the money would be told twice.
     *
     * @param list<GivenMoney> $given
     * @return list<GivenMoney>
     */
    private function withWhatTheGatewaySent(PaidOrder $order, array $given): array
    {
        $unnamed = $this->unnamed->of(order: $order);
        if ($unnamed === []) {
            return $given;
        }
        $payments = $this->paymentsOf(order: $order);
        $isOfTheEngine = $this->engine->of(payments: $payments)->pluck('decided')->contains(static fn (?GivenBack $decided): bool => $decided?->is(GivenBack::ON_CANCELLATION, $order->id) === true);
        $named = WhatAnOrderGaveBack::sentThroughAGateway($payments)->pluck('refund_request_id')->filter()->all();
        $open = array_filter($given, static fn (GivenMoney $one): bool => self::mayBeWhatAGatewaySent(one: $one, named: $named) && !($isOfTheEngine && $one->ref->type === GivenBack::ON_CANCELLATION));
        $beside = [];
        foreach ($unnamed as $sent) {
            $same = array_key_first(array_filter($open, static fn (GivenMoney $one): bool => $one->amount->equals($sent->amount) && $sent->because === null));
            if ($same === null) {
                $beside[] = $sent;
                continue;
            }
            $given[$same] = $given[$same]->through($sent);
            unset($open[$same]);
        }

        return [...$given, ...($open === [] ? $beside : array_map(static fn (GivenMoney $sent): GivenMoney => $sent->waitsBecause(DocumentWaits::REFUND_NOT_NAMED), $beside))];
    }

    /** @param list<int> $named the refunds of the desk a gateway was asked for by name */
    private static function mayBeWhatAGatewaySent(GivenMoney $one, array $named): bool
    {
        return !in_array($one->way, [TakenMoneyReader::WALLET, self::CASH, self::BANK_TRANSFER, 'cash_on_delivery'], true)
            && ($one->ref->type !== 'refund' || !in_array((int) $one->ref->id, $named));
    }

    private function byTheDesk(PaidOrder $order, int $id, Money $amount, ?string $by): GivenMoney
    {
        $request = DB::table('refund_requests')->where('id', $id)->first();
        $quantity = (int) ($request->quantity ?? 0);

        return new GivenMoney(
            ref: new LocalRef(type: 'refund', id: (string) $id),
            amount: $amount,
            line: (string) $request->order_details_id,
            quantity: $quantity > 0 ? $quantity : null,
            way: match ($by) {
                WhatAnOrderGaveBack::INTO_THE_WALLET => TakenMoneyReader::WALLET,
                WhatAnOrderGaveBack::DIGITALLY_PAID => $this->theWayItWent(order: $order, what: GivenBack::byTheDesk(refundRequestId: $id)),
                default => $by,
            },
            isCarriedOut: $this->wasCarriedOut(order: $order, refundId: $id, by: $by),
            givenAt: (string) (DB::table('refund_transactions')->where('refund_id', $id)->min('created_at') ?? $request->updated_at),
        );
    }

    private function onAnEdit(PaidOrder $order, int $id, Money $amount, ?string $by): GivenMoney
    {
        return new GivenMoney(
            ref: new LocalRef(type: GivenMoney::ON_AN_EDIT, id: (string) $id),
            amount: $amount,
            line: null,
            quantity: null,
            // By hand is either the gateway or a hand, and nothing says which.
            way: $by === TakenMoneyReader::WALLET ? TakenMoneyReader::WALLET : null,
            isCarriedOut: true,
            givenAt: (string) DB::table('order_edit_histories')->where('id', $id)->value('updated_at'),
        );
    }

    private function onCancellation(PaidOrder $order, Money $amount): GivenMoney
    {
        $byHand = Schema::hasTable('cancellation_returns') ? DB::table('cancellation_returns')->where('order_id', $order->id)->first() : null;
        $wasByHand = $byHand !== null && in_array($byHand->way, MoneyOwedAfterACancellation::GIVEN_BY_HAND, true);
        $isAllOfIt = $wasByHand && Money::of($byHand->amount)->times($order->rate)->round($order->decimals)->equals($amount);

        return new GivenMoney(
            ref: new LocalRef(type: 'cancellation', id: (string) $order->id),
            amount: $amount,
            line: null,
            quantity: null,
            way: match (true) {
                !$wasByHand => TakenMoneyReader::WALLET,
                !$isAllOfIt => null,
                $byHand->way === MoneyOwedAfterACancellation::IN_CASH => self::CASH,
                $byHand->way === MoneyOwedAfterACancellation::BY_BANK_TRANSFER => self::BANK_TRANSFER,
                default => $this->theWayItWent(order: $order, what: GivenBack::onCancellation(orderId: $order->id)),
            },
            isCarriedOut: true,
            givenAt: (string) ($byHand->created_at
                ?? DB::table('order_status_histories')->where('order_id', $order->id)->where('status', 'canceled')->max('created_at')
                ?? DB::table('orders')->where('id', $order->id)->value('updated_at')),
        );
    }

    /** Back through the gateway, or null where a person finished it in a way nobody can read. */
    private function theWayItWent(PaidOrder $order, GivenBack $what): ?string
    {
        $wasByHand = $this->askedOfTheEngine(order: $order, what: $what)->contains(RefundsOfTheEngine::wasByHand(...));

        return $wasByHand ? null : $this->theWayItWasPaid(order: $order);
    }

    /** @return Collection<int, object> */
    private function askedOfTheEngine(PaidOrder $order, GivenBack $what): Collection
    {
        return $this->engine->of(payments: $this->paymentsOf(order: $order))->filter(static fn (object $refund): bool => $refund->decided?->is($what->type, $what->id) === true)->values();
    }

    /** @return list<string> */
    private function paymentsOf(PaidOrder $order): array
    {
        return $this->covered->of($order->id)->where('payment_type', WhatAPaymentCovered::GATEWAY)->pluck('payment_id')->all();
    }

    /** The one gateway that was paid through, or null where there were several and nothing says which of them gave it back. */
    private function theWayItWasPaid(PaidOrder $order): ?string
    {
        $payments = $this->paymentsOf(order: $order);
        if ($payments === []) {
            return $order->paidWith === '' ? null : $order->paidWith;
        }
        $ways = DB::table('payment_requests')->whereIn('id', $payments)->distinct()->pluck('payment_method');

        return $ways->count() === 1 ? (string) $ways->first() : null;
    }

    /**
     * The desk writes a refund down when it is decided. Where a gateway was asked for it, the money went back once the gateway carried it out: one that has not answered
     * sent nothing, and one that refused sent nothing either, whatever the desk wrote. Cash or the wallet paid instead counts as it was written.
     */
    private function wasCarriedOut(PaidOrder $order, int $refundId, ?string $by): bool
    {
        $asked = $this->answersOfTheGateways(order: $order, refundId: $refundId);

        return $asked->isEmpty() || $asked->contains(self::CARRIED_OUT) || ($by !== WhatAnOrderGaveBack::DIGITALLY_PAID && !$asked->contains(self::NOT_ANSWERED));
    }

    /** @return Collection<int, string> what came of each time a gateway was asked for this refund */
    private function answersOfTheGateways(PaidOrder $order, int $refundId): Collection
    {
        $answers = Schema::hasTable('myfatoorah_refunds') ? DB::table('myfatoorah_refunds')->where('refund_request_id', $refundId)->pluck('status')->map(static fn (string $status): string => match ($status) {
            MyFatoorahRefund::STATUS_EXECUTED => self::CARRIED_OUT,
            MyFatoorahRefund::STATUS_REQUESTED, MyFatoorahRefund::STATUS_PENDING => self::NOT_ANSWERED,
            default => self::REFUSED,
        }) : collect();
        $answers = $answers->concat($this->askedOfTheEngine(order: $order, what: GivenBack::byTheDesk(refundRequestId: $refundId))->map(static fn (object $sent): string => match (true) {
            RefundsOfTheEngine::hasLeft(refund: $sent) => self::CARRIED_OUT,
            RefundsOfTheEngine::mayHaveLeft(refund: $sent) => self::NOT_ANSWERED,
            default => self::REFUSED,
        }));
        if (!Schema::hasTable('bnpl_attempt_operations') || !Schema::hasTable('bnpl_payment_attempts')) {
            return $answers;
        }
        $payments = $this->paymentsOf(order: $order);

        return $answers->concat(DB::table('bnpl_attempt_operations')->join('bnpl_payment_attempts', 'bnpl_payment_attempts.id', '=', 'bnpl_attempt_operations.attempt_id')
            ->whereIn('bnpl_payment_attempts.payment_request_id', $payments)->where('bnpl_attempt_operations.operation', Operation::Refund->value)
            ->get(['bnpl_attempt_operations.state', 'bnpl_attempt_operations.idempotency_key'])
            ->filter(static fn (object $sent): bool => BnplOrderDesk::refundRequestNamedBy((string) $sent->idempotency_key) === $refundId)
            ->map(static fn (object $sent): string => match ($sent->state) {
                BnplAttemptOperation::SUCCEEDED => self::CARRIED_OUT,
                BnplAttemptOperation::REQUESTED => self::NOT_ANSWERED,
                default => self::REFUSED,
            }))->values();
    }
}
