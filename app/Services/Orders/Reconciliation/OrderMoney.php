<?php

namespace App\Services\Orders\Reconciliation;

/** One order as this report reads it: its amounts as numbers, and the market and the currency they are in. */
final readonly class OrderMoney
{
    private const CASH_ON_DELIVERY = 'cash_on_delivery';

    private const OFFLINE = 'offline_payment';

    private const WALLET_METHODS = ['pay_by_wallet', 'wallet', 'wallet_payment'];

    /** @param array<string, mixed> $row */
    private function __construct(private array $row, public int $id, public string $market, public string $currency, public bool $namesItsCurrency)
    {
    }

    /** @param array<string, mixed> $row */
    public static function from(array $row, string $baseCurrency): self
    {
        $named = strtoupper(trim((string) ($row['currency_code'] ?? '')));

        return new self(
            row: $row,
            id: (int) $row['id'],
            market: strtoupper(trim((string) ($row['storefront_country'] ?? ''))),
            currency: $named !== '' ? $named : $baseCurrency,
            namesItsCurrency: $named !== '',
        );
    }

    public function amount(string $column): float
    {
        return (float) ($this->row[$column] ?? 0);
    }

    public function text(string $column): string
    {
        return trim((string) ($this->row[$column] ?? ''));
    }

    /** What the order costs once everything an edit left open is settled: an edit of a paid order leaves the old total and records what is due or owed back. */
    public function costs(): float
    {
        return $this->amount('order_amount') + $this->amount('edit_due_amount') - $this->amount('edit_return_amount');
    }

    public function isPaid(): bool
    {
        return $this->text('payment_status') === 'paid';
    }

    public function isDelivered(): bool
    {
        return $this->text('order_status') === 'delivered';
    }

    /** The money arrives with the goods, or by a transfer: the transaction row is written on delivery and holds the whole order. */
    public function isCollectedOnDelivery(): bool
    {
        return in_array($this->text('payment_method'), [self::CASH_ON_DELIVERY, self::OFFLINE], true);
    }

    public function isATillSale(): bool
    {
        return $this->text('order_type') === 'POS';
    }

    public function isFromAMarketplace(): bool
    {
        return $this->text('payment_method') === (string) config('sales_channels.dispatch.payment_method', 'marketplace_prepaid');
    }

    /** Who judges how this order was paid, or null for an order a gateway was asked to charge. */
    public function paidWithoutAGateway(): ?NotJudged
    {
        return match (true) {
            $this->isFromAMarketplace() => NotJudged::Marketplace,
            $this->isATillSale() => NotJudged::Till,
            $this->text('payment_method') === self::CASH_ON_DELIVERY => NotJudged::CashOnDelivery,
            $this->text('payment_method') === self::OFFLINE => NotJudged::OfflineTransfer,
            in_array($this->text('payment_method'), self::WALLET_METHODS, true) => NotJudged::Wallet,
            default => null,
        };
    }
}
