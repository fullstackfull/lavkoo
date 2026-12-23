<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SkipsUntilSalesChannelsMigrated;
use App\Models\SalesChannelAccount;
use App\Services\SalesChannels\Amazon\AmazonAccountCountries;
use Illuminate\Console\Command;
use InvalidArgumentException;

class SalesChannelsAmazonCountriesCommand extends Command
{
    use SkipsUntilSalesChannelsMigrated;

    protected $signature = 'channels:amazon-countries
        {account? : the sales channel account id to leave with one country (default: only name the accounts of several)}
        {--keep= : the country the account keeps, for example SA}
        {--admin= : the id of the administrator who asks for it, for the audit trail}';

    protected $description = 'Name the Amazon accounts that hold marketplaces of several countries and, asked for one of them, leave it with one country';

    public function handle(AmazonAccountCountries $countries): int
    {
        if ($this->notMigratedYet()) {
            return self::SUCCESS;
        }
        if ($this->argument('account') === null) {
            $spanning = $countries->accountsOfSeveral();
            foreach ($spanning as $account) {
                $this->line(sprintf('#%d %s: %s', $account->id, $account->name, implode(', ', array_map(static fn (string $country): string => $country === '' ? 'a marketplace this platform does not know' : $country, $countries->of($account)))));
            }
            $this->line(sprintf('%d Amazon accounts hold marketplaces of several countries. Nothing was changed.', count($spanning)));

            return self::SUCCESS;
        }

        $account = SalesChannelAccount::where('channel', 'amazon')->find((int) $this->argument('account'));
        $admin = (int) $this->option('admin');
        if ($account === null || $admin < 1) {
            $this->error($account === null ? 'There is no such Amazon account.' : 'Say who asks for it with --admin.');

            return self::FAILURE;
        }

        try {
            $countries->keepOnly($account, strtoupper(trim((string) $this->option('keep'))), $admin);
        } catch (InvalidArgumentException $refused) {
            $this->error($refused->getMessage());

            return self::FAILURE;
        }
        $this->line(sprintf('Account #%d now sells in %s alone.', $account->id, strtoupper(trim((string) $this->option('keep')))));
        $this->warn('Its connection result, its approvals and its permission to write were withdrawn: test the connection and give them again on its page.');
        $this->line('Its next complete reading of the listings marks the ones of the other country as no longer seen. The other country\'s account reads its own.');

        return self::SUCCESS;
    }
}
