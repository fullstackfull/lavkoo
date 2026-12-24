<?php

namespace Tests\Support\Concurrency;

use App\Services\Marketplace\PayoutService;
use App\Services\Marketplace\SettlementEngine;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/**
 * What a worker process does when a shop is paid twice at one instant (tests/Feature/Concurrency/TwoPayoutsOfOneShopAtOnceTest.php).
 *
 * After the first sum it reads out of the ledger inside the transaction the worker pauses, so both workers have seen the same balance before either of
 * them writes, unless the second one is made to wait for the first.
 */
final class SellerPayoutOperations
{
    /**
     * @param array{seller_id: int, amount: float, hold_microseconds?: int, chains_apart?: bool} $args
     * @return array{ok: bool, reason: string|null}
     */
    public static function request(array $args): array
    {
        config(['gcc.ledgers.keyed_by_entity_and_currency' => (bool) ($args['chains_apart'] ?? false)]);
        self::pauseAfterTheFirstBalanceReadInATransaction(microseconds: (int) ($args['hold_microseconds'] ?? 0));

        $result = app(PayoutService::class)->requestPayout(sellerId: (int) $args['seller_id'], amount: (float) $args['amount']);

        return ['ok' => $result['ok'], 'reason' => $result['reason'] ?? null];
    }

    /**
     * The same moment, from the other channel that pays a shop. It starts a little later, while the payout has read the balance and not yet reserved it.
     *
     * @param array{seller_id: int, delay_microseconds?: int} $args
     * @return array{net: float|null}
     */
    public static function settle(array $args): array
    {
        usleep((int) ($args['delay_microseconds'] ?? 0));
        $settlement = app(SettlementEngine::class)->calculate(sellerId: (int) $args['seller_id']);

        return ['net' => $settlement === null ? null : (float) $settlement->net_amount];
    }

    private static function pauseAfterTheFirstBalanceReadInATransaction(int $microseconds): void
    {
        $paused = false;

        DB::listen(static function (QueryExecuted $query) use (&$paused, $microseconds): void {
            if ($paused || DB::transactionLevel() === 0 || !str_contains($query->sql, 'SUM(credit)')) {
                return;
            }

            $paused = true;
            usleep($microseconds);
        });
    }
}
