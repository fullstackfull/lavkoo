<?php

namespace App\Services\PlatformAdmin;

use App\Services\Dashboard\DashboardPeriod;
use App\Services\Dashboard\FiguresInMoney;
use App\Services\Localization\AmountInWords;
use Illuminate\Support\Collection;

/**
 * The orders and the sales of each market over a period of the dashboard, as lines to be drawn and beside the period before it.
 *
 * It is the overview of the same window seen as it went ({@see PlatformOverviewService}): an order is in a market by its lines and a sale by the market the
 * order recorded, and what a currency comes to is every priced order of it, paid or not, so the two answers never differ about one window. Money stands
 * apart for each company and each currency, and only orders are counted over the markets shown.
 */
final class PlatformFiguresService
{
    /** The words of a block and the amount each of them writes. */
    private const WRITTEN_AMOUNTS = ['text' => 'value', 'short' => 'value', 'before_text' => 'before', 'average_text' => 'average', 'back_text' => 'back'];

    public function __construct(
        private readonly PlatformMarkets $markets,
        private readonly PlatformMarketFigures $figures,
        private readonly PlatformLegalEntities $entities,
        private readonly FiguresInMoney $money,
    ) {
    }

    /** @return array<string, mixed> */
    public function build(MarketSelection $selection, PlatformPeriod $asked): array
    {
        $before = $asked->rangeBefore();
        $rows = [
            'orders' => $this->figures->ordersPerMoment(...$asked->range()),
            'orders_before' => $before === null ? [] : $this->figures->ordersPerMoment(...$before),
            'sales' => $this->figures->salesPerMoment(...$asked->range()),
            'sales_before' => $before === null ? [] : $this->figures->salesPerMoment(...$before),
        ];

        return [
            'scope' => $selection->scope,
            'market' => $selection->requested,
            'generated_at' => PlatformAdminPresenter::timestamp(moment: now()),
            'period' => $asked->period->described(),
            'window' => $asked->window->toArray(),
            'freshness' => ['mode' => 'live', 'cached' => false],
            'attribution' => ['orders' => PlatformMarketFigures::ORDER_ATTRIBUTION, 'currency' => $this->figures->currencyAttribution()],
            'markets' => array_map(
                fn (array $market): array => $market + $this->figuresOf(rows: self::rowsOf(rows: $rows, markets: [$market['market']]), period: $asked->period),
                $this->markets->named(codes: $selection->markets),
            ),
            'unattributed' => $selection->includesUnattributed
                ? $this->figuresOf(rows: self::rowsOf(rows: $rows, markets: [null]), period: $asked->period) + ['reason' => PlatformMarketFigures::NO_MARKET_REASON]
                : null,
            'orders' => self::ordersOf(rows: self::rowsOf(rows: $rows, markets: $selection->markets), period: $asked->period),
        ];
    }

    /**
     * @param array<string, list<array<string, mixed>>> $rows
     * @param list<string|null> $markets null is no single market
     *
     * @return array<string, Collection<int, array<string, mixed>>>
     */
    private static function rowsOf(array $rows, array $markets): array
    {
        return array_map(static fn (array $counted): Collection => collect($counted)->whereInStrict('market', $markets), $rows);
    }

    /**
     * @param array<string, Collection<int, array<string, mixed>>> $rows
     *
     * @return array<string, mixed>
     */
    private function figuresOf(array $rows, DashboardPeriod $period): array
    {
        $recorded = $this->figures->orderCurrencyRecorded();

        return [
            'orders' => self::ordersOf(rows: $rows, period: $period),
            'sales' => $recorded ? $this->salesOf(rows: $rows, period: $period) : null,
            'unpriced' => $recorded ? ['orders' => $rows['sales']->whereNull('currency')->sum('orders'), 'reason' => PlatformMarketFigures::NO_CURRENCY_REASON] : null,
        ];
    }

    /** @param array<string, Collection<int, array<string, mixed>>> $rows */
    private static function ordersOf(array $rows, DashboardPeriod $period): array
    {
        return $period->counted(rows: $rows['orders'], rowsBefore: $rows['orders_before'], column: 'orders');
    }

    /**
     * A block for every currency and company that sold in the period or in the one before it, in the order the overview has them.
     *
     * @param array<string, Collection<int, array<string, mixed>>> $rows
     *
     * @return list<array<string, mixed>>
     */
    private function salesOf(array $rows, DashboardPeriod $period): array
    {
        $byCompany = static fn (Collection $sold): Collection => $sold->whereNotNull('currency')->groupBy(static fn (array $row): string => $row['currency'] . '|' . $row['entity_id']);
        $sold = $byCompany($rows['sales']);
        $soldBefore = $byCompany($rows['sales_before']);

        return $sold->union($soldBefore)
            ->map(static fn (Collection $group): array => $group->first())
            ->sortBy([['currency', 'asc'], ['entity_id', 'asc']])
            ->map(fn (array $seller, string $key): array => $this->blockOf(
                seller: $seller,
                portion: FiguresInMoney::portionOf(period: $period, rows: $sold->get($key, []), rowsBefore: $soldBefore->get($key, []), orders: 'orders', amount: 'gross', back: 'back'),
            ))
            ->values()
            ->all();
    }

    /**
     * @param array{currency: string, entity_id: ?int} $seller
     * @param array{figures: array<string, mixed>, counts: array<string, mixed>} $portion
     *
     * @return array<string, mixed>
     */
    private function blockOf(array $seller, array $portion): array
    {
        return [
            'currency' => $seller['currency'],
            'legal_entity_id' => $seller['entity_id'],
            'legal_entity' => $this->entities->byId($seller['entity_id'])['name'] ?? null,
            'orders' => $portion['counts']['paid'],
        ] + self::writtenInItsOwnMoney(block: $this->money->block(...$portion, currencyCode: $seller['currency']));
    }

    /** An amount in a currency the platform does not keep would be written with the sign of the platform's own, so there its code stands behind it. */
    private static function writtenInItsOwnMoney(array $block): array
    {
        if (orderCurrencyCode(order: ['currency_code' => $block['currency'], 'currency_rate' => 1]) === $block['currency']) {
            return $block;
        }

        return array_replace($block, array_map(
            static fn (string $written): ?string => $block[$written] === null ? null : app(AmountInWords::class)->besideItsSign(
                figure: amountInFigures(amount: $block[$written], decimals: $block['decimals'], currencyCode: $block['currency']),
                sign: (string) $block['currency'],
                isSignFirst: false,
                gap: ' ',
            ),
            self::WRITTEN_AMOUNTS,
        ));
    }
}
