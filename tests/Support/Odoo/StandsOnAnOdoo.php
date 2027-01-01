<?php

namespace Tests\Support\Odoo;

use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooClient;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\SalesChannels\Support\ChannelOperations;

/**
 * The same test on the simulator of each release, which is what CI runs, and on a real test Odoo, which is what `scripts/odoo-lab/lab.sh accept <release>` runs.
 *
 * It reaches both in one way only, over HTTP with the client of the shop, so that what passes on one is asked of the other word for word.
 */
trait StandsOnAnOdoo
{
    use StandsOnFakeOdoo;

    /** @var array<string, mixed> the ids of the lab by name */
    protected array $here;

    /** @return array<string, array{0: string}> */
    public static function releasesAtHand(): array
    {
        $real = self::realOdoo();

        return $real === null ? self::releasesOfOdoo() : ["the real {$real['release']}" => [$real['release']]];
    }

    /** @return array<string, mixed>|null */
    private static function realOdoo(): ?array
    {
        $where = getenv('ODOO_LAB_WHERE');

        return is_string($where) && $where !== '' ? json_decode($where, true, flags: JSON_THROW_ON_ERROR) : null;
    }

    protected function standOnAnOdoo(string $release): void
    {
        $this->buildSalesChannelSchema();
        $this->buildOdooSchema();
        $this->buildOdooEngine();
        cache()->flush();
        $real = self::realOdoo();
        if ($real === null) {
            $this->fakeOdoo = FakeOdooServer::lab($release)->listen('https://books.example.test');
        }
        $this->here = $real ?? $this->fakeOdoo->where();
    }

    protected function isReal(): bool
    {
        return self::realOdoo() !== null;
    }

    /** A connection of a user of the lab: `shop`, the narrow integration user; `catalogue`, who keeps goods and books too; `reader`. */
    protected function connectionOf(string $login): SalesChannelAccount
    {
        $account = $this->odooConnection(signedIn: false);
        $account->update([
            'name' => "Odoo as {$login}",
            'settings' => ['base_url' => $this->here['base_url'], 'database' => $this->here['database'], 'login' => $login],
            'capability_approvals' => ($account->capability_approvals ?? []) + [ChannelOperations::SCOPE_ODOO_BUSINESS => ['by' => 1, 'at' => '2027-07-01T00:00:00Z']],
        ]);
        app(ChannelCredentialStore::class)->save($account, ['api_key' => $this->here['users'][$login]['key']]);
        $this->assertTrue(app(OdooClient::class)->discover($account->fresh())->authenticated);

        return $account->fresh();
    }

    protected function hand(string $login = 'shop', string $company = 'north'): OdooHand
    {
        return new OdooHand($this->connectionOf($login), $this->here['companies'][$company]);
    }
}
