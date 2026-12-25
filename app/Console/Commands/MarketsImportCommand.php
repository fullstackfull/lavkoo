<?php

namespace App\Console\Commands;

use App\Services\Markets\MarketRegister;
use App\Services\Markets\MarketRegisterWriter;
use App\Services\Markets\ShippedMarkets;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Writes the markets the configuration file describes into the register, each as the file has it, so that the panel shows one list of all of them. It changes
 * no market: a row that says what the file says lays nothing over it. Dry unless --apply, and a market that has its row is left as it is, so running it twice
 * is running it once.
 */
class MarketsImportCommand extends Command
{
    protected $signature = 'gcc:markets:import
        {--apply : write the rows; without it the plan is printed and nothing is written}
        {--by= : who decides it: the name of the person, for the audit line of each row}';

    protected $description = 'Write the markets of the configuration into the register of markets, as they are; dry unless --apply';

    public function handle(MarketRegister $register, MarketRegisterWriter $writer, ShippedMarkets $shipped): int
    {
        $codes = array_keys($shipped->all());
        $held = $register->rows()->pluck('code')->all();
        $missing = array_values(array_diff($codes, $held));

        $this->table(['market', 'what happens'], array_map(static fn (string $code): array => [
            $code,
            in_array($code, $held, true) ? 'has its row already: left as it is' : 'its row is written as the configuration has it',
        ], $codes));

        if (!$this->option('apply')) {
            $this->info('Dry run: nothing was written. Add --apply --by="your name" to write ' . count($missing) . ' rows.');

            return self::SUCCESS;
        }

        try {
            foreach ($missing as $code) {
                $writer->import(code: $code, by: (string) $this->option('by'));
            }
        } catch (InvalidArgumentException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->info(count($missing) . ' rows written. gcc:markets:compare says whether the register and the configuration agree.');

        return self::SUCCESS;
    }
}
