<?php

namespace App\Services\Dashboard;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Contracts\Repositories\SalesFiguresRepositoryInterface;
use App\Services\Reports\ReportWindow;
use App\Services\Storefront\ProductCountry;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontResolver;
use Carbon\Carbon;

/**
 * How much each market is meant to sell in a month, and how far this month has got.
 *
 * A goal is something the team sets itself and reads: nothing is priced, paid, reported or sent by it. It is held against what the counter of sales
 * counts, the orders of the month that are paid, in the money of its own market.
 */
final class SalesGoals
{
    public const SETTING = 'dashboard_sales_goals';

    public function __construct(
        private readonly BusinessSettingRepositoryInterface $settings,
        private readonly SalesFiguresRepositoryInterface    $figures,
        private readonly StorefrontCurrency                 $currency,
        private readonly FiguresInMoney                     $money,
    )
    {
    }

    /** @return array<string, float> market => the money it is meant to sell for in a month */
    public function all(): array
    {
        $goals = getWebConfig(name: self::SETTING);

        return array_filter(array_map(floatval(...), is_array($goals) ? $goals : []), static fn (float $goal): bool => $goal > 0);
    }

    /** Nothing, or a zero, takes the goal of the market away. */
    public function set(string $market, ?float $goal): void
    {
        $goals = [...$this->all(), $market => (float) $goal];

        $this->settings->updateOrInsert(type: self::SETTING, value: array_filter($goals, static fn (float $goal): bool => $goal > 0));
    }

    /** @return list<array<string, mixed>> how far each market with a goal has got, for the markets the reader may see */
    public function progress(?string $market): array
    {
        $goals = array_intersect_key($this->all(), array_flip($market === null ? ProductCountry::offered() : [$market]));

        if ($goals === []) {
            return [];
        }

        $paid = $this->figures->getPaidPerMarket(period: new DashboardPeriod(
            type: ReportWindow::THIS_MONTH,
            window: ReportWindow::make(type: ReportWindow::THIS_MONTH),
            market: $market,
        ));
        $storefronts = StorefrontResolver::fromConfig();
        $daysLeft = (int) Carbon::today()->diffInDays(Carbon::now()->endOfMonth()->startOfDay()) + 1;
        $progress = [];

        foreach ($goals as $country => $goal) {
            $code = $storefronts->currencyOf($country);
            $reached = (float) $paid
                ->filter(static fn (object $row): bool => ($row->storefront ?? $storefronts->defaultCountry()) === $country && strtoupper((string) ($row->currency_code ?? $code)) === $code)
                ->sum('paid_amount');
            $missing = max(0.0, $goal - $reached);
            $decimals = $this->currency->decimalsWrittenIn($code);

            $progress[] = [
                'market' => $country,
                'name' => StorefrontChoice::nameOf($country),
                'currency' => $code,
                'decimals' => $decimals,
                'goal' => $goal,
                'goal_text' => $this->money->written(currencyCode: $code, amount: $goal),
                'reached' => $reached,
                'reached_text' => $this->money->written(currencyCode: $code, amount: $reached),
                'percent' => round($reached / $goal * 100, 1),
                'days_left' => $daysLeft,
                'days_in_all' => Carbon::now()->daysInMonth,
                'needed_a_day_text' => $missing > 0 ? $this->money->written(currencyCode: $code, amount: self::roundedUp(amount: $missing / $daysLeft, decimals: $decimals)) : null,
            ];
        }

        return $progress;
    }

    /** To the next coin and not to the nearest: as many days of the figure that is printed reach the goal. */
    private static function roundedUp(float $amount, int $decimals): float
    {
        return ceil(round($amount * 10 ** $decimals, 4)) / 10 ** $decimals;
    }
}
