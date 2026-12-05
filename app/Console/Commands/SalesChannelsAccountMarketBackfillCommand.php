<?php

namespace App\Console\Commands;

use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

/**
 * Writes the market each channel account already sells in into `sales_channel_accounts.storefront_country` (H2-06).
 *
 * The column is what lets one seller id be an account per market, because a unique key cannot be built on a setting. Its migration
 * backfills nothing: every existing row takes `''`, keeps answering through `ChannelAccountCountry`'s derivation -- which is what reads an
 * account's market everywhere else -- and so keeps colliding with any other account of no market, exactly as it did. This is how an
 * installation moves those rows onto the column when it chooses to, in one place with the answer printed first.
 *
 * **A READ UNLESS `--write` IS PASSED.** It writes the DERIVED answer and nothing else: no setting is changed, no account is enabled, no
 * approval is given or withdrawn, and `updated_at` is left alone, because the account did not change -- only what this platform had written
 * down about it. An account whose market cannot be told is left at `''` and listed, which is the honest record and the state that keeps it
 * out of every restricted employee's screens.
 */
class SalesChannelsAccountMarketBackfillCommand extends Command
{
    protected $signature = 'sales-channels:account-market-backfill
                            {--write : Write the market onto each account. Without this the command reports and writes nothing}';

    protected $description = 'Record the market each channel account sells in, derived from its own settings (reports unless --write)';

    public function handle(ChannelAccountCountry $market): int
    {
        if (!Schema::hasColumn('sales_channel_accounts', 'storefront_country')) {
            $this->error('Run the migrations first: sales_channel_accounts does not carry a market yet.');

            return self::FAILURE;
        }

        $rows = [];
        $toWrite = [];

        foreach (SalesChannelAccount::query()->orderBy('id')->get() as $account) {
            $derived = $market->columnValueFor($account);
            $stored = (string) $account->storefront_country;
            $rows[] = [$account->id, $account->channel, $account->environment, (string) $account->external_account_id, $stored === '' ? '-' : $stored, $derived === '' ? 'cannot be told' : $derived];

            if ($derived !== $stored) {
                $toWrite[$account->id] = $derived;
            }
        }

        $this->table(['account', 'channel', 'environment', 'seller id', 'stored', 'derived'], $rows);

        if ($toWrite === []) {
            $this->info('Every account already carries the market its own settings name. Nothing to write.');

            return self::SUCCESS;
        }

        if (!$this->option('write')) {
            $this->warn(count($toWrite) . ' account(s) would be given the market above. Nothing was written: pass --write.');

            return self::SUCCESS;
        }

        foreach ($toWrite as $id => $derived) {
            SalesChannelAccount::query()->whereKey($id)->update(['storefront_country' => $derived]);
        }

        $this->info(count($toWrite) . ' account(s) now carry the market their own settings name.');

        return self::SUCCESS;
    }
}
