<?php

namespace App\Services\Payments;

use ArrayAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * The register of auction commissions: which payment paid the commission of an auction product, and which paid it again.
 *
 * One auction product owes one commission. A gateway may report one confirmed payment more than once, and an owner may pay twice: two tabs, or a second try
 * while the first was on its way. The first payment is the commission. The same payment reported again is told it is done. A DIFFERENT payment is money
 * taken twice: it settles nothing, and it is kept here as `paid_again` with its amount, so that an administrator sees it and pays it back
 * ({@see \App\Services\Monitoring\Panels\PaymentsPanel}). A log line would not be a record of somebody's money.
 *
 * The claim is one insert under a unique key on the product, made before anything else and in the transaction of the work it allows. The hooks hold the
 * product's own row while they ask, so payments that arrive together are asked one after the other, and the key keeps a second claim out whoever writes it.
 * Work that fails takes its claim back with it.
 *
 * Until its migration has run there is nothing to claim in, and the add-on's own mark on the product decides; a second payment is then only logged.
 */
final class AuctionCommissionRegister
{
    public const TABLE = 'auction_commission_receipts';

    public const SETTLED = 'settled';

    public const PAID_AGAIN = 'paid_again';

    /**
     * Whether this payment is the one that settles the commission of the product. To be asked inside the transaction that records and credits it.
     *
     * @param bool $isGivenAlready whether the add-on marks the commission as given: one settled before this register existed, or by hand
     * @param string|null $referenceGiven the gateway's reference the add-on recorded with it
     */
    public function settles(ArrayAccess|array $payment, int $auctionProductId, float $commission, bool $isGivenAlready, ?string $referenceGiven): bool
    {
        if (!Schema::hasTable(self::TABLE)) {
            return $this->settlesByTheMark(payment: $payment, auctionProductId: $auctionProductId, isGivenAlready: $isGivenAlready, referenceGiven: $referenceGiven);
        }

        $entry = $this->entryOf(payment: $payment, auctionProductId: $auctionProductId, commission: $commission);

        if (!$isGivenAlready && $this->write(entry: $entry + ['settled_product_id' => $auctionProductId, 'state' => self::SETTLED])) {
            return true;
        }

        if (!$this->isTheOneThatSettled(payment: $payment, auctionProductId: $auctionProductId, referenceGiven: $referenceGiven)) {
            $this->write(entry: $entry + ['settled_product_id' => null, 'state' => self::PAID_AGAIN]);
        }

        return false;
    }

    /** Whether the commission of this product has been paid, so that a later refusal of another try does not say otherwise. */
    public function isSettled(int $auctionProductId): bool
    {
        return Schema::hasTable(self::TABLE) && DB::table(self::TABLE)->where('settled_product_id', $auctionProductId)->exists();
    }

    private function settlesByTheMark(ArrayAccess|array $payment, int $auctionProductId, bool $isGivenAlready, ?string $referenceGiven): bool
    {
        if ($isGivenAlready && $referenceGiven !== (string) ($payment['transaction_id'] ?? '')) {
            Log::warning('The commission of an auction product was paid again and has to be paid back', [
                'auction_product_id' => $auctionProductId,
                'payment_request_id' => (string) $payment['id'],
            ]);
        }

        return !$isGivenAlready;
    }

    private function isTheOneThatSettled(ArrayAccess|array $payment, int $auctionProductId, ?string $referenceGiven): bool
    {
        $settledBy = DB::table(self::TABLE)->where('settled_product_id', $auctionProductId)->value('payment_request_id');

        if ($settledBy !== null) {
            return (string) $settledBy === (string) $payment['id'];
        }

        return $referenceGiven !== null && $referenceGiven !== '' && $referenceGiven === (string) ($payment['transaction_id'] ?? '');
    }

    /** Writes the entry. False when the product or the payment has one already. */
    private function write(array $entry): bool
    {
        return DB::table(self::TABLE)->insertOrIgnore($entry) === 1;
    }

    private function entryOf(ArrayAccess|array $payment, int $auctionProductId, float $commission): array
    {
        return [
            'auction_product_id' => $auctionProductId,
            'payment_request_id' => (string) $payment['id'],
            'payer_id' => (string) $payment['payer_id'],
            'amount' => (float) ($payment['payment_amount'] ?? 0),
            'currency_code' => $payment['currency_code'] ?? null,
            'commission' => $commission,
            'payment_method' => $payment['payment_method'] ?? null,
            'transaction_ref' => $payment['transaction_id'] ?? null,
            'created_at' => now(),
        ];
    }
}
