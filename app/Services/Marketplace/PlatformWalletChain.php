<?php

namespace App\Services\Marketplace;

use App\Models\AdminWallet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Schema;

/**
 * Which row of the platform's OWN wallet an amount belongs to (E-17.3).
 *
 * `admin_wallets` has held exactly one row since the platform was built -- `admin_id` 1 -- and every figure on it is a running total:
 * `commission_earned`, `inhouse_earning`, `delivery_charge_earned`, `total_tax_collected`, `pending_amount` and `withdrawn`. That is right
 * while the platform sells in one market: one company, one currency, one set of totals.
 *
 * It stops being right the moment a second market sells. The selling company differs and the currency differs, and the totals add them
 * anyway, so a platform that earned 100 SAR in Riyadh and 100 AED in Dubai reports 200 of nothing -- and, worse than on a seller's ledger,
 * nothing on this table records which was which, so the two cannot be told apart again afterwards.
 *
 * So a chain of the platform's own money is named by the company and the currency, and this class is the one place that says so. Everything
 * that books the platform's earnings narrows its query here, so the eight writers cannot disagree about which row an amount goes into.
 *
 * ## The unlabelled row is the base chain
 *
 * Every installation has one row with both columns empty, holding years of Saudi money. An order that names no company and no currency --
 * which is every order placed before markets existed -- belongs to that same chain, so the history stays in one piece instead of a new row
 * appearing beside it. The base chain therefore matches a row labelled with the base currency AND a row labelled with nothing, exactly as
 * {@see LedgerChain} does on the seller ledger.
 *
 * ## Dormant until it is switched on
 *
 * While `gcc.ledgers.platform_wallet_keyed_by_entity_and_currency` is off this adds NOTHING to a caller's query: the switch is read before
 * anything else, the caller's own statement is handed back byte for byte, not one extra statement is made and not one figure moves. Saudi Arabia is the live market and its money is one company in one currency, so turning the switch on moves no figure
 * there either -- the split only has an effect once a second company or a second currency books money.
 *
 * ## What this does NOT do
 *
 * It takes no lock. The platform's wallet has never been locked -- these writers read the row and save it, and two concurrent deliveries
 * can already lose one another's increment -- and narrowing which row they read changes nothing about that. Serialising the platform's own
 * totals is a separate change with its own evidence to gather, and pretending this one did it would be worse than saying so.
 *
 * It does not restate the figures already on the single row: those are Saudi money and stay where they are, which is what makes the base
 * chain the unlabelled one.
 *
 * And it does not change what a SCREEN shows. A reader that asks for "the" platform wallet still reads the base chain, which is the Saudi
 * figures it has always shown; the platform's position across markets is reported per company and currency by
 * {@see \App\Services\PlatformAdmin\PlatformMarketFigures}, which never adds two currencies together, and that is the reader to extend
 * rather than teaching the dashboard's single card to sum six markets.
 */
final class PlatformWalletChain
{
    /**
     * The platform's own account on this table, for the one writer that has to NAME it rather than narrow by it: the opener of a chain's
     * row. Not a configurable value anywhere in this codebase -- every writer spells the literal 1 -- and readers take the account from
     * the caller's own query, for the reason {@see self::narrow()} gives.
     */
    public const PLATFORM_ADMIN_ID = 1;

    public const ENTITY_COLUMN = 'legal_entity_id';

    public const CURRENCY_COLUMN = 'currency_code';

    private const TABLE = 'admin_wallets';

    private function __construct(
        public readonly ?int $legalEntityId,
        public readonly string $currency,
        private readonly bool $currencyIsTheBaseOne,
        public readonly bool $isKeptApart,
    ) {
    }

    /**
     * The chain the platform's share of this order belongs to: the company the order was sold by and the currency it was sold in, both
     * read from the order's own record (GCC-05 and GCC-13 stamped them there).
     *
     * An order that carries neither -- every order of the platform today -- is the base chain, so its money goes where it has always gone.
     * The row is whatever the caller already holds: an `Order` model or the plain row a helper read, asked for its columns by name and
     * never asked for a column it does not carry.
     */
    public static function ofTheOrder(object|array|null $order): self
    {
        return self::named(
            legalEntityId: self::columnOf(row: $order, column: self::ENTITY_COLUMN),
            currencyLabel: self::columnOf(row: $order, column: self::CURRENCY_COLUMN),
        );
    }

    /**
     * The base chain, for the platform's money that belongs to no order: the auction commission, which names a bid and not a sale, and any
     * reader asking for the platform's own wallet without one. It is the Saudi chain while the default storefront is Saudi, which is what
     * those sites booked into before a chain existed.
     */
    public static function theBaseChain(): self
    {
        return self::named(legalEntityId: null, currencyLabel: null);
    }

    /** Whether the platform's money is kept in a chain of its own per company and currency, or in the one row the platform has always had. */
    public static function areKeptApart(): bool
    {
        return (bool) config('gcc.ledgers.platform_wallet_keyed_by_entity_and_currency');
    }

    /**
     * Whether a row of the platform's wallet can carry the company and the currency at all: the migration has run. `admin_wallets` comes
     * from the installation dump, so a host that has not migrated keeps the one row rather than refusing to book a sale.
     */
    public static function columnsAreRecorded(): bool
    {
        return Schema::hasTable(self::TABLE)
            && Schema::hasColumn(self::TABLE, self::ENTITY_COLUMN)
            && Schema::hasColumn(self::TABLE, self::CURRENCY_COLUMN);
    }

    /**
     * Narrows a query the caller has ALREADY keyed to the platform's account down to this chain.
     *
     * **It does not name the account itself, and that is the whole of why it takes a query.** While chains are not kept apart the query is
     * handed straight back, so the statement issued is the CALLER'S OWN, byte for byte -- which is what dormancy on this table means and
     * what a pin that hashes the statement text measures. The twelve writers of this table do not spell the account the same way: seven
     * write `where('admin_id', 1)` and the rest `where(['admin_id' => 1])`, which `Builder::where()` NESTS and so parenthesises, and one --
     * the refund reversal of an in-house earning -- keys by the ORDER'S OWN seller rather than by the literal 1. Deciding the account here
     * would have rewritten all three of those, and the third is not even the same expression: `seller_is = 'admin'` implies `seller_id = 1`
     * by a convention every writer of an order in this repository follows, not by a rule the schema enforces, so substituting the literal
     * would have moved a Saudi figure's query on a path nobody asked to change. Measured, not reasoned about: the parenthesised and plain
     * spellings differ in text with identical bindings, and the refund site's binding differed outright.
     *
     * So the account stays each caller's, and what this adds -- and adds only once chains are kept apart -- is "...and of this company and
     * this currency", which is all of E-17.3.
     */
    public function narrow(Builder $query): Builder
    {
        if (!$this->isKeptApart || !self::columnsAreRecorded()) {
            return $query;
        }

        return $query
            ->where(self::ENTITY_COLUMN, $this->legalEntityId)
            ->where(fn (Builder $ofThisCurrency): Builder => $this->sameCurrency($ofThisCurrency));
    }

    /** This chain's row out of a query the caller has keyed to the account, or null while the table holds none for it. */
    public function rowOf(Builder $query): ?AdminWallet
    {
        return $this->narrow($query)->first();
    }

    /**
     * What a row of this chain carries in the two key columns, for a writer about to open one. Nothing while chains are not kept apart or
     * before the migration has run, so the row opened then is byte for byte the row opened before this class existed.
     */
    public function keyForWriting(): array
    {
        if (!$this->isKeptApart || !self::columnsAreRecorded()) {
            return [];
        }

        return [
            self::ENTITY_COLUMN => $this->legalEntityId,
            self::CURRENCY_COLUMN => $this->currencyIsTheBaseOne ? null : $this->currency,
        ];
    }

    /** This chain in the words a message to an operator uses. */
    public function describe(): string
    {
        return sprintf(
            'currency %s and selling company %s',
            $this->currency !== '' ? $this->currency : 'none',
            $this->legalEntityId === null ? 'none' : (string) $this->legalEntityId,
        );
    }

    /**
     * The store's settings are read only once chains are kept apart. While they are not, the chain is `admin_id = 1` whatever it is named,
     * so resolving the base currency would be a query spent on an answer no query of this class would use -- and dormancy on this table is
     * measured in statements, not only in figures.
     */
    private static function named(int|string|null $legalEntityId, ?string $currencyLabel): self
    {
        $keptApart = self::areKeptApart();
        $ledger = app(VendorLedger::class);
        $named = $ledger->currencyCode(label: $currencyLabel);
        $base = $keptApart ? $ledger->currencyCode(label: $ledger->baseCurrency()) : '';

        return new self(
            legalEntityId: $legalEntityId === null ? null : (int) $legalEntityId,
            currency: $named !== '' ? $named : $base,
            currencyIsTheBaseOne: $named === '' || $named === $base,
            isKeptApart: $keptApart,
        );
    }

    /** A column of a row the caller already holds, asked for by name, answering null for a row that does not carry it. */
    private static function columnOf(object|array|null $row, string $column): int|string|null
    {
        if ($row === null) {
            return null;
        }

        $value = is_array($row) ? ($row[$column] ?? null) : ($row->{$column} ?? null);

        return $value === '' ? null : $value;
    }

    /** The rows whose money is in this chain's currency: the ones labelled with it, and for the base chain the unlabelled ones too. */
    private function sameCurrency(Builder $query): Builder
    {
        $column = self::CURRENCY_COLUMN;
        $query = $query->whereRaw("UPPER(TRIM(COALESCE({$column}, ?))) = ?", ['', $this->currency]);

        if (!$this->currencyIsTheBaseOne) {
            return $query;
        }

        return $query->orWhereNull($column)->orWhereRaw("TRIM({$column}) = ''");
    }
}
