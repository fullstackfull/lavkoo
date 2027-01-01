<?php

namespace App\Services\Odoo\Matching;

use App\Models\Order;
use App\Models\SalesChannelAccount;
use App\Services\OperationalCosts\Profit\ProfitabilityService;
use App\Services\OperationalCosts\Profit\ProfitAggregator;
use App\Services\OperationalCosts\Reports\ProfitFilters;
use App\Services\OperationalCosts\Reports\ProfitReportBuilder;
use App\Services\OperationalCosts\Reports\ProfitTotals;
use App\Services\OperationalCosts\Sales\SaleDocument;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Matching\Contracts\ExplainsTheProfit;
use App\Services\Odoo\Matching\Data\BridgeLine;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Foundation\Application;
use Throwable;

/**
 * From the profit the shop's reports show to the profit the books show, one reason after the other. Whatever no reason explains is shown as that, and is never
 * put under one of them.
 */
class ProfitBridge
{
    public function __construct(
        private readonly Application $app,
        private readonly MatchingScopes $scopes,
        private readonly ProfitReportBuilder $reports,
        private readonly ProfitabilityService $profit,
        private readonly ProfitAggregator $aggregator,
        private readonly ChannelAccountCountry $countries,
    ) {
    }

    /**
     * @param array{state: string, profit: ?string, currency: ?string} $books
     * @return array<string, mixed>
     */
    public function of(OdooScope $scope, MatchingPeriod $period, array $books): array
    {
        $currency = $this->scopes->currencyOf($scope);
        $shop = $this->shop($scope, $period);
        $bridge = ['currency' => $currency, 'shop' => $shop, 'lines' => [], 'books' => $books['profit'], 'is_complete' => true, 'explained' => null, 'unexplained' => null];
        $lines = $shop['estimated'] === null || $shop['actual'] === null ? [] : [
            new BridgeLine(cause: BridgeLine::ESTIMATE, words: 'odoo_matching_costs_that_came_other_than_estimated', currency: $shop['currency'], amount: Money::of($shop['actual'])->minus($shop['estimated'])->toStorage()),
        ];
        foreach ($this->app->tagged(ExplainsTheProfit::TAG) as $part) {
            try {
                array_push($lines, ...iterator_to_array($part->lines($scope, $period), preserve_keys: false));
            } catch (Throwable $broken) {
                report($broken);
                $bridge['is_complete'] = false;
            }
        }
        $bridge['lines'] = array_map(static fn (BridgeLine $line): array => get_object_vars($line), $lines);
        $isOneMoney = $shop['currency'] === $currency && ($books['currency'] ?? $currency) === $currency && collect($lines)->every(static fn (BridgeLine $line): bool => $line->currency === $currency);
        if ($shop['estimated'] === null || !$isOneMoney) {
            return ['why_not' => $shop['why_not'] ?? 'another_currency'] + $bridge;
        }
        $explained = Money::of($shop['estimated'])->plus(Money::sum(array_map(static fn (BridgeLine $line): string => $line->amount, $lines)));

        return ['explained' => $explained->toStorage(), 'unexplained' => $books['profit'] === null ? null : Money::of($books['profit'])->minus($explained)->toStorage()] + $bridge;
    }

    /**
     * The profit of the shop's own report, of the sales of this scope alone.
     *
     * @return array{currency: string, estimated: ?string, actual: ?string, sales: int, why_not: ?string}
     */
    private function shop(OdooScope $scope, MatchingPeriod $period): array
    {
        $said = ['currency' => strtoupper((string) config('operational_costs.base_currency')), 'estimated' => null, 'actual' => null, 'sales' => 0, 'why_not' => null];
        try {
            $report = $this->reports->build(new ProfitFilters(
                from: CarbonImmutable::parse($period->from, $period->timezone)->startOfDay()->setTimezone(config('app.timezone')), to: CarbonImmutable::parse($period->until, $period->timezone)->endOfDay()->setTimezone(config('app.timezone')),
                channel: $scope->channel === '' ? null : $scope->channel,
            ), ProfitReportBuilder::DIMENSION_ORDER);
            if ($report->truncated) {
                return ['why_not' => 'more_sales_than_the_report_reads'] + $said;
            }
            $documents = $this->ofTheMarket($scope, $report->documents);
            $totals = ProfitTotals::of($this->aggregator->group(iterator_to_array($this->profit->forDocuments($documents), preserve_keys: false), ProfitAggregator::BY_CHANNEL));
        } catch (Throwable $broken) {
            report($broken);

            return ['why_not' => 'the_report_could_not_be_read'] + $said;
        }
        $estimated = $totals->estimatedProfit();

        return ['estimated' => $estimated?->toStorage(), 'actual' => $totals->actualProfit()?->toStorage(), 'sales' => count($documents), 'why_not' => $estimated === null ? 'the_revenue_is_not_known' : null] + $said;
    }

    /** @param list<SaleDocument> $documents @return list<SaleDocument> */
    private function ofTheMarket(OdooScope $scope, array $documents): array
    {
        if ($scope->storefrontCountry === '') {
            return $documents;
        }
        $accounts = SalesChannelAccount::query()->withoutGlobalScopes()->whereIn('id', array_unique(array_filter(array_map(static fn (SaleDocument $document): ?int => $document->accountId, $documents))))->get()
            ->mapWithKeys(fn (SalesChannelAccount $account): array => [$account->id => $this->countries->of($account)]);
        $orders = collect(array_chunk(array_values(array_filter(array_map(static fn (SaleDocument $document): ?int => $document->accountId === null ? $document->orderId : null, $documents))), 500))
            ->reduce(static fn (array $known, array $some): array => $known + Order::query()->withoutGlobalScopes()->whereIn('id', $some)->pluck('storefront_country', 'id')->all(), []);

        return array_values(array_filter($documents, static fn (SaleDocument $document): bool => ($document->accountId === null ? $orders[$document->orderId] ?? null : $accounts[$document->accountId] ?? null) === $scope->storefrontCountry));
    }
}
