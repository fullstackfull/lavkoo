<?php

namespace App\Services\PlatformAdmin;

use App\Services\Fulfillment\Readiness\Staging\SqlDialect;
use App\Services\Storefront\PaymentStorefront;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The payments of sales that were started and never confirmed, by the market each belongs to (L-09).
 *
 * A payment is STUCK when it was started inside the window, is not marked paid and is older than half an hour -- long enough that a shopper still
 * typing their card number is not counted, short enough to see a gateway that has stopped calling back. A shopper who closed the tab leaves
 * exactly the same row, so this is a number to watch for a change in and never a count of failures.
 *
 * Two payments are for a sale: a checkout's, and what an edited order still owes ({@see PlatformPaymentOrigins} says whose market each is). A
 * top-up of a wallet is for none and is left out rather than guessed at.
 */
final class PlatformStuckPayments
{
    /** A payment older than this that is still unpaid is stuck. Shorter would count shoppers who are still typing. */
    public const STUCK_AFTER_MINUTES = 30;

    private const TABLE = 'payment_requests';

    public function __construct(
        private readonly PlatformMarkets $markets,
        private readonly PlatformPaymentOrigins $origins,
    ) {
    }

    /**
     * The window is what bounds the read: `payment_requests` carries no index on `created_at`.
     *
     * @return array<string, array{attempts: int, for_an_order: int}> by market code, with the empty string for payments that record no market;
     *                                                               `for_an_order` is how many of the attempts name an order that already stands
     */
    public function byMarket(PlatformWindow $window): array
    {
        if (!Schema::hasTable(self::TABLE)) {
            return [];
        }

        $counts = [];

        foreach ($this->checkoutsByMarket(window: $window) as $row) {
            $market = (string) $this->markets->normalise($row->market);
            $counts[$market] ??= ['attempts' => 0, 'for_an_order' => 0];
            $counts[$market]['attempts'] += (int) $row->attempts;
        }

        foreach ($this->paymentsOfEditedOrders(window: $window) as $payment) {
            $market = (string) $payment['market'];
            $counts[$market] ??= ['attempts' => 0, 'for_an_order' => 0];
            $counts[$market]['attempts']++;
            $counts[$market]['for_an_order'] += $payment['order_id'] === null ? 0 : 1;
        }

        return $counts;
    }

    /** @return list<int> the orders of ONE market that a stuck payment is for */
    public function ordersOf(string $market, PlatformWindow $window): array
    {
        if (!Schema::hasTable(self::TABLE)) {
            return [];
        }

        return $this->paymentsOfEditedOrders(window: $window)->where('market', $market)->pluck('order_id')->filter()->unique()->values()->all();
    }

    /** Checkouts are grouped where they are stored: every shopper who left a gateway's page is a row, and a busy market has thousands. */
    private function checkoutsByMarket(PlatformWindow $window): Collection
    {
        $recorded = SqlDialect::forDriver(driver: DB::connection()->getDriverName())->jsonText('additional_data', '$.' . PaymentStorefront::KEY);

        return $this->stuck(window: $window, attribute: PlatformPaymentOrigins::CHECKOUT)
            ->selectRaw("CASE WHEN json_valid(additional_data) THEN {$recorded} END AS market, COUNT(*) AS attempts")
            ->groupBy('market')
            ->get();
    }

    /** @return Collection<array-key, array{market: ?string, order_id: ?int}> */
    private function paymentsOfEditedOrders(PlatformWindow $window): Collection
    {
        return $this->origins->of(payments: $this->stuck(window: $window, attribute: PlatformPaymentOrigins::EDITED_ORDER)->get(['attribute', 'additional_data']));
    }

    private function stuck(PlatformWindow $window, string $attribute): Builder
    {
        $grace = CarbonImmutable::now()->subMinutes(self::STUCK_AFTER_MINUTES);

        return DB::table(self::TABLE)
            ->where('attribute', $attribute)
            ->where('is_paid', false)
            ->where('created_at', '>=', $window->startsAt())
            ->where('created_at', '<', $grace->min($window->endsBefore()));
    }
}
