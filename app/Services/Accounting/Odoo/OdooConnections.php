<?php

namespace App\Services\Accounting\Odoo;

use App\Models\LegalEntity;
use App\Models\OdooAccountMapping;
use App\Models\SalesChannelAccount;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Eloquent\Builder;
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

    /** A connection made in the centre of the shops and Odoo. It keeps nobody's books here, so no method of this class answers it. */
    public const SHOP_CHANNEL = 'odoo_shop';

    public const CHANNELS = [self::CHANNEL, self::SHOP_CHANNEL];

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

    /** The connection that keeps this company's own books, and never another's in its place: null for a company that has none of its own. */
    public function keptFor(int $entityId): ?SalesChannelAccount
    {
        return $this->all()->firstWhere('legal_entity_id', $entityId);
    }

    /** The company whose books a connection posts into, or null for the platform-wide one. */
    public function entityOf(?SalesChannelAccount $connection): ?LegalEntity
    {
        $named = $connection?->legal_entity_id;

        return $named === null ? null : $this->registry->byId($named);
    }

    /**
     * Records which company's books a connection posts into, and writes the market from that company's own country. The chart it was mapped to goes with
     * it: the mapping is of that server's accounts, whichever company the server is said to keep.
     *
     * @throws InvalidArgumentException when the company is not an active row of the registry, or already has a connection of its own
     */
    public function attributeTo(SalesChannelAccount $connection, int|string|null $entityId): SalesChannelAccount
    {
        $before = $connection->legal_entity_id;

        if ($entityId === null || $entityId === '') {
            $connection->forceFill(['legal_entity_id' => null, 'storefront_country' => ''])->save();
            $this->fileTheMappingUnder($connection, from: $before, to: null);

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
        $this->fileTheMappingUnder($connection, from: $before, to: (int) $entity->id);

        return $connection;
    }

    /**
     * Files the mapping a connection was given under the company it keeps books for now (G1-12), so that giving the books a name does not leave every
     * fact unmapped. Only where it is certain that the rows are this connection's: a row carries the number Odoo gave the company and nothing about
     * the server, so a number another connection holds as well says nothing, and a row older than the connection was written for some other one. Rows
     * that are not certain stay where they are, and what is posted next is refused by name until somebody maps it.
     *
     * An approval was given for ONE company's books, so rows that leave a named company are to be approved again. Books that had no name keep theirs:
     * they are the same books.
     */
    private function fileTheMappingUnder(SalesChannelAccount $connection, ?int $from, ?int $to): void
    {
        $number = (int) $connection->setting('company_id', 0);

        if ($from === $to || $number < 1 || $connection->created_at === null || !OdooSchema::recordsTheCompany('odoo_account_mappings')
            || $this->isHeldByAnother($connection, $number)) {
            return;
        }

        $filedUnder = static fn (?int $entityId): Builder => OdooAccountMapping::query()
            ->withoutGlobalScopes()
            ->where('odoo_company_id', $number)
            ->where('legal_entity_id', $entityId ?? OdooSchema::NO_COMPANY);

        if ($filedUnder($to)->exists()) {
            return;
        }

        $filedUnder($from)
            ->where('created_at', '>=', $connection->created_at)
            ->update(['legal_entity_id' => $to ?? OdooSchema::NO_COMPANY] + ($from === null ? [] : ['approved_at' => null, 'approved_by' => null]));
    }

    /** Whether another connection reads the company of this number too. Asked of every connection there is, and not only of those this request may see. */
    private function isHeldByAnother(SalesChannelAccount $connection, int $number): bool
    {
        return SalesChannelAccount::query()
            ->withoutGlobalScopes()
            ->where('channel', self::CHANNEL)
            ->whereKeyNot($connection->getKey())
            ->get()
            ->contains(static fn (SalesChannelAccount $other): bool => (int) $other->setting('company_id', 0) === $number);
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
        $country = $this->countryOf($connection);
        // No second default here on purpose. `config/operational_costs.php` already defaults this to the riyal, and that file is the ONE
        // place the platform's Saudi default for the cost base currency is named (tests/Unit/Architecture/SaudiLiteralsAllowListTest
        // accounts for it there). Repeating 'SAR' as a fallback would add a second Saudi default for the plan to find and move, which is
        // what that guard counts, and it could never be reached: the config file is tracked and always loaded.
        $configured = strtoupper((string) config('operational_costs.base_currency'));

        if ($country === null) {
            return $configured;
        }

        $resolver = StorefrontResolver::fromConfig();

        // A company registered for a country this platform has no storefront configured for keeps the platform's own books: it is a
        // configuration this installation has not finished, and guessing a currency for it would put a figure in the wrong money.
        return in_array($country, $resolver->countriesServed(), true) ? strtoupper($resolver->currencyOf($country)) : $configured;
    }

    /**
     * The country of the company whose books a connection keeps, whatever that company's status is: one that has stopped selling still has its last
     * months to reconcile, and in its own money. Null for the platform-wide connection, and for every connection while legal entities are off.
     */
    private function countryOf(?SalesChannelAccount $connection): ?string
    {
        if ($connection?->legal_entity_id === null || !$this->registry->isEnabled() || !$this->registry->isMigrated()) {
            return null;
        }

        $country = LegalEntity::query()->whereKey($connection->legal_entity_id)->value('country');

        return $country === null ? null : strtoupper((string) $country);
    }
}
