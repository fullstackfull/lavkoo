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
        $language = $this->folderOf(language: (string) $this->option('lang'));
        $language === null ? $this->chooseTheLanguage() : session(['local' => $language]);

        $points = $this->option('offline') ? $installation->atOnce() : $installation->whole();
        $this->line(translate('version_of_the_shop') . ': ' . $this->version());

        foreach ($points as $point) {
            $this->line(self::SIGNS[$point['state']] . ' ' . $point['name'] . ': ' . $point['says'] . implode(array_map(static fn (string $what): string => "\n       -> {$what}", array_filter([$point['step'], $point['remedy']]))));
        }

        return in_array(InstallationReading::BAD, array_column($points, 'state'), true) ? self::FAILURE : self::SUCCESS;
    }

    /** The folder of words that is written in this language: several countries may share one. */
    private function folderOf(string $language): ?string
    {
        $folders = array_map(basename(...), glob(resource_path('lang/*'), GLOB_ONLYDIR) ?: []);

        return array_values(array_filter($folders, static fn (string $folder): bool => $language !== '' && getLanguageCode(country_code: $folder) === $language))[0] ?? null;
    }

    private function version(): string
    {
        try {
            return app_release_version();
        } catch (Throwable) {
            return translate('cannot_be_read');
        }
    }
}
