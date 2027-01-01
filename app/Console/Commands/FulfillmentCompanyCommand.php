<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SkipsUntilMigrated;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\Providers\Bosta\BostaPickups;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedCompanies;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedGoods;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedRefusal;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedService;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedStatements;
use App\Services\Fulfillment\Providers\Entrusted\EntrustedStockBook;
use App\Services\Fulfillment\Providers\Flextock\FlextockPlaces;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Console\Command;

/** What a person does by hand with the account of a company the shop speaks to directly, until the panel has a page for it. Each act still needs its operation open. */
class FulfillmentCompanyCommand extends Command
{
    use SkipsUntilMigrated;

    protected $signature = 'fulfillment:company
        {act : places, goods, stock, pickup-places, courier or statement}
        {account : the number of the account}
        {--service=fulfilment : shipping or fulfilment}
        {--file= : a CSV file: the places of Flextock, or a statement}
        {--keep : keep the lines of the statement, which are only shown without it}
        {--from= : the company\'s number of the place the courier comes to}
        {--day= : the day the courier comes, as 2027-01-31}
        {--name= : who hands the parcels over}
        {--phone= : the telephone of that person}';

    protected $description = 'Read the places, goods, stock or statement of an account spoken to directly, or ask its courier to come';

    public function handle(EntrustedCompanies $companies, EntrustedGoods $goods, EntrustedStockBook $stock, EntrustedStatements $statements, BostaPickups $pickups, FlextockPlaces $flextock): int
    {
        if (!config('fulfillment.enabled')) {
            $this->line('Fulfillment integrations are disabled; nothing to do.');

            return self::SUCCESS;
        }
        if ($this->notMigratedYet()) {
            return self::SUCCESS;
        }
        $id = (int) $this->argument('account');

        try {
            $service = EntrustedService::tryFrom((string) $this->option('service')) ?? throw EntrustedRefusal::because('provider_account_missing');
            $said = match ($this->argument('act')) {
                'places' => $this->places($companies->accountOrRefuse($id, $service), $companies, $flextock),
                'goods' => $goods->propose($id),
                'stock' => ['read' => $stock->read($id)],
                'pickup-places' => $pickups->locations($id),
                'courier' => $pickups->ask(accountId: $id, leavesFrom: (string) $this->option('from'), day: (string) $this->option('day'), contact: ['name' => (string) $this->option('name'), 'phone' => (string) $this->option('phone')])
                    ->only(['id', 'state', 'wanted_on', 'parcels', 'last_error']),
                'statement' => $this->option('keep') ? ['new' => $statements->import($id, $this->file())] : $statements->preview($id, $this->file()),
                default => throw EntrustedRefusal::because('entrusted_company_has_no_such_errand', (string) $this->argument('act')),
            };
        } catch (EntrustedRefusal|ProviderUnavailableException $refusal) {
            $this->error($refusal->getMessage());

            return self::FAILURE;
        }
        $this->line(json_encode($said, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    /** @return array{listed: int, missing: int} @throws EntrustedRefusal */
    private function places(ProviderConfig $account, EntrustedCompanies $companies, FlextockPlaces $flextock): array
    {
        return $companies->places($account) instanceof FlextockPlaces ? $flextock->import($account, $this->file()) : $companies->places($account)->read($account);
    }

    /** @throws EntrustedRefusal */
    private function file(): string
    {
        $path = (string) $this->option('file');

        return is_file($path) && is_readable($path) ? (string) file_get_contents($path) : throw EntrustedRefusal::because('entrusted_file_cannot_be_read');
    }
}
