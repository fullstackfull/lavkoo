<?php

namespace App\Services\Marketplace;

use App\Models\ApprovalRequest;
use App\Models\SellerSlaBreach;
use App\Models\SellerWebhookDelivery;
use Carbon\CarbonInterface;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How many issues of the shops each market has open, for a monitor to report (L-09).
 *
 * It lives here, beside `SellerMarketScope`, and NOT in the platform-admin area, for a reason the platform admin's own guard states: nothing
 * under `App\Services\PlatformAdmin` may name the seller world at all (`ReverseIsolationTest`), because that area has an identity of its own
 * and must never be able to reach a seller's credentials or sign in through the seller guard. Counting shop issues is honest monitoring data
 * rather than a credential, but the rule that keeps the two apart is worth more than the convenience of breaking it, so the platform monitor
 * asks this for counts and never touches a shop itself.
 *
 * **Which market an issue is in.** The shop's, and only when the shop is granted exactly one (`SellerMarketScope::soleMarketOfShop()`). A shop
 * granted several belongs to no single market, and a shop granted none is not narrowed at all; both are counted under the empty key, which the
 * monitor reports apart. Putting them under the first market found would be a number somebody acts on.
 *
 * **Both figures are backlogs, not windows.** An SLA breach is open until somebody clears it and an approval is pending until somebody decides
 * it; neither is bounded by the window a monitor was asked for. The one request that stops waiting by itself is a change of the panel, which
 * names the moment it lapses, and a lapsed one is no backlog because nobody can decide it any more. A webhook that was never accepted is the
 * third figure and is about a window: nothing ever closes that row, so without one it would only grow.
 *
 * **A count and the shops behind it are one read.** Each figure is counted shop by shop, and the shops an alert leads to are the ones that count
 * was made of, so the list an operator opens cannot differ from the number that sent them there.
 *
 * None of the tables has a create migration in this repository -- they arrive with the installation dump -- so an installation without them reads
 * zero rather than failing, which is the truth about it.
 */
#[Scoped]
final class ShopIssueCounts
{
    private const BREACHES = 'seller_sla_breaches';

    private const APPROVALS = 'approval_requests';

    private const DELIVERIES = 'seller_webhook_deliveries';

    /** What `requested_by_type` says of an approval a shop asked for. */
    private const ASKED_BY_A_SHOP = 'seller';

    /** The key the counts of "no single market" are kept under. */
    private const NO_MARKET = '';

    /** The key of what no shop is behind. */
    private const NO_SHOP = '';

    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

    /**
     * Shop issues nobody has cleared, by market.
     *
     * @return array<string, int> keyed by market code, with the empty string for the shops no single market owns
     */
    public function openIssuesByMarket(): array
    {
        return $this->addedUpByMarket(perShop: $this->openIssuesPerShop());
    }

    /** @return list<int> the shops of ONE market behind that figure, the one with most of its issues open first */
    public function shopsWithOpenIssues(string $market): array
    {
        return $this->shopsOfMarket(market: $market, perShop: $this->openIssuesPerShop());
    }

    /**
     * Approval requests nobody has decided, by the market of the shop that asked for one.
     *
     * @return array<string, int>
     */
    public function pendingApprovalsByMarket(): array
    {
        return $this->addedUpByMarket(perShop: $this->pendingApprovalsPerShop());
    }

    /** @return list<int> the shops of ONE market behind that figure, the one waiting for most decisions first */
    public function shopsWithPendingApprovals(string $market): array
    {
        return $this->shopsOfMarket(market: $market, perShop: $this->pendingApprovalsPerShop());
    }

    /**
     * Events a shop asked to be told about and whose endpoint never accepted, given up on after the last attempt, by the market of the shop.
     *
     * @return array<string, int>
     */
    public function failedDeliveriesByMarket(CarbonInterface $from, CarbonInterface $before): array
    {
        return $this->addedUpByMarket(perShop: $this->failedDeliveriesPerShop(from: $from, before: $before));
    }

    /** @return list<int> the shops of ONE market behind that figure, the one missing most events first */
    public function shopsWithFailedDeliveries(string $market, CarbonInterface $from, CarbonInterface $before): array
    {
        return $this->shopsOfMarket(market: $market, perShop: $this->failedDeliveriesPerShop(from: $from, before: $before));
    }

    /** @return array<int|string, int> keyed by shop, with the empty string for a breach that names none */
    private function openIssuesPerShop(): array
    {
        if (!Schema::hasTable(self::BREACHES)) {
            return [];
        }

        return DB::table(self::BREACHES)
            ->where('status', SellerSlaBreach::STATUS_OPEN)
            ->groupBy('seller_id')
            ->selectRaw('seller_id, COUNT(*) as breaches')
            ->pluck('breaches', 'seller_id')
            ->map(static fn (mixed $breaches): int => (int) $breaches)
            ->all();
    }

    /**
     * A request is a shop's only when `requested_by_type` says a shop asked for it. Administrator ids and shop ids are separate sequences, so
     * reading the id alone would put an administrator's request in the market of whichever shop happens to carry that id.
     *
     * @return array<int|string, int> keyed by shop, with the empty string for the requests no shop asked for
     */
    private function pendingApprovalsPerShop(): array
    {
        if (!Schema::hasTable(self::APPROVALS)) {
            return [];
        }

        return ApprovalRequest::query()
            ->waiting()
            ->toBase()
            ->select(['requested_by', 'requested_by_type'])
            ->get()
            ->countBy(static fn (object $row): string => $row->requested_by_type === self::ASKED_BY_A_SHOP ? (string) $row->requested_by : self::NO_SHOP)
            ->all();
    }

    /** @return array<int|string, int> keyed by shop */
    private function failedDeliveriesPerShop(CarbonInterface $from, CarbonInterface $before): array
    {
        if (!Schema::hasTable(self::DELIVERIES)) {
            return [];
        }

        return DB::table(self::DELIVERIES)
            ->where('status', SellerWebhookDelivery::STATUS_FAILED)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $before)
            ->groupBy('seller_id')
            ->selectRaw('seller_id, COUNT(*) as deliveries')
            ->pluck('deliveries', 'seller_id')
            ->map(static fn (mixed $deliveries): int => (int) $deliveries)
            ->all();
    }

    /**
     * @param array<int|string, int> $perShop
     *
     * @return array<string, int>
     */
    private function addedUpByMarket(array $perShop): array
    {
        $counts = [];

        foreach ($perShop as $shop => $counted) {
            $market = $this->marketOfShop($shop);
            $counts[$market] = ($counts[$market] ?? 0) + $counted;
        }

        return $counts;
    }

    /**
     * @param array<int|string, int> $perShop
     *
     * @return list<int>
     */
    private function shopsOfMarket(string $market, array $perShop): array
    {
        $shops = array_filter($perShop, fn (int|string $shop): bool => $this->marketOfShop($shop) === $market, ARRAY_FILTER_USE_KEY);

        // The key breaks a tie, so that two pages of one list hold every shop once.
        uksort($shops, static fn (int $one, int $other): int => [$shops[$other], $one] <=> [$shops[$one], $other]);

        return array_keys($shops);
    }

    private function marketOfShop(int|string $shop): string
    {
        return $shop === self::NO_SHOP ? self::NO_MARKET : (string) ($this->markets->soleMarketOfShop(sellerId: $shop) ?? self::NO_MARKET);
    }
}
