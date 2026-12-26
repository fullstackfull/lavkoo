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
        $differences = array_sum(array_column($answers, 'differences'));

        if ($this->option('json')) {
            $this->line((string) json_encode(['differences' => $differences, 'checks' => $answers], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        } else {
            $this->table(['check', 'compared', 'differences', 'the first of them'], array_map(static fn (array $answer): array => [$answer['check'], $answer['compared'], $answer['differences'], mb_strimwidth($answer['first'], 0, 160, '...')], $answers));
            $differences === 0 ? $this->info('Differences: 0') : $this->error("Differences: {$differences}");
        }

        return $differences === 0 ? self::SUCCESS : self::FAILURE;
    }
}
