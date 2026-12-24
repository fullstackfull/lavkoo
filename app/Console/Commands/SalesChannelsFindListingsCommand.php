<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SkipsUntilSalesChannelsMigrated;
use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Sync\ListingLookupService;
use App\Services\SalesChannels\Support\ItemCodesFile;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;

class SalesChannelsFindListingsCommand extends Command
{
    use SkipsUntilSalesChannelsMigrated;

    protected $signature = 'channels:find-listings
        {account : the sales channel account id}
        {file? : a CSV of item codes exported from the channel\'s seller portal (default: the codes of our own products of the account\'s country)}
        {--ask : ask the channel and record what it confirms; without it the command only says what it would ask}';

    protected $description = 'Find an account\'s listings at a channel that has no list of them (noon), by asking about item codes; a confirmed code becomes a row a person can link';

    public function handle(ListingLookupService $lookup): int
    {
        if (!config('sales_channels.enabled')) {
            $this->line('Sales channel integrations are switched off (SALES_CHANNELS_ENABLED); nothing to do.');

            return self::SUCCESS;
        }
        if ($this->notMigratedYet()) {
            return self::SUCCESS;
        }
        $account = SalesChannelAccount::find((int) $this->argument('account'));
        if ($account === null) {
            $this->error('There is no such account.');

            return self::FAILURE;
        }

        try {
            $file = $this->argument('file');
            $codes = $file === null ? $lookup->codesOfOurProducts($account) : ItemCodesFile::read((string) $file);
            $this->line(sprintf('%d item codes, %s.', count($codes), $file === null ? 'of our own products: a listing we have no product for is not among them' : 'read from the file'));
            if (!$this->option('ask')) {
                $this->line('Nothing was asked. Run it again with --ask.');

                return self::SUCCESS;
            }
            $outcome = $lookup->find($account, $codes);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $recorded = $outcome['recorded'];
        $this->line(sprintf('Found at the channel: %d (%d new, %d suggested for a product, %d need a person).', $outcome['found'], $recorded['created'] ?? 0, $recorded['suggested'] ?? 0, $recorded['conflicts'] ?? 0));
        $this->line(sprintf('The channel holds no price and no stock for: %d. That does not say they are not listed.', count($outcome['holds_nothing'])));
        $this->list($outcome['holds_nothing']);
        $this->line(sprintf('Not answered, ask again: %d.', count($outcome['not_answered'])));
        $this->list(array_map(static fn (string $code, string $why): string => $code . ' (' . $why . ')', array_keys($outcome['not_answered']), $outcome['not_answered']));

        return $outcome['not_answered'] === [] ? self::SUCCESS : self::FAILURE;
    }

    /** @param list<string> $lines */
    private function list(array $lines): void
    {
        foreach ($lines as $line) {
            $this->line('  ' . $line);
        }
    }
}
