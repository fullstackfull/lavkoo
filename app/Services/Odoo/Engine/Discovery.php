<?php

namespace App\Services\Odoo\Engine;

use App\Models\Odoo\OdooConnection;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\SalesChannels\Exceptions\ChannelUnavailableException;
use Illuminate\Contracts\Container\Container;

/** Asks a server what it is, which database is behind it, which companies the user is in, and what the user may do with every model a part works with. It only reads. */
class Discovery
{
    private const COMPANIES = 200;

    private const RIGHTS = ['read', 'create', 'write'];

    public function __construct(
        private readonly OdooClient $client,
        private readonly Line $line,
        private readonly DatabaseIdentity $identity,
        private readonly Shapes $shapes,
        private readonly WriteRegister $writes,
        private readonly Container $container,
    ) {
    }

    /** @throws OdooStoppedHere with the reason why it could not be told */
    public function look(int $accountId): OdooConnection
    {
        $account = SalesChannelAccount::query()->withoutGlobalScopes()->findOrFail($accountId);
        try {
            $instance = $this->client->discover($account);
        } catch (ChannelUnavailableException $refused) {
            throw new OdooStoppedHere('transport_' . $refused->reason);
        }
        if (!$instance->authenticated) {
            throw new OdooStoppedHere($instance->problems[0] ?? 'odoo_refused_the_key');
        }
        // What was asked for by a person is asked now, whatever rest the line was taking.
        OdooConnection::query()->where('account_id', $accountId)->update(['rests_until' => null]);
        $this->identity->look($accountId);
        $this->shapes->forget($accountId);

        $connection = OdooConnection::query()->where('account_id', $accountId)->firstOrFail();
        $connection->update(['found' => array_merge($connection->found ?? [], [
            'version' => $instance->serverVersion,
            'transport' => $instance->transport->value,
            'companies' => $this->companies($accountId),
            'warehouses' => $this->warehouses($accountId),
            'rights' => $this->rights($accountId, (int) $instance->majorVersion),
        ])]);

        return $connection;
    }

    /** @return list<string> */
    public function modelsInUse(): array
    {
        $models = array_map(static fn ($operation): string => $operation->model, array_values($this->writes->all()));
        foreach ($this->container->tagged(HearingRun::HEARERS) as $hearer) {
            /** @var HearsOdoo $hearer */
            $models[] = $hearer->model();
        }

        return array_values(array_unique($models));
    }

    /** @return list<array{id: int, name: string, currency: string}> */
    private function companies(int $accountId): array
    {
        return array_map(static fn (array $company): array => [
            'id' => (int) $company['id'], 'name' => (string) $company['name'], 'currency' => (string) ($company['currency_id'][1] ?? ''),
        ], $this->records($accountId, 'res.company', ['name', 'currency_id']));
    }

    /** @return list<array{id: int, name: string, code: string, company: int|null}> */
    private function warehouses(int $accountId): array
    {
        if ($this->shapes->of($accountId, 'stock.warehouse') === null) {
            return [];
        }

        return array_map(static fn (array $warehouse): array => [
            'id' => (int) $warehouse['id'], 'name' => (string) $warehouse['name'], 'code' => (string) $warehouse['code'], 'company' => $warehouse['company_id'][0] ?? null,
        ], $this->records($accountId, 'stock.warehouse', ['name', 'code', 'company_id']));
    }

    /**
     * @param list<string> $fields
     * @return list<array<string, mixed>>
     */
    private function records(int $accountId, string $model, array $fields): array
    {
        $answer = $this->line->call($accountId, static fn (OdooClient $client, SalesChannelAccount $account) => $client->page($account, $model, [], ['id', ...$fields], limit: self::COMPANIES));
        // A user of sales alone may not see the warehouses. That is a fact about the user and no fault of the connection.
        if (Line::reasonOf($answer) === 'odoo_refused_the_right') {
            return [];
        }

        return $answer->ok() ? $answer->records() : throw new OdooStoppedHere(Line::reasonOf($answer), $model);
    }

    /** @return array<string, array<string, bool>|null> by model; null where the server has no such model */
    private function rights(int $accountId, int $major): array
    {
        $rights = [];
        foreach ($this->modelsInUse() as $model) {
            if ($this->shapes->of($accountId, $model) === null) {
                $rights[$model] = null;
                continue;
            }
            foreach (self::RIGHTS as $right) {
                $answer = $this->line->call($accountId, static fn (OdooClient $client, SalesChannelAccount $account) => $client->mayDo($account, $model, $right, $major));
                if (!$answer->ok() && !$answer->isRefusal()) {
                    throw new OdooStoppedHere(Line::reasonOf($answer), $model);
                }
                $rights[$model][$right] = $answer->value === true;
            }
        }

        return $rights;
    }
}
