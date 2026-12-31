<?php

namespace App\Console\Commands;

use App\Services\Odoo\Documents\Register\FinancialEventPage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/** Writes the register of financial events from the declarations in code. It reads no order and calls nobody. */
class OdooFinancialEventsCommand extends Command
{
    protected $signature = 'odoo:financial-events {--check : write nothing, and fail when the page is not what the code says}';

    protected $description = 'Write docs/odoo/financial-events.md from the financial events the parts declare.';

    public function handle(FinancialEventPage $page): int
    {
        $path = base_path(FinancialEventPage::PATH);

        if ($this->option('check')) {
            $isCurrent = File::exists($path) && File::get($path) === $page->text();
            $this->line($isCurrent ? 'The register of financial events is current.' : 'The register is not what the code says. Run php artisan odoo:financial-events.');

            return $isCurrent ? self::SUCCESS : self::FAILURE;
        }

        File::put($path, $page->text());
        $this->line('Written: ' . FinancialEventPage::PATH);

        return self::SUCCESS;
    }
}
