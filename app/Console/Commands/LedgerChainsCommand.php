<?php

namespace App\Console\Commands;

use App\Services\Marketplace\LedgerChainFindings;
use Illuminate\Console\Command;

/**
 * What has to be settled by a person before the sellers' ledger is told apart by company and currency (E-17.2). It reads and writes nothing.
 */
class LedgerChainsCommand extends Command
{
    protected $signature = 'gcc:ledger:chains {--limit=50 : How many rows of each finding to print}';

    protected $description = 'Lists the sellers\' ledger entries that would stand in the wrong chain once companies and currencies are told apart (reads only)';

    public function handle(LedgerChainFindings $findings): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $found = [
            'Given back in another currency or by another company than the earning' => $findings->returnsApartFromTheirEarning(),
            'In a currency that is not the platform\'s own, and naming no company' => $findings->entriesOfNoCompany(),
            'Sellers whose entries name a currency they never sold in' => $findings->sellersNamedInError(),
        ];

        foreach ($found as $title => $rows) {
            $this->line($title . ': ' . count($rows));

            if ($rows !== []) {
                $this->table(array_keys($rows[0]), array_slice($rows, 0, $limit));
            }
        }

        if (array_filter($found) === []) {
            $this->info('Nothing stands in the way of telling the chains apart.');

            return self::SUCCESS;
        }

        $this->warn('Settle these before GCC_LEDGER_KEYED_BY_ENTITY_AND_CURRENCY is turned on. Nothing was written.');

        return self::FAILURE;
    }
}
