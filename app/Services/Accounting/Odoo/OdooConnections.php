<?php

namespace App\Services\Accounting\Odoo;

use App\Models\LegalEntity;
use App\Models\SalesChannelAccount;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Which Odoo connection a legal entity's books go to (H2-10).
 *
 * There was one connection for the whole platform -- `SalesChannelAccount::where('channel', 'odoo')->orderBy('id')->first()`, written out
 * in four controllers and a command -- and no record of whose books it was. With one selling company that is right and is what every
 * installation has. With a company per country it is the fault this exists to close: a Kuwaiti cost settled by a Kuwaiti account would have
 * been drafted into the Saudi company's journal, in Saudi riyals, under the Saudi company's reference series, and the figures would have
 * added up.
 *
 * **A connection is chosen by ENTITY, and the market follows the entity rather than the other way round.** That is the opposite direction
 * from a sales-channel account (where the market is declared and the company is the one registered for it), and it is the right one here: an
 * Odoo company is a set of BOOKS, which belong to a legal person, and the country is a fact about that person. So the operator picks the
 * company from the registry and `storefront_country` is written from the entity's own country.
 *
 * **One entity, one connection.** Enforced here and not by a unique key, deliberately: the key would have to be
 * `(channel, legal_entity_id)`, and that is WRONG for the sales channels, where two seller ids of one market legitimately share one selling
 * company. A rule that is right for one channel and wrong for the others does not belong in the schema.
 *
 * **The connection that names NO entity is the platform-wide one**: the row every installation has today, and the fallback for an entity
 * that has none of its own, so a platform with one connection answers exactly as it did whichever entity is asked about. `null` asked for
 * gives that row, which is what every caller that knows nothing about entities gets.
 */
final class OdooConnections
{
    public const CHANNEL = 'odoo';

    public function __construct(private readonly LegalEntityRegistry $registry)
    {
    }

    /** Every Odoo connection, oldest first. */
    public function all(): Collection
    {
        return SalesChannelAccount::query()->where('channel', self::CHANNEL)->orderBy('id')->get();
    }

    /**
     * The connection whose books this entity's entries belong in: the one that names it, else the platform-wide one, else -- on an
     * installation whose single connection was saved before entities existed and names a different one -- the oldest, which is what every
     * caller read before this existed.
     */
    public function forEntity(int|string|null $entityId): ?SalesChannelAccount
    {
        $connections = $this->all();

        if ($entityId !== null && $entityId !== '') {
            $named = $connections->firstWhere('legal_entity_id', (int) $entityId);

            if ($named !== null) {
                return $named;
            }
        }

        return $connections->firstWhere(static fn (SalesChannelAccount $connection): bool => $connection->legal_entity_id === null)
            ?? $connections->first();
    }

    /** The company whose books a connection posts into, or null for the platform-wide one. */
    public function entityOf(?SalesChannelAccount $connection): ?LegalEntity
    {
        $named = $connection?->legal_entity_id;

        return $named === null ? null : $this->registry->byId($named);
    }

    /**
     * Records which company's books a connection posts into, and writes the market from that company's own country.
     *
     * @throws InvalidArgumentException when the company is not an active row of the registry, or already has a connection of its own
     */
    public function attributeTo(SalesChannelAccount $connection, int|string|null $entityId): SalesChannelAccount
    {
        if ($entityId === null || $entityId === '') {
            $connection->forceFill(['legal_entity_id' => null, 'storefront_country' => ''])->save();

            return $connection;
        }

        if (!$this->registry->isEnabled() || !$this->registry->isMigrated()) {
            throw new InvalidArgumentException('Legal entities are not switched on, so there is no company to post for.');
        }

        $entity = $this->registry->byId($entityId);

        if ($entity === null) {
            throw new InvalidArgumentException('That company is not an active company of the registry.');
        }

        $taken = $this->all()->first(static fn (SalesChannelAccount $other): bool => (int) $other->legal_entity_id === (int) $entity->id && $other->getKey() !== $connection->getKey());

        if ($taken !== null) {
            throw new InvalidArgumentException("{$entity->legal_name} already posts through the connection '{$taken->name}'. One company keeps one set of books.");
        }

        $connection->forceFill(['legal_entity_id' => (int) $entity->id, 'storefront_country' => (string) $entity->country])->save();

        return $connection;
    }

    /** Whether more than one company's books are kept here, which is what makes a chooser worth showing. */
    public function areSeveral(): bool
    {
        return $this->all()->count() > 1;
    }

    /**
     * The money a connection's books are kept in: the currency of the country its company sells in, falling back to the platform's
     * configured cost currency for the platform-wide connection.
     *
     * The ENTITY's country and not the connection's own setting, because the books belong to the company; a connection naming no company
     * answers what `odoo:reconcile` and the cost ledger answered before this existed, so nothing about a one-company platform moves.
     */
    public function currencyOf(?SalesChannelAccount $connection): string
    {
        $entity = $this->entityOf($connection);
        // No second default here on purpose. `config/operational_costs.php` already defaults this to the riyal, and that file is the ONE
        // place the platform's Saudi default for the cost base currency is named (tests/Unit/Architecture/SaudiLiteralsAllowListTest
        // accounts for it there). Repeating 'SAR' as a fallback would add a second Saudi default for the plan to find and move, which is
        // what that guard counts, and it could never be reached: the config file is tracked and always loaded.
        $configured = strtoupper((string) config('operational_costs.base_currency'));

        if ($entity === null) {
            return $configured;
        }

        $resolver = StorefrontResolver::fromConfig();
        $country = strtoupper((string) $entity->country);

        // A company registered for a country this platform has no storefront configured for keeps the platform's own books: it is a
        // configuration this installation has not finished, and guessing a currency for it would put a figure in the wrong money.
        return in_array($country, $resolver->configuredCountries(), true) ? strtoupper($resolver->currencyOf($country)) : $configured;
    }
}
