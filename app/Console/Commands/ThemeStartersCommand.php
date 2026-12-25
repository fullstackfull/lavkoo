<?php

namespace App\Console\Commands;

use App\Services\Storefront\StorefrontResolver;
use App\Services\Theme\Starters\StarterThemeLibrary;
use Illuminate\Console\Command;

/**
 * Adds the ready-made themes to a market, each as a theme of its own with one draft.
 *
 * Dry by default. It never publishes, activates, replaces or deletes a theme, opens no market, and a market that has a starter already keeps the one it has,
 * so running it again makes nothing twice.
 */
class ThemeStartersCommand extends Command
{
    protected $signature = 'theme:starters
        {market : the market to add them to, for example SA}
        {--starter=* : which ones; all of them when left out}
        {--apply : add them; without it the plan is printed and nothing is written}';

    protected $description = 'Adds the ready-made themes to a market as drafts; dry unless --apply';

    public function handle(StarterThemeLibrary $starters): int
    {
        $market = strtoupper(trim((string) $this->argument('market')));
        if (!in_array($market, StorefrontResolver::fromConfig()->configuredCountries(), true)) {
            $this->error("{$market} is not a market of this platform.");

            return self::INVALID;
        }

        $wanted = $this->option('starter') ?: array_keys($starters->all());
        $unknown = array_diff($wanted, array_keys($starters->all()));
        if ($unknown !== []) {
            $this->error('Unknown: ' . implode(', ', $unknown) . '. There are: ' . implode(', ', array_keys($starters->all())) . '.');

            return self::INVALID;
        }

        $this->table(['starter', 'what happens', 'sections of each page', 'left out: no category on sale for'], array_map(fn (string $starter): array => $this->row($starters, $starter, $market), $wanted));
        $this->info($this->option('apply') ? 'Nothing customers see has changed. Publish a draft in Theme Studio when it is ready.' : 'Dry run: nothing was written. Add --apply to add them.');

        return self::SUCCESS;
    }

    /** @return array<int, string> */
    private function row(StarterThemeLibrary $starters, string $starter, string $market): array
    {
        $plan = $starters->plan(starter: $starter, storefront: $market);
        $pages = implode(', ', array_map(static fn (string $page, int $sections): string => "{$page} {$sections}", array_keys($plan['pages']), $plan['pages']));
        $leftOut = implode(', ', $plan['left_out']) ?: '-';

        if ($plan['installed'] !== null) {
            return [$starter, "kept as it is (theme {$plan['installed']})", '-', '-'];
        }
        if (!$this->option('apply')) {
            return [$starter, 'would be added as a draft', $pages, $leftOut];
        }

        return [$starter, 'added as a draft (theme ' . $starters->install(starter: $starter, storefront: $market)['theme']->id . ')', $pages, $leftOut];
    }
}
