<?php

namespace App\Services\Odoo\Channels\Odoo;

use App\Enums\Odoo\OdooDomain;
use App\Models\ChannelStatement;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Contracts\Scopes;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\RemoteRef;
use Illuminate\Contracts\Container\Container;

/** The documents Odoo holds of a statement, by the ties that were written down. It asks no server. */
final class DocumentsOfASettlement
{
    public function __construct(private readonly Container $container)
    {
    }

    /** @return list<RemoteRef>|null null where the work with Odoo is not there or not open for settlements, which is not the same as having no document */
    public function of(ChannelStatement $statement): ?array
    {
        if (!$this->container->bound(LinkBook::class) || !$this->container->bound(Scopes::class)) {
            return null;
        }
        $source = $statement->source;
        $scopes = array_filter($this->container->make(Scopes::class)->openFor(OdooDomain::Settlements), static fn ($scope): bool => $scope->legalEntityId === $source->legal_entity_id
            && in_array($scope->storefrontCountry, ['', $source->storefront_country], true) && in_array($scope->channel, ['', $source->provider], true));
        if ($scopes === []) {
            return null;
        }

        return array_values(array_filter(array_map(
            fn ($scope): ?RemoteRef => $this->container->make(LinkBook::class)->remoteOf(scope: $scope, local: new LocalRef(type: 'channel_settlement', id: (string) $statement->id), model: 'account.move'),
            $scopes,
        )));
    }
}
