<?php

namespace App\Console\Commands;

use App\Models\Market;
use App\Services\Markets\MarketRegister;
use App\Services\Markets\ShippedMarkets;
use Illuminate\Console\Command;

/** Says where the register and the configuration file say different things about a market. It changes nothing, and it works with the register switched off, which is when it is asked first. */
class MarketsCompareCommand extends Command
{
    protected $signature = 'gcc:markets:compare';

    protected $description = 'Compare the register of markets with the configuration; fails on a contradiction. Reads only';

    public function handle(MarketRegister $register, ShippedMarkets $shipped): int
    {
        $rows = $register->rows()->keyBy('code');
        $lines = [];
        $contradictions = 0;

        foreach (array_keys($shipped->all()) as $code) {
            $market = $rows->get($code);

            foreach ($market === null ? [] : $shipped->differencesOf(market: $market) as $field => $difference) {
                $contradictions += $difference['is_a_contradiction'] ? 1 : 0;
                $lines[] = [$code, $field, $this->said($difference['file']), $this->said($difference['row']), $difference['is_a_contradiction'] ? 'CONTRADICTION: the configuration is in force' : 'the register is in force'];
            }

            if ($market === null) {
                $lines[] = [$code, '-', 'described', 'no row', 'the configuration is in force'];
            }
        }

        foreach ($rows->diffKeys($shipped->all()) as $market) {
            $lines[] = [$market->code, '-', 'not described', $this->stateOf($market), $this->isInForce($market) ? 'the register is in force' : 'not in force'];
        }

        $lines === [] ? $this->info('The register says what the configuration says.') : $this->table(['market', 'field', 'configuration', 'register', 'what is read'], $lines);
        $this->line('The register is switched ' . (MarketRegister::isEnabled() ? 'on.' : 'off: the configuration alone is in force, whatever is printed above.'));

        return $contradictions === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function isInForce(Market $market): bool
    {
        return MarketRegister::added(storefront: (string) $market->code);
    }

    private function stateOf(Market $market): string
    {
        return $market->isRetired() ? 'retired' : 'added';
    }

    private function said(mixed $value): string
    {
        return is_string($value) ? $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
