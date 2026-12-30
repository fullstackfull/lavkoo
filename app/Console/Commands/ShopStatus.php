<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SpeaksWithoutADatabase;
use App\Services\Monitoring\InstallationReading;
use Illuminate\Console\Command;
use Throwable;

/** Tells the owner in plain words how this server stands. It only reads, and what it prints may be shown to anybody who helps. */
class ShopStatus extends Command
{
    use SpeaksWithoutADatabase;

    private const SIGNS = [InstallationReading::GOOD => '<fg=green>[ OK ]</>', InstallationReading::WARNING => '<fg=yellow>[ !  ]</>', InstallationReading::BAD => '<fg=red>[ X  ]</>', InstallationReading::UNKNOWN => '[ ?  ]'];

    protected $signature = 'shop:status
                            {--lang= : ar or en; the language of the shop where none is named}
                            {--offline : do not visit the shop at its own address}';

    protected $description = 'Say in plain words how this server stands (reads only, prints no secret)';

    public function handle(InstallationReading $installation): int
    {
        $language = ['ar' => 'sa', 'en' => 'en'][$this->option('lang')] ?? null;

        if ($language !== null) {
            session(['local' => $language]);
        }

        $points = $this->option('offline') ? $installation->atOnce() : $installation->whole();
        $this->line($this->word('version_of_the_shop') . ': ' . $this->version());

        foreach ($points as $point) {
            $this->line(self::SIGNS[$point['state']] . ' ' . $this->word($point['key']) . ': ' . $this->word($point['says'], $point['with']) . ($point['remedy'] === null ? '' : "\n       -> {$point['remedy']}"));
        }

        return in_array(InstallationReading::BAD, array_column($points, 'state'), true) ? self::FAILURE : self::SUCCESS;
    }

    private function version(): string
    {
        try {
            return app_release_version();
        } catch (Throwable) {
            return $this->word('cannot_be_read');
        }
    }
}
