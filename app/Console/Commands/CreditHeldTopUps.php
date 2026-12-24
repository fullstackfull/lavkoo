<?php

namespace App\Console\Commands;

use App\Services\Payments\HookOfASettledPayment;
use Illuminate\Console\Command;

/**
 * Credits the wallet top-ups a gateway took while the store lacked a rate to say what they are worth (axis-d:811).
 *
 *  - `--dry-run` lists them and writes nothing. It is the intended first run.
 *  - A payment whose rate is still missing stays held, and the command answers a failure so that whoever runs it sees there is one. So does one in
 *    another currency than the one a store has come to keep alone: such a store has no rate to read it by.
 *  - A payment is credited once, by the same register every other delivery of it is held by, so running this twice credits nothing twice.
 *
 * It is not scheduled: a payment is held because a row an operator keeps is missing, and the operator who puts it back runs this.
 */
class CreditHeldTopUps extends Command
{
    protected $signature = 'payments:credit-held-top-ups {--dry-run : List the payments and write nothing}';

    protected $description = 'Credit the paid wallet top-ups that were held because a rate to credit them by was missing';

    public function handle(HookOfASettledPayment $hook): int
    {
        $found = $hook->creditTheHeld(dryRun: (bool) $this->option('dry-run'));

        if ($found === null) {
            $this->error('The register of top-ups is not installed, so a second credit could not be told from a first. Nothing was credited.');

            return self::FAILURE;
        }

        $this->table(['payment', 'outcome'], [
            ...array_map(static fn (string $payment): array => [$payment, 'credited'], $found['credited']),
            ...array_map(static fn (string $payment): array => [$payment, 'held'], $found['held']),
        ]);
        $this->info(sprintf('%d payment(s) credited, %d still held.', count($found['credited']), count($found['held'])));

        return $found['held'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
