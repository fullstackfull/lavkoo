<?php

namespace App\Services\Fulfillment\Centre;

use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\Report\KindOfService;
use App\Services\Fulfillment\Report\ReportByCompany;
use App\Services\Fulfillment\Report\RowOfACompany;
use App\Services\OperationalCosts\Support\Money;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\ProductCountry;
use Carbon\CarbonImmutable;

/** The report by company as its page shows it: one market, one kind of service and the same days for everybody, by name and not by rank. */
final readonly class PageOfTheReport
{
    public const DAYS = 30;

    public function __construct(private ReportByCompany $report, private CompaniesOfTheShop $companies, private StaffCountryScope $scope)
    {
    }

    /** @return list<string> the markets of the shop that are the employee's to read */
    public function markets(): array
    {
        return array_values(array_filter(ProductCountry::offered(), fn (string $country): bool => !$this->scope->restricts() || $this->scope->allows(country: $country)));
    }

    /** @return array<string, mixed> */
    public function of(string $market, KindOfService $kind, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $rows = FulfillmentSchema::ready() ? $this->report->of(market: $market, kind: $kind, from: $from->startOfDay(), until: $until->endOfDay()) : collect();
        $names = $this->names();

        return [
            'market' => $market, 'kind' => $kind, 'from' => $from, 'until' => $until, 'markets' => $this->markets(),
            'rows' => $rows->map(fn (RowOfACompany $row): array => $this->row($row, $names))->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values(),
        ];
    }

    /** @param array<string, string> $names @return array<string, mixed> */
    private function row(RowOfACompany $row, array $names): array
    {
        return [
            'name' => $names[$row->provider . '|' . $row->accountKey] ?? $names[$row->provider] ?? $row->provider,
            'facts' => $row,
            'shares' => self::shares($row),
            'cost' => collect($row->costOfAnOrder())->map(static fn (array $one, string $currency): array => [
                'written' => self::money($one['amount'], $currency), 'isEstimate' => $one['is_estimate'], 'orders' => $one['orders'],
            ])->values(),
            'total' => self::amounts($row->cost), 'waiting' => self::amounts($row->waiting), 'differences' => self::amounts($row->differences), 'fees' => self::amounts($row->withoutAParcel),
            'storage' => self::amounts($row->storage),
        ];
    }

    /** What became of the parcels, each counted once. @return array<string, int> */
    private static function shares(RowOfACompany $row): array
    {
        $shares = [
            'delivered' => max(0, $row->delivered - $row->returned), 'returned' => $row->returned, 'refused' => $row->refused, 'cancelled' => $row->cancelled,
        ];

        return array_filter([...$shares, 'underway' => max(0, $row->parcels - array_sum($shares))]);
    }

    /** @return array<string, string> by company and by what names its account, which is a number or a market */
    private function names(): array
    {
        $names = [];
        foreach ($this->companies->all() as $company) {
            $names[$company['code']] = $company['label'];
            foreach ($company['accounts'] as $account) {
                $standing = $account['standing'];
                $names[$company['code'] . '|' . $standing->account->id] = $standing->name();
                if ($account['market'] !== null) {
                    $names[$company['code'] . '|' . $account['market']] ??= $standing->name();
                }
            }
        }

        return $names;
    }

    /** @param array<string, Money> $amounts @return list<string> one for each currency, since two are never added */
    private static function amounts(array $amounts): array
    {
        return array_map(self::money(...), array_values($amounts), array_keys($amounts));
    }

    private static function money(Money $amount, string $currency): string
    {
        return amountWithCode(amount: $amount->toFloat(), currencyCode: $currency);
    }
}
