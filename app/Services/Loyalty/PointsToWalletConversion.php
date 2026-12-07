<?php

namespace App\Services\Loyalty;

use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Models\WalletTransaction;
use App\Services\Storefront\LedgerOrigin;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Moves loyalty points into the wallet. The wallet is credited first and the points debited second, in one transaction, so the
 * conversion happens completely or not at all. The points debit checks the balance while the customer's row is locked, so two
 * conversions that overlap cannot both spend the same points.
 */
final class PointsToWalletConversion
{
    public function __construct(private readonly LoyaltyPointTransactionRepositoryInterface $loyaltyPointTransactionRepo)
    {
    }

    /**
     * @param Closure(LedgerOrigin): (WalletTransaction|false) $creditWallet credits the wallet through the write path the caller uses, naming the conversion it is half of
     * @return WalletTransaction|false the wallet entry the conversion created, or false when nothing was changed
     */
    public function convert(int|string $customerId, float|int $points, Closure $creditWallet): WalletTransaction|false
    {
        // One id for the two rows, minted here because this is where the pair is made and neither row exists when the other is written
        // (E-05). Both carry it, so a reader walks from the credit to the debit and back, and two conversions by one customer are told
        // apart -- which the points row's free-text `reference` could not do from the wallet side, where it is not written at all.
        $conversion = LedgerOrigin::conversion(id: (string) Str::uuid());

        try {
            return DB::transaction(function () use ($customerId, $points, $creditWallet, $conversion): WalletTransaction {
                $walletTransaction = $creditWallet($conversion);
                if ($walletTransaction === false) {
                    throw new PointsConversionRefused();
                }

                $debited = $this->loyaltyPointTransactionRepo->addLoyaltyPointTransaction(
                    userId: $customerId,
                    reference: $walletTransaction->transaction_id,
                    amount: $points,
                    transactionType: 'point_to_wallet',
                    origin: $conversion,
                );
                if (!$debited) {
                    throw new PointsConversionRefused();
                }

                return $walletTransaction;
            });
        } catch (PointsConversionRefused) {
            return false;
        }
    }
}
