<?php

namespace Tests\Support\Concurrency;

use App\Enums\Wallet\MarketBalanceKind;
use App\Services\Customer\CustomerPointsWriter;
use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\WalletPosting;
use App\Services\Storefront\LedgerOrigin;
use App\Services\Wallet\CustomerMarketBalances;

/**
 * What a worker process does in the market account concurrency test: one credit to one customer's account in one market, through the
 * service, with the key on in that process.
 *
 * The interleaving this exists for is the FIRST movement a market ever sees. Two writers then arrive at an account that is not there yet,
 * and whether they queue or kill each other is a property of the engine's locking, not of PHP: a locking read that misses holds the gap of
 * the unique key rather than a record, and two inserts into each other's gap deadlock. SQLite cannot show it — its in-memory database is
 * private to one process — so this only ever runs on the real engines.
 */
final class MarketAccountOperations
{
    /**
     * @param array{kind: string, customer: int, market: string, amount: float, hold_microseconds?: int} $args
     * @return array{applied: bool, refusal: string|null, amount: float, pid: int}
     */
    public static function credit(array $args): array
    {
        self::switchTheAccountsOn();
        usleep((int) ($args['hold_microseconds'] ?? 0));

        $change = app(CustomerMarketBalances::class)->credit(
            kind: MarketBalanceKind::from((string) $args['kind']),
            customerId: (int) $args['customer'],
            market: (string) $args['market'],
            amount: (float) $args['amount'],
        );

        return ['applied' => $change->applied, 'refusal' => $change->refusal?->value, 'amount' => $change->amount, 'pid' => getmypid()];
    }

    /**
     * One movement of an order through the writer everything on the platform uses, with Kuwait keeping its own account: `amount` is taken when it is
     * below zero.
     *
     * @param array{kind: string, customer: int, order: int, amount: float} $args
     */
    public static function writeOfAnOrder(array $args): bool
    {
        self::switchTheAccountsOn();
        config([
            'gcc.storefronts.countries.KW.active' => true,
            'gcc.storefronts.market_accounts.answers_for' => ['KW'],
            'gcc.storefronts.market_accounts.writes_for' => ['KW'],
        ]);
        $origin = LedgerOrigin::order(id: (int) $args['order']);
        $amount = (float) $args['amount'];

        if (MarketBalanceKind::from((string) $args['kind']) === MarketBalanceKind::Loyalty) {
            return CustomerPointsWriter::write((int) $args['customer'], (string) $args['order'], 0, 'order_place', $origin, pointsOfTheOrder: (int) $amount);
        }

        return CustomerWalletWriter::write(
            customerId: (int) $args['customer'],
            posting: WalletPosting::ofAStoredFigure(transactionType: $amount < 0 ? 'order_place' : 'order_refund', amount: abs($amount), reference: 'race'),
            origin: $origin,
        ) !== false;
    }

    private static function switchTheAccountsOn(): void
    {
        config([
            'gcc.storefronts.enabled' => true,
            'gcc.storefronts.currency.enabled' => true,
            'gcc.storefronts.market_accounts.enabled' => true,
        ]);
    }
}
