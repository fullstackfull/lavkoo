<?php

namespace App\Services\PlatformAdmin;

use App\Enums\PlatformAdmin\AlertCondition;
use App\Enums\PlatformAdmin\AlertEntity;
use App\Services\Marketplace\ShopIssueCounts;

/**
 * One market's lists under the condition an alert was raised for: the orders, products and shops the alert counted, and nothing near them.
 *
 * Each condition is read where its figure is made -- the stock and the waiting orders by the query that counts them, the stuck payments, the failed
 * webhooks and the shops' issues by the reader that counts them -- over the days that figure was counted over. The lists of the API and the
 * entities of one alert both read here, so what an alert names and what the list it opens shows cannot differ.
 */
final class PlatformConditionedLists
{
    public function __construct(
        private readonly PlatformMarketFigures $figures,
        private readonly PlatformStuckPayments $stuckPayments,
        private readonly PlatformWebhookFailures $webhookFailures,
        private readonly ShopIssueCounts $shopIssues,
        private readonly PlatformAlertHealthFigures $healthFigures,
    ) {
    }

    /** The days a condition of the orders list is read over: the backlog's for the orders that wait, and otherwise the ones the health alerts are counted over. */
    public function windowOf(AlertCondition $condition): PlatformWindow
    {
        return $condition === AlertCondition::PendingTooLong ? $this->figures->backlogRange() : $this->healthFigures->window();
    }

    /** @return array{rule: string, via: string} how the orders under a condition were put in their market */
    public function attributionOfOrders(AlertCondition $condition): array
    {
        return $condition === AlertCondition::PendingTooLong ? PlatformMarketFigures::ORDER_ATTRIBUTION : PlatformMarketFigures::RECORDED_ORDER_ATTRIBUTION;
    }

    /** @return array{orders: list<array{id: int, status: string, placed_at: ?string, lines: int, legal_entity_id: ?int}>, has_more: bool} */
    public function orders(string $market, AlertCondition $condition, int $offset, int $limit, ?int $id = null): array
    {
        if ($condition === AlertCondition::PendingTooLong) {
            return $this->figures->ordersPendingTooLong(market: $market, offset: $offset, limit: $limit, id: $id);
        }

        return $this->figures->ordersNamed(
            market: $market,
            ids: $this->ordersNamedBy(condition: $condition, market: $market),
            offset: $offset,
            limit: $limit,
            id: $id,
        );
    }

    /** @return array{products: list<array<string, mixed>>, has_more: bool} */
    public function products(string $market, AlertCondition $condition, int $offset, int $limit): array
    {
        return $this->figures->productsOfMarket(market: $market, offset: $offset, limit: $limit, narrowing: new PlatformListNarrowing(condition: $condition));
    }

    /** @return array{sellers: list<array<string, mixed>>, has_more: bool, in_house_products: int} */
    public function sellers(string $market, AlertCondition $condition, int $offset, int $limit, ?int $id = null): array
    {
        return $this->figures->sellersOfMarket(
            market: $market,
            offset: $offset,
            limit: $limit,
            named: $this->shopsNamedBy(condition: $condition, market: $market),
            id: $id,
        );
    }

    /** How many entities a condition holds where the reader of its figure names them one by one, or null where the figure is their number already. */
    public function numberNamedBy(AlertEntity $kind, AlertCondition $condition, string $market): ?int
    {
        return match (true) {
            $kind === AlertEntity::Seller => count($this->shopsNamedBy(condition: $condition, market: $market)),
            $kind === AlertEntity::Order && $condition !== AlertCondition::PendingTooLong => count($this->ordersNamedBy(condition: $condition, market: $market)),
            default => null,
        };
    }

    /** @return list<int> */
    private function ordersNamedBy(AlertCondition $condition, string $market): array
    {
        $window = $this->windowOf(condition: $condition);

        return match ($condition) {
            AlertCondition::PaymentStuck => $this->stuckPayments->ordersOf(market: $market, window: $window),
            AlertCondition::WebhookFailed => $this->webhookFailures->ordersOf(market: $market, window: $window),
        };
    }

    /** @return list<int> */
    private function shopsNamedBy(AlertCondition $condition, string $market): array
    {
        $window = $this->healthFigures->window();

        return match ($condition) {
            AlertCondition::OpenIssue => $this->shopIssues->shopsWithOpenIssues(market: $market),
            AlertCondition::AwaitingApproval => $this->shopIssues->shopsWithPendingApprovals(market: $market),
            AlertCondition::WebhookFailed => $this->shopIssues->shopsWithFailedDeliveries(market: $market, from: $window->startsAt(), before: $window->endsBefore()),
        };
    }
}
