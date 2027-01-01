<?php

namespace App\Console\Commands;

use App\Services\Geography\Coverage\Coverage;
use App\Services\Geography\Coverage\CoverageReport;
use App\Services\Geography\Directory\DirectorySchema;
use App\Services\Geography\Releases\CountryFigures;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GeographyStatusCommand extends Command
{
    protected $signature = 'geography:status {--only=* : these countries alone (two letters)} {--count : count anew instead of saying what was counted last} {--report= : write it as a page into this file instead}';

    protected $description = 'Say what the directory of places holds of each country';

    public function handle(Coverage $coverage, CountryFigures $figures, CoverageReport $report): int
    {
        if (!DirectorySchema::isThere()) {
            $this->error('The migrations of the directory of places have not run yet.');

            return self::FAILURE;
        }
        $only = array_map(strtoupper(...), $this->option('only'));
        if ($this->option('count')) {
            foreach ($only ?: DB::table('geo_countries')->orderBy('code')->pluck('code')->all() as $country) {
                $figures->count($country);
            }
        }
        if ($this->option('report') !== null) {
            if (file_put_contents($this->option('report'), $report->write()) === false) {
                $this->error('The page could not be written there.');

                return self::FAILURE;
            }
            $this->info("Written: {$this->option('report')}");

            return self::SUCCESS;
        }
        $this->table(['country', 'places', 'by level', 'lacks', 'released'], array_map(static fn (array $country): array => [
            $country['code'], $country['places'], implode(' ', array_map(static fn (string $level, int $many): string => "{$level}:{$many}", array_keys($country['levels']), $country['levels'])), implode(' ', $country['lacks']), $country['released_at'] ?? '-',
        ], array_filter($coverage->world(), static fn (array $country): bool => $only === [] || in_array($country['code'], $only, true))));

        return self::SUCCESS;
    }
}
