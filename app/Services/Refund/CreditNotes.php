<?php

namespace App\Services\Refund;

use App\Models\MyFatoorahRefund;
use App\Models\Order;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Storefront\CompanyNumberSeries;
use App\Services\Storefront\InvoiceNumberAllocator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * The credit notes of an order: one for each time its money was given back after it was invoiced, numbered in the series of the company that sold it (R-018,
 * i:859).
 *
 * A note is issued directly after the money it is of has been given ({@see afterMoneyWasGivenBack()}) and is printed behind the invoice, on every copy of it.
 * Whoever opens an invoice issues what is still missing, so a note that failed at the refund is not lost.
 *
 * Three things are noted: a refund marked paid at any desk, a cancellation that paid the wallet, and a refund an operator sent through the gateway beside both.
 * The return of an EDIT is not: the invoice of an edited order is printed again under its number with the lower amounts, and a note would take the same money
 * off a second time.
 *
 * What is the owner's: the switch and the format (`gcc.invoice.credit_notes`), which has no default for the reason {@see InvoiceNumberAllocator} gives. Whether
 * a note must also state the tax it takes back, and in which shape, is a tax adviser's to say for each country, so it states the amount and no tax.
 */
final class CreditNotes
{
    public const TABLE = 'legal_entity_credit_notes';

    public const BY_THE_GATEWAY = 'gateway';

    /** Two rows are one money when they differ by less than this, in the money of the invoice. */
    private const TOLERANCE = 0.005;

    public function __construct(
        private readonly CompanyNumberSeries $series,
        private readonly InvoiceNumberAllocator $invoices,
    ) {
    }

    /**
     * Issues the notes of an order once the transaction that gave its money back has committed, and at once outside of one.
     *
     * The money has moved by then, so a note that cannot be written is reported and nothing is refused for it.
     */
    public function afterMoneyWasGivenBack(int|string|null $orderId): void
    {
        if ($orderId === null || !$this->isUsable()) {
            return;
        }

        DB::afterCommit(function () use ($orderId): void {
            try {
                $order = Order::withoutGlobalScopes()->find($orderId);

                if ($order !== null) {
                    $this->issue($order);
                }
            } catch (Throwable $failure) {
                report($failure);
            }
        });
    }

    /**
     * Every note of this order, oldest first, with those that were still missing issued now.
     *
     * @return Collection<int, object>
     */
    public function issue(mixed $order): Collection
    {
        $orderId = (int) data_get($order, 'id');
        $series = $this->series->keyOf($order);
        $format = $this->series->formatOf('gcc.invoice.credit_notes.format');

        if ($orderId <= 0 || $series === null || $format === null || !$this->isUsable()) {
            return collect();
        }

        $invoiceNumber = $this->invoices->of($order);

        if ($invoiceNumber === null) {
            return collect();
        }

        $issued = $this->of($orderId);

        foreach ($this->stillWithoutANote(order: $order, issued: $issued) as $given) {
            $this->series->take(
                table: self::TABLE,
                paper: ['source_type' => $given['type'], 'source_id' => $given['id']],
                series: $series,
                format: $format,
                order: $order,
                dated: now(),
                andWrite: [
                    'order_id' => $orderId,
                    'invoice_number' => $invoiceNumber,
                    'amount' => $given['amount'],
                    'currency' => $given['currency'],
                ],
            );
        }

        return $this->of($orderId);
    }

    /** @return Collection<int, object> */
    private function of(int $orderId): Collection
    {
        return DB::table(self::TABLE)->where('order_id', $orderId)->orderBy('id')->get();
    }

    /**
     * @param Collection<int, object> $issued
     *
     * @return list<array{type: string, id: int, amount: string, currency: string, by: ?string}>
     */
    private function stillWithoutANote(mixed $order, Collection $issued): array
    {
        $isIssued = static fn (array $given): bool => $issued->contains(
            static fn (object $note): bool => $note->source_type === $given['type'] && (int) $note->source_id === $given['id'],
        );
        $decided = $this->decidedByThePlatform($order);
        $sent = $this->sentWithoutARefundRequest((int) data_get($order, 'id'));

        // A desk that marks a refund `digitally_paid` and a gateway refund that names no request are one money when they are of one amount: the operator sent it
        // on the gateway's screen and then wrote it down on the desk's. Whichever has a note keeps it, and it is the desk's where neither has one.
        foreach ($decided as $place => $decision) {
            $same = $decision['by'] !== WhatAnOrderGaveBack::DIGITALLY_PAID ? null : $sent->search(
                static fn (array $refund): bool => $refund['currency'] === $decision['currency']
                    && abs((float) $refund['amount'] - (float) $decision['amount']) < self::TOLERANCE,
            );

            if (!is_int($same)) {
                continue;
            }

            if ($isIssued($sent[$same])) {
                unset($decided[$place]);
            }
            $sent->forget($same);
        }

        return array_values(array_filter(
            [...$decided, ...$sent],
            static fn (array $given): bool => (float) $given['amount'] > 0.0 && !$isIssued($given),
        ));
    }

    /**
     * What the desk and a cancellation gave back, in the money the order was sold in.
     *
     * @return list<array{type: string, id: int, amount: string, currency: string, by: ?string}>
     */
    private function decidedByThePlatform(mixed $order): array
    {
        $customerId = data_get($order, 'is_guest') ? null : data_get($order, 'customer_id');
        $currency = orderCurrencyCode($order);

        return collect(WhatAnOrderGaveBack::eachTimeOn(orderId: data_get($order, 'id'), customerId: $customerId))
            ->reject(static fn (array $time): bool => $time['what']->type === GivenBack::ON_AN_EDIT)
            ->map(static fn (array $time): array => [
                'type' => $time['what']->type,
                'id' => $time['what']->id,
                'amount' => (string) Money::of(orderAmount(order: $order, amount: $time['stored']->toFloat())),
                'currency' => $currency,
                'by' => $time['by'],
            ])
            ->values()
            ->all();
    }

    /**
     * What an operator sent back through the gateway without a refund request it could be filed under. Only what the gateway has carried out: one that is still
     * asked for may be declined.
     *
     * @return Collection<int, array{type: string, id: int, amount: string, currency: string, by: ?string}>
     */
    private function sentWithoutARefundRequest(int $orderId): Collection
    {
        return !Schema::hasTable('myfatoorah_refunds') ? collect() : DB::table('myfatoorah_refunds')
            ->where('order_id', $orderId)
            ->whereNull('refund_request_id')
            ->where('status', MyFatoorahRefund::STATUS_EXECUTED)
            ->orderBy('id')
            ->get(['id', 'amount', 'currency'])
            ->map(static fn (object $refund): array => [
                'type' => self::BY_THE_GATEWAY,
                'id' => (int) $refund->id,
                'amount' => (string) $refund->amount,
                'currency' => strtoupper((string) $refund->currency),
                'by' => null,
            ]);
    }

    private function isUsable(): bool
    {
        return (bool) config('gcc.invoice.credit_notes.enabled', false) && Schema::hasTable(self::TABLE);
    }
}
