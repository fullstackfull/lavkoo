<?php

namespace App\Services\Marketplace;

use App\Services\Storefront\StorefrontCountry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Whether the account a shop is paid into, and a paper it proves itself with, may name the one market they are for (K-V2).
 *
 * Each country's company pays its own shops, from its own bank. A shop that sells in two may be paid into two accounts, and a person who answers for one of
 * them may look after that one. A row that names no market serves every market, as each does today, and stays the whole shop's: only somebody who
 * holds every market touches it ({@see \App\Http\Middleware\EnsureSellerHoldsEveryMarket}). What is added is a second, narrower way in.
 *
 * A market is told here by its COUNTRY. Two storefronts of one country are paid by one company, so whoever holds one of them does not hold the country.
 */
final class AccountsPerMarket
{
    public const SWITCH = 'gcc.seller.accounts_per_market';

    /** The column that names the country, on each of the tables that may. */
    public const COLUMN = 'country';

    /** The field a form or the seller app names it with. */
    public const FIELD = 'market';

    public const ACCOUNTS = 'vendor_withdraw_method_infos';

    public const PAPERS = 'seller_verification_documents';

    public const PAYOUTS = 'vendor_payout_requests';

    public const CHANGES = 'vendor_bank_change_logs';

    public function __construct(private readonly SellerMarketScope $markets)
    {
    }

    public static function isOn(): bool
    {
        return filter_var(config(self::SWITCH, false), FILTER_VALIDATE_BOOLEAN);
    }

    /** Whether the rows of a table name their market: the setting is on and the migration has run. Nothing is asked of the database while it is off. */
    public static function areToldApartIn(string $table): bool
    {
        return self::isOn() && Schema::hasColumn($table, self::COLUMN);
    }

    /**
     * The countries whoever is asking holds whole, or null when nothing limits them: the owner of a shop with no grant, an administrator, a job.
     *
     * @return list<string>|null
     */
    public function countriesHeld(): ?array
    {
        $grant = $this->markets->marketsThatNarrow(grant: $this->markets->boundGrant() ?? $this->markets->panelGrant());

        return $grant === null ? null : array_values(array_filter(
            StorefrontCountry::served(),
            static fn (string $country): bool => array_diff(StorefrontCountry::storefrontsIn($country), $grant) === [],
        ));
    }

    /** Whether they may change a row of this country. One that names none is the whole shop's. */
    public function mayChange(?string $country): bool
    {
        $held = $this->countriesHeld();

        return $held === null || ($country !== null && in_array($country, $held, true));
    }

    /** Whether a row of this country is there for them to read. One that names none is, as it always was. */
    public function shows(?string $country): bool
    {
        return $country === null || $this->mayChange($country);
    }

    /** @return list<string> the countries a row may be filed under by whoever is asking */
    public function choices(): array
    {
        return $this->countriesHeld() ?? StorefrontCountry::served();
    }

    /** Whether a row may be filed under no country, for every market of the shop. */
    public function mayServeEveryMarket(): bool
    {
        return $this->countriesHeld() === null || $this->markets->holdsEveryMarket();
    }

    /** Whether the panel takes from whoever is asking what belongs to every market of the shop: the question its gate asks ({@see \App\Http\Middleware\EnsureSellerHoldsTheMarketNamed}). */
    public function opensWhatIsTheWholeShops(): bool
    {
        return !self::isOn() || $this->mayServeEveryMarket();
    }

    /** The country a request names, or null when it names none. An older app sends no field at all, which `$request->has()` tells apart. */
    public function countryNamedIn(Request $request): ?string
    {
        $named = $request->input(self::FIELD);

        return is_string($named) && trim($named) !== '' ? strtoupper(trim($named)) : null;
    }

    /**
     * What the seller app needs to ask for a market, and nothing while rows name none, so that an answer of before is byte for byte what it was.
     *
     * @return array<string, mixed>
     */
    public function offeredIn(string $table): array
    {
        return self::areToldApartIn($table) ? ['markets' => $this->choices(), 'may_serve_every_market' => $this->mayServeEveryMarket()] : [];
    }

    /** @return array<string, list<mixed>> the rule of the field, and none while rows name no market */
    public function rules(string $table): array
    {
        return self::areToldApartIn($table) ? [self::FIELD => ['nullable', 'string', Rule::in(StorefrontCountry::served())]] : [];
    }

    /**
     * The country to write on a row a request files. A request that has no such field leaves the row's own as it is.
     *
     * @return array<string, string|null>
     */
    public function attributesFrom(Request $request, string $table): array
    {
        return self::areToldApartIn($table) && $request->has(self::FIELD) ? [self::COLUMN => $this->countryNamedIn($request)] : [];
    }
}
