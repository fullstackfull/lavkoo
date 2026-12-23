<?php

namespace App\Services\Pos;

use App\Services\AuditLogger;
use App\Services\Marketplace\SellerPrincipal;
use Illuminate\Support\Facades\DB;

/**
 * Writes off a till sale the seller app could not send (K-06/K-12, `k:468`).
 *
 * A sale that waits on a phone is the only record of money taken at the counter. Until it is two days old whoever took it may remove it; after that
 * it is the shop's to account for, and only the owner, or somebody the owner gave {@see self::PERMISSION}, takes it off the phone.
 *
 * The write-off CLAIMS the sale's key and does not merely read it: a replay of the same sale may be running, and the unique key lets one of the two
 * win. The audit line is written in the same transaction and is required, so a sale never leaves a phone without a line that says who let it go.
 * The amount, the way the phone wrote it and the moment are what the phone says; nothing here moves money, because the server never had this sale.
 */
class UnsentSaleWriteOff
{
    public const PERMISSION = 'unsent_sales.write_off';

    public const AUDIT_ACTION = 'pos.unsent_sale_written_off';

    public function __construct(
        private readonly PosSaleKeys $keys,
        private readonly AuditLogger $audit,
    ) {
    }

    public static function isOn(): bool
    {
        return filter_var(config('gcc.seller.unsent_sales_can_be_written_off', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param array{amount: float, amount_as_shown: string|null, taken_at: string|null, taken_by_staff_id: int|null, reason: string} $sale
     * @return int|null the order the sale was recorded as after all, or null when it is written off, by this request or by an earlier one
     */
    public function writeOff(SellerPrincipal $by, string $key, array $sale, ?string $market): ?int
    {
        return AuditLogger::whileLinesAreRequired(fn (): ?int => DB::transaction(function () use ($by, $key, $sale, $market): ?int {
            if (!$this->keys->claim(sellerId: $by->sellerId(), key: $key)) {
                return $this->keys->orderOf(sellerId: $by->sellerId(), key: $key, lock: true);
            }

            $this->audit->record(
                action: self::AUDIT_ACTION,
                subject: ['type' => 'seller', 'id' => $by->sellerId()],
                after: $sale,
                context: ['sale_key' => $key],
                country: $market,
            );

            return null;
        }, attempts: 3));
    }
}
