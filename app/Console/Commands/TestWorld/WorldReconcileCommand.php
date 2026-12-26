<?php

namespace App\Console\Commands\TestWorld;

use App\Services\TestWorld\WorldReconciliation;
use Illuminate\Console\Command;

/** Says whether the money, the stock and the owners of everything agree. It only reads, so it may be run anywhere, and it is run before and after every scenario of the test world. */
class WorldReconcileCommand extends Command
{
    protected $signature = 'world:reconcile {--json : Machine-readable}';

    protected $description = 'Read-only: whether orders, ledgers, wallets, points, stock, invoices and their owners agree. Exits 1 when anything differs';

    public function handle(WorldReconciliation $reconciliation): int
    {
        $answers = $reconciliation->run();
        $finer = array_values(array_filter($reconciliation->finerThanTheCoin(), static fn (array $amounts): bool => $amounts['rows'] > 0));
        $differences = array_sum(array_column($answers, 'differences'));

        if ($this->option('json')) {
            $this->line((string) json_encode(['differences' => $differences, 'finer_than_the_coin' => $finer, 'checks' => $answers], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } else {
            $this->table(['check', 'compared', 'differences', 'the first of them'], array_map(static fn (array $answer): array => [$answer['check'], $answer['compared'], $answer['differences'], mb_strimwidth($answer['first'], 0, 160, '...')], $answers));
            foreach ($finer as $amounts) {
                $this->warn(sprintf('Finer than the coin: %d of %d rows of %s in %s, %s %s in all. Stored as computed, and not counted as a difference.', $amounts['rows'], $amounts['compared'], $amounts['table'], $amounts['currency'], $amounts['distance'], $amounts['currency']));
            }
            $differences === 0 ? $this->info('Differences: 0') : $this->error("Differences: {$differences}");
        }

        return $differences === 0 ? self::SUCCESS : self::FAILURE;
    }
}
