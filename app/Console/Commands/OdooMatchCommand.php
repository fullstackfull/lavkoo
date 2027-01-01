<?php

namespace App\Console\Commands;

use App\Models\Odoo\Matching\MatchingRun;
use App\Services\Odoo\Data\MatchingPeriod;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Matching\MatchingRefused;
use App\Services\Odoo\Matching\MatchingRuns;
use App\Services\Odoo\Matching\MatchingScopes;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Compares the records of every company that switched it on: the last weeks once a day, and in the first days of a month the whole month before.
 *
 * Without a month or a number of days named it does what is due by the clock of each company, so it may be started as often as one likes.
 */
class OdooMatchCommand extends Command
{
    /** From this hour of the company's own day on. */
    private const HOUR = 4;
    private const DAYS = 45;
    private const DAYS_THE_MONTH_BEFORE_IS_LOOKED_AT = 5;

    protected $signature = 'odoo:match {--scope= : The number of one company in Odoo} {--month= : A whole month, 2027-03} {--days= : The last so many days}';

    protected $description = 'Compares the records of the shop, the channels, the bank and Odoo, and keeps what does not agree';

    public function handle(MatchingScopes $scopes, MatchingRuns $runs): int
    {
        if (!MatchingScopes::isMigrated()) {
            $this->line('The migration of the matching centre has not been run yet; nothing to do.');

            return self::SUCCESS;
        }
        $month = (string) $this->option('month');
        if ($month !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) !== 1) {
            $this->error('A month is written as 2027-03.');

            return self::INVALID;
        }
        $hasFailed = false;
        foreach ($scopes->all() as $scope) {
            if (($this->option('scope') !== null && (int) $this->option('scope') !== $scope->id) || !$scopes->isOn($scope)) {
                continue;
            }
            foreach ($this->due($scopes, $scope, $month) as [$purpose, $period]) {
                try {
                    $run = $runs->run(scope: $scope, purpose: $purpose, period: $period);
                    $this->line("Company {$scope->id}, {$period->from} to {$period->until}: {$run->state}.");
                } catch (MatchingRefused $refused) {
                    $this->line("Company {$scope->id}: {$refused->getMessage()}");
                } catch (Throwable $broken) {
                    // One company that cannot be compared keeps no other from it.
                    report($broken);
                    $hasFailed = true;
                    $this->error("Company {$scope->id} could not be compared; the reason is in the log.");
                }
            }
        }

        return $hasFailed ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<array{0: string, 1: MatchingPeriod}> */
    private function due(MatchingScopes $scopes, OdooScope $scope, string $month): array
    {
        if ($month !== '') {
            return [[MatchingRun::MONTH, $scopes->month($scope, $month)]];
        }
        if ($this->option('days') !== null) {
            return [[MatchingRun::BY_HAND, $scopes->daysBack($scope, max(1, (int) $this->option('days')))]];
        }
        $now = CarbonImmutable::now($scopes->timezoneOf($scope));
        if ($now->hour < self::HOUR || !$scopes->isOn($scope, 'runs_daily')) {
            return [];
        }
        $due = [];
        $wasMadeToday = static fn (string $purpose): bool => MatchingRun::query()->where(['odoo_scope_id' => $scope->id, 'purpose' => $purpose])->whereIn('state', [MatchingRun::WHOLE, MatchingRun::WITH_GAPS])
            ->where('cut_at', '>=', $now->startOfDay()->setTimezone(config('app.timezone')))->exists();
        if (!$wasMadeToday(MatchingRun::DAILY)) {
            $due[] = [MatchingRun::DAILY, $scopes->daysBack($scope, self::DAYS)];
        }
        if ($now->day <= self::DAYS_THE_MONTH_BEFORE_IS_LOOKED_AT && !$wasMadeToday(MatchingRun::MONTH)) {
            $due[] = [MatchingRun::MONTH, $scopes->month($scope, $now->subMonthNoOverflow()->format('Y-m'))];
        }

        return $due;
    }
}
