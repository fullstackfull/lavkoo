<?php

namespace Tests\Support\Odoo;

use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooPolicy;
use App\Models\Odoo\OdooScopeRow;
use App\Models\SalesChannelAccount;
use App\Services\Accounting\Odoo\OdooTransport;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Engine\DatabaseIdentity;
use App\Services\Odoo\Engine\Installation;
use App\Services\SalesChannels\Support\ChannelOperations;

/**
 * The engine switched on, a connection, and scopes that a test opens itself. For every part's tests, on top of `BuildsSalesChannelSchema` and `BuildsOdooWorld`.
 *
 *     $this->buildSalesChannelSchema();
 *     $this->buildOdooSchema();
 *     $this->buildOdooEngine();
 *     $scope = $this->openOdooScope(account: $this->odooEngineConnection());
 *     $this->setOdooPolicy($scope, OdooDomain::Sales, SyncDirection::ToOdoo);
 */
trait OpensOdooScopes
{
    /** Leaves out the parts that are there by now, so that a test counts its own and nobody else's. */
    protected function onlyTagged(string $tag, string ...$these): void
    {
        (function () use ($tag, $these): void {
            $this->tags[$tag] = $these;
        })->call($this->app);
    }

    protected function buildOdooEngine(bool $isOn = true): void
    {
        (require database_path('migrations/2027_07_01_100000_create_the_odoo_engine.php'))->up();
        (require database_path('migrations/2027_07_01_100100_hear_a_hint_of_odoo_and_keep_what_a_preview_found.php'))->up();
        Installation::forget();
        config(['odoo.enabled' => true, 'odoo.external_writes_enabled' => true, 'odoo.rate_limits.default.max' => 100000]);
        app(Installation::class)->rowOrNew()->update(['is_on' => $isOn]);
    }

    /** A connection that may do business in Odoo and post nothing into its books by itself. */
    protected function odooEngineConnection(OdooTransport $transport = OdooTransport::Json2): SalesChannelAccount
    {
        $account = $this->odooConnection(transport: $transport);
        $account->update(['capability_approvals' => ($account->capability_approvals ?? []) + [ChannelOperations::SCOPE_ODOO_BUSINESS => ['by' => 1, 'at' => '2027-07-01T00:00:00Z']]]);

        return $account->fresh();
    }

    /** The database is looked at, as the centre does it, so an Odoo must answer already. */
    protected function openOdooScope(SalesChannelAccount $account, int $companyId = 1, string $country = '', string $channel = '', ?int $legalEntityId = null): OdooScope
    {
        $row = OdooScopeRow::query()->create([
            'account_id' => $account->id, 'database_id' => app(DatabaseIdentity::class)->look($account->id)->id, 'company_id' => $companyId,
            'storefront_country' => $country, 'channel' => $channel, 'legal_entity_id' => $legalEntityId, 'is_open' => true,
        ]);

        return app(Scopes::class)->byId($row->id);
    }

    /** @param array<string, mixed> $more columns of the policy: `fields`, `operations`, `settings`, `decides` */
    protected function setOdooPolicy(OdooScope $scope, OdooDomain $domain, SyncDirection $direction, array $more = []): OdooPolicy
    {
        return OdooPolicy::query()->updateOrCreate(['scope_id' => $scope->id, 'domain' => $domain->value], $more + [
            'direction' => $direction->value, 'starts_on' => now()->subYear()->toDateString(), 'previewed_at' => now(),
        ]);
    }
}
