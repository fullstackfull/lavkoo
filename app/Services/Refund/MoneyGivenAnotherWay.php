<?php

namespace App\Services\Refund;

use App\Models\CancellationReturn;
use App\Models\MoneyNotHandedOver;
use App\Models\Order;
use App\Services\AuditLogger;
use App\Services\Money\DecimalAmount;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Payments\WhatAPaymentCovered;
use App\Services\Settlement\MoneyHeldUntilDelivery;
use App\Services\Storefront\StorefrontCurrency;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps money that an order has on record as given back in the wallet, in cash or by hand from being sent through the gateway as well.
 *
 * Asked by every door where a person sends an amount of a payment back by themselves. Where what is on record and what was sent come to no more than was paid,
 * nothing is asked. Where they come to more, the person ticks the records whose money nobody handed over and says why; the records are corrected in the
 * transaction that stores the new refund, so the two never stand together. What the wallet's ledger holds cannot be said away.
 */
final class MoneyGivenAnotherWay
{
    public const IN_THE_WALLET = 'this_money_is_in_the_wallet_of_the_customer_already_so_it_is_not_sent_again';

    public const ON_RECORD = 'this_money_is_written_down_as_given_back_another_way_so_say_first_what_was_not_handed_over';

    /** The word of the refund desk. */
    private const CASH = 'cash';

    private const TABLE = 'money_not_handed_over';

    /** Every digit an amount of the platform is kept with. */
    private const PLACES = 20;

    public function __construct(
        private readonly WhatACancellationGaveBack $onCancellation,
        private readonly WhatAPaymentCovered $covered,
        private readonly StorefrontCurrency $currencies,
        private readonly AuditLogger $audit,
        private readonly MoneyHeldUntilDelivery $moneyHeld,
    ) {
    }

    public static function inWords(string $refusal): string
    {
        return $refusal === self::IN_THE_WALLET
            ? translate('this_money_is_in_the_wallet_of_the_customer_already_so_it_is_not_sent_again')
            : translate('this_money_is_written_down_as_given_back_another_way_so_say_first_what_was_not_handed_over');
    }

    /** @return list<int> the orders this payment paid for. Ask before the transaction begins: {@see judge()} holds them in it before it reads anything. */
    public function ordersOf(string $paymentId): array
    {
        $reference = DB::table('payment_requests')->where('id', $paymentId)->where('is_paid', 1)->value('transaction_id');
        $named = blank($reference) ? collect() : DB::table('orders')->where('transaction_ref', $reference)->pluck('id');
        // A payment no order names paid what an edit made one of them dearer.
        $recorded = $named->isEmpty() && $this->covered->isRecorded() ? $this->covered->byThePayment(paidBy: WhatAPaymentCovered::GATEWAY, paymentId: $paymentId)->pluck('order_id') : collect();

        return $named->concat($recorded)->map(static fn (mixed $id): int => (int) $id)->unique()->sort()->values()->all();
    }

    /**
     * Within a transaction it holds the orders first, as the refund desk and the list of cancelled orders do, so of two at one moment the second sees the first.
     *
     * @param list<int> $orderIds as {@see ordersOf()} told them
     * @param string|int|float $paid what the gateway took, in its own money, and $amount what is to be sent of it
     */
    public function judge(string $paymentId, array $orderIds, string|int|float $paid, string|int|float $amount, ?NotHandedOver $said = null): MaySendBack
    {
        // Without the tables of the refund desk and of the wallet nothing was ever written down.
        if ($orderIds === [] || !Schema::hasTable('refund_requests') || !Schema::hasTable('wallet_transactions')) {
            return new MaySendBack(paymentId: $paymentId);
        }
        $orders = DB::table('orders')->whereIn('id', $orderIds)->orderBy('id')->when(DB::transactionLevel() > 0, static fn ($query) => $query->lockForUpdate())->get()
            ->map(static fn (object $order): array => (array) $order);
        $payment = DB::table('payment_requests')->where('id', $paymentId)->first(['payment_amount', 'currency_code']);
        $written = $payment === null ? collect() : $orders->flatMap($this->writtenOn(...));
        $atTheCheckout = $written->isEmpty() ? Money::zero() : Money::sum($orders->map(WhatAnOrderStillHolds::chargedFor(...)));
        if (!$atTheCheckout->isPositive()) {
            return new MaySendBack(paymentId: $paymentId);
        }

        $worth = static fn (Money $stored): Money => $stored->times(self::money($payment->payment_amount))->dividedBy($atTheCheckout, self::PLACES);
        $recorded = $written->map(static fn (array $record): RecordedAnotherWay => new RecordedAnotherWay(...$record, amount: $worth($record['stored'])));
        $paidLater = $worth(Money::sum($orders->map(WhatAnOrderStillHolds::paidLaterFor(...))));
        $sent = Money::sum(WhatAnOrderGaveBack::sentThroughAGateway([$paymentId])->map(static fn (object $refund): Money => self::money($refund->amount)));
        $free = self::money($paid)->plus($paidLater)->minus($sent)->minus(self::money($amount))->plus($this->smallestOf($payment->currency_code));
        $isTooMuch = static fn (Collection $records): bool => Money::sum($records->map(static fn (RecordedAnotherWay $record): Money => $record->amount))->compareTo($free) >= 0;
        // More than is left whatever the records say is the gateway's own refusal to make.
        if (!$isTooMuch($recorded) || $isTooMuch(collect())) {
            return new MaySendBack(paymentId: $paymentId);
        }

        $said = Schema::hasTable(self::TABLE) ? $said : null;
        $corrected = $recorded->filter(static fn (RecordedAnotherWay $record): bool => !$record->isInTheWallet && in_array($record->name, $said?->records ?? [], true));
        $refusal = match (true) {
            $isTooMuch($recorded->where('isInTheWallet', true)) => self::IN_THE_WALLET,
            $isTooMuch($recorded->diffKeys($corrected)) => self::ON_RECORD,
            default => null,
        };

        return new MaySendBack(
            paymentId: $paymentId,
            refusal: $refusal,
            recorded: $recorded->values()->all(),
            corrected: $refusal === null ? $corrected->values()->all() : [],
            said: $said,
        );
    }

    /** Corrects the records, in the transaction that stores the refund and only once nothing else refuses it. Without its line in the trail none of it stands. */
    public function correct(MaySendBack $judged): void
    {
        foreach ($judged->corrected as $record) {
            MoneyNotHandedOver::query()->create([
                'order_id' => $record->orderId, 'source_type' => $record->what->type, 'source_id' => $record->what->id, 'way' => $record->way,
                'amount' => $record->stored->toScale(self::PLACES), 'payment_id' => $judged->paymentId, 'reason' => $judged->said->reason, 'admin_id' => $judged->said->by,
            ]);
            match ($record->what->type) {
                GivenBack::ON_CANCELLATION => $this->waitsAgain($record),
                GivenBack::BY_THE_DESK => DB::table('refund_transactions')->where('refund_id', $record->what->id)->update(['payment_method' => WhatAnOrderGaveBack::DIGITALLY_PAID]),
                // The word of an edit for money given by hand is its word for the gateway as well, so the record stays and the mark tells it.
                default => null,
            };
            if (Schema::hasTable('order_payment_returns')) {
                DB::table('order_payment_returns')->where(['source_type' => $record->what->type, 'source_id' => $record->what->id])->update(['gateway_amount' => DB::raw('amount')]);
            }
            $this->audit->recordOrFail(
                action: 'order.money_was_not_handed_over',
                subject: ['type' => 'order', 'id' => $record->orderId],
                before: ['record' => $record->name, 'way' => $record->way, 'amount' => $record->stored->toFloat()],
                after: ['way' => WhatAnOrderGaveBack::DIGITALLY_PAID],
                context: ['reason' => $judged->said->reason, 'payment_id' => $judged->paymentId, 'admin_id' => $judged->said->by],
                country: DB::table('orders')->where('id', $record->orderId)->value('storefront_country'),
            );
        }
    }

    /** The order comes back to the list of those whose customer waits, and the platform holds its money again until somebody takes it off. */
    private function waitsAgain(RecordedAnotherWay $record): void
    {
        CancellationReturn::query()->where('order_id', $record->orderId)->update(['way' => MoneyOwedAfterACancellation::NOT_HANDED_OVER]);
        $this->moneyHeld->add(order: Order::query()->withoutGlobalScopes()->findOrFail($record->orderId), amount: $record->stored->toFloat());
    }

    /**
     * @param array<string, mixed> $order
     * @return list<array{what: GivenBack, orderId: int, way: string, stored: Money, isInTheWallet: bool}>
     */
    private function writtenOn(array $order): array
    {
        $record = static fn (GivenBack $what, string $way, mixed $stored, bool $isInTheWallet): array => [
            'what' => $what, 'orderId' => (int) $order['id'], 'way' => $way, 'stored' => self::money($stored), 'isInTheWallet' => $isInTheWallet,
        ];
        $marked = Schema::hasTable(self::TABLE) ? MoneyNotHandedOver::query()->where('order_id', $order['id'])->get()->map(static fn (MoneyNotHandedOver $mark): string => $mark->source_type . '-' . $mark->source_id) : collect();
        $records = [];

        foreach (WhatAnOrderGaveBack::eachTimeOn(orderId: $order['id'], customerId: null) as ['what' => $what, 'stored' => $stored, 'by' => $by]) {
            $isInTheWallet = in_array($by, [WhatAnOrderGaveBack::INTO_THE_WALLET, ...WhatAnOrderStillHolds::WALLET_METHODS], true);
            if ($what->type !== GivenBack::ON_CANCELLATION && ($isInTheWallet || in_array($by, [self::CASH, WhatAnOrderGaveBack::BY_HAND], true))
                && !$marked->contains($what->type . '-' . $what->id)) {
                $records[] = $record($what, (string) $by, $stored->toScale(self::PLACES), $isInTheWallet);
            }
        }

        $byHand = Schema::hasTable('cancellation_returns') ? CancellationReturn::query()->where('order_id', $order['id'])->first() : null;
        $isByHand = in_array($byHand?->way, MoneyOwedAfterACancellation::GIVEN_BY_HAND, true);
        $inTheWallet = self::money($this->onCancellation->forOrder($order))->minus(self::money($isByHand ? $byHand->amount : 0));
        if ($inTheWallet->isPositive()) {
            $records[] = $record(GivenBack::onCancellation($order['id']), MoneyOwedAfterACancellation::INTO_THE_WALLET, $inTheWallet->toScale(self::PLACES), true);
        }
        if (in_array($byHand?->way, [MoneyOwedAfterACancellation::IN_CASH, MoneyOwedAfterACancellation::BY_BANK_TRANSFER], true) && $byHand->amount > 0) {
            $records[] = $record(GivenBack::onCancellation($order['id']), $byHand->way, $byHand->amount, false);
        }

        return $records;
    }

    private function smallestOf(?string $currency): Money
    {
        $places = $this->currencies->decimalsOf(currencyCode: (string) $currency);

        return Money::of($places === 0 ? '1' : '0.' . str_repeat('0', $places - 1) . '1');
    }

    private static function money(string|int|float|null $amount): Money
    {
        return Money::of(DecimalAmount::canonical($amount) ?? 0);
    }
}
