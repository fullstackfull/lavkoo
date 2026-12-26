<?php

namespace App\Console\Commands\TestWorld;

use App\Services\TestWorld\DeclaredTestWorld;
use Database\Seeders\TestWorld\MarketProfile;
use Database\Seeders\TestWorld\TestWorldBuilder;
use Database\Seeders\TestWorld\WorldSize;
use Illuminate\Console\Command;
use RuntimeException;

/** Fills the declared test database with an invented platform. Refused everywhere else: see App\Services\TestWorld\DeclaredTestWorld. */
class WorldBuildCommand extends Command
{
    protected $signature = 'world:build
        {--markets=SA,AE,KW,QA,BH,OM : The markets to fill, by their codes and separated by commas, or none for the platform alone}
        {--size=small : small or full}
        {--seed=20261226 : The same seed makes the same world, its days counted back from now}';

    protected $description = 'Fills the declared test database with invented shops, goods, customers and sales of each market';

    public function handle(DeclaredTestWorld $world): int
    {
        $size = WorldSize::tryFrom((string) $this->option('size'));
        $markets = array_values(array_filter(array_map(static fn (string $code): string => strtoupper(trim($code)), explode(',', (string) $this->option('markets'))), static fn (string $code): bool => !in_array($code, ['', 'NONE'], true)));

        if ($size === null || preg_match('/^\d{1,9}$/', (string) $this->option('seed')) !== 1) {
            $this->error('--size is small or full, and --seed is a whole number of at most nine digits.');

            return self::INVALID;
        }

        $began = microtime(true);
        try {
            $world->assertConnected();
            $unknown = array_diff($markets, MarketProfile::codes());
            if ($unknown !== []) {
                throw new RuntimeException('The test world has no market ' . implode(', ', $unknown) . '. It has ' . implode(', ', MarketProfile::codes()) . '.');
            }
            $written = app(TestWorldBuilder::class)->build(markets: $markets, size: $size, seed: (int) $this->option('seed'), tell: fn (string $line) => $this->line($line));
        } catch (RuntimeException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        foreach ($written as $table => $rows) {
            $this->line(sprintf('  %-40s %d', $table, $rows));
        }
        $this->info(sprintf('%d rows in %.0f seconds.', array_sum($written), microtime(true) - $began));

        return self::SUCCESS;
    }
}
