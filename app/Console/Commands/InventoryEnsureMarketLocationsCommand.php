<?php

namespace App\Console\Commands;

use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Console\Command;

/**
 * Makes an own-warehouse location for each market that is to have a shelf of its own (M2-07).
 *
 * The installation has exactly one own warehouse, which carries no market and so belongs to the default storefront. A second market had no
 * shelf at all. This adds one per market BESIDE it: the default storefront's row is never touched, renamed or re-stamped, so Saudi Arabia
 * keeps the very row it has.
 *
 * Dry by default, and it does nothing at all while `sales_channels.inventory.own_warehouse_per_market` is off or the locations table cannot
 * carry a market -- in which case it says so rather than failing.
 */
class InventoryEnsureMarketLocationsCommand extends Command
{
    protected $signature = 'channels:inventory:ensure-market-locations
        {--apply : make the locations; without it the plan is printed and nothing is written}
        {--market=* : the markets to make one for; the active storefronts when left out}';

    protected $description = "Makes an own-warehouse location per market beside the default storefront's one; dry unless --apply";

    public function handle(InventoryLocationService $locations): int
    {
        $markets = $this->markets($locations->defaultCountry());

        if ($markets === []) {
            $this->warn('No market to make a location for: name one with --market, or activate a storefront besides the default one.');

            return self::SUCCESS;
        }

        $apply = (bool) $this->option('apply');
        $rows = [];

        foreach ($markets as $market) {
            if (!$apply) {
                $rows[] = [$market, 'own-warehouse-' . strtolower($market), 'would be made if it does not exist'];

                continue;
            }

            $location = $locations->ensureOwnWarehouseFor($market);
            $rows[] = [
                $market,
                $location?->code ?? '-',
                $location === null
                    ? 'refused: the per-market switch is off, the market is the default storefront, or a location cannot carry a market'
                    : 'ready (id ' . $location->id . ')',
            ];
        }

        $this->table(['market', 'code', 'what happened'], $rows);

        if (!$apply) {
            $this->info('Dry run: nothing was written. Add --apply to make them.');
        }

        return self::SUCCESS;
    }

    /** @return list<string> */
    private function markets(string $defaultCountry): array
    {
        $named = array_values(array_filter(array_map(
            static fn (mixed $market): string => strtoupper(trim((string) $market)),
            (array) $this->option('market'),
        )));

        if ($named !== []) {
            return $named;
        }

        $markets = [];

        foreach (StorefrontResolver::configuredStorefronts() as $country => $settings) {
            $country = strtoupper((string) $country);

            if ($country !== $defaultCountry && (bool) ($settings['active'] ?? false)) {
                $markets[] = $country;
            }
        }

        return $markets;
    }
}
