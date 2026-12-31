<?php

namespace App\Services\PlatformAdmin\Management;

use App\Exceptions\PlatformAdminApiException;
use App\Models\Order;
use App\Services\Fulfillment\OrderPaymentStatusByHand;
use App\Services\Payments\WhoConfirmsAPayment;
use App\Services\PlatformAdmin\PlatformAdminPrincipal;

/** Confirms, from the phone, that the transfer a customer wrote down for an order arrived: the panel's own record, with its line in the audit. */
final class PlatformOfflinePayments
{
    public const NOT_A_TRANSFER = 'not_paid_by_transfer';

    public const ALREADY_CONFIRMED = 'already_confirmed';

    /** The balance of an edit may be owed another way than the transfer, and the panel shows the two beside each other. */
    public const HAS_A_BALANCE = 'has_a_balance_of_an_edit';

    private const NOTE = 'Marked as paid by admin from the management app';

    public function __construct(
        private readonly PlatformOrdersOfThePanel $orders,
        private readonly OrderPaymentStatusByHand $byHand,
    ) {
    }

    /** @return array{id: int, market: string, status: string, is_paid: bool, total: string, said: list<array{name: string, value: string}>, note: ?string, stamp: string, is_possible: bool, why_not: ?string} */
    public function read(PlatformAdminPrincipal $principal, int $orderId): array
    {
        return $this->described(order: $this->orders->seenBy(principal: $principal, orderId: $orderId));
    }

    /**
     * @param string $stamp what the operator compared with the account: the amount and the words of the customer as they were read
     *
     * @return array{id: int, market: string, status: string, is_paid: bool, total: string, said: list<array{name: string, value: string}>, note: ?string, stamp: string, is_possible: bool, why_not: ?string}
     *
     * @throws PlatformAdminApiException
     */
    public function confirm(PlatformAdminPrincipal $principal, int $orderId, string $stamp): array
    {
        $order = $this->orders->seenBy(principal: $principal, orderId: $orderId, forWriting: true);

        if (($whyNot = $this->whyNot(order: $order)) !== null) {
            throw PlatformAdminApiException::notPossible(reason: $whyNot);
        }

        if (!hash_equals($this->stampOf(order: $order), $stamp)) {
            throw PlatformAdminApiException::changedMeanwhile(what: 'order_payment', current: $this->stampOf(order: $order));
        }

        $this->byHand->receiveAll(orderId: $orderId, note: self::NOTE);

        return $this->described(order: $order->refresh());
    }

    private function whyNot(Order $order): ?string
    {
        return match (true) {
            $order->payment_method !== WhoConfirmsAPayment::TRANSFER => self::NOT_A_TRANSFER,
            $order->payment_status === 'paid' => self::ALREADY_CONFIRMED,
            !in_array($order->order_status, PlatformOrderSteps::STEPS, true) => PlatformOrderEnding::IS_OVER,
            (float) $order->edit_due_amount > 0 => self::HAS_A_BALANCE,
            default => null,
        };
    }

    /** @return list<array{name: string, value: string}> */
    private function saidBy(Order $order): array
    {
        $said = $order->offlinePayments?->payment_info;

        return collect(is_array($said) ? $said : [])
            ->filter(static fn (mixed $value): bool => is_scalar($value) && $value !== '')
            ->map(static fn (mixed $value, string|int $name): array => ['name' => ucfirst(trim(str_replace('_', ' ', (string) $name))), 'value' => (string) $value])
            ->values()
            ->all();
    }

    private function stampOf(Order $order): string
    {
        return sha1(json_encode([(string) $order->order_amount, $this->saidBy(order: $order), $order->payment_status]));
    }

    /** @return array{id: int, market: string, status: string, is_paid: bool, total: string, said: list<array{name: string, value: string}>, note: ?string, stamp: string, is_possible: bool, why_not: ?string} */
    private function described(Order $order): array
    {
        $whyNot = $this->whyNot(order: $order);
        $isATransfer = $order->payment_method === WhoConfirmsAPayment::TRANSFER;

        return [
            'id' => (int) $order->id,
            'market' => $this->orders->marketOf(order: $order),
            'status' => (string) $order->order_status,
            'is_paid' => $order->payment_status === 'paid',
            'total' => orderMoney(order: $order, amount: $order->order_amount),
            'said' => $isATransfer ? $this->saidBy(order: $order) : [],
            'note' => $isATransfer ? $order->payment_note : null,
            'stamp' => $this->stampOf(order: $order),
            'is_possible' => $whyNot === null,
            'why_not' => $whyNot,
        ];
    }
}
