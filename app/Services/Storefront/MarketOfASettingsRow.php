<?php

namespace App\Services\Storefront;

use App\Services\Staff\StaffCountryScope;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Which market the panel writes a settings row of a shop for (A1-10): an offline payment method, a withdrawal method, a top-up bonus, a delivery country or
 * post code, a tracking script.
 *
 * The form names it. An employee kept to some markets names one of theirs and is never told that another exists; one kept to a single market need not name it;
 * one kept to several who names none is refused, because a row with no market is the DEFAULT storefront's, and that is the one they are least likely to have
 * meant. Everybody else who names none writes for the default storefront, as every row was written before there were others. What a row that names none means
 * is {@see StorefrontMarketRows}' to say; who reads a row is {@see \App\Models\Scopes\OneMarketsSettingsRowScope}'s.
 */
final class MarketOfASettingsRow
{
    /** The field a form names it with, and the column it is kept in. */
    public const FIELD = StorefrontMarketRows::COLUMN;

    /** Money a country's one company pays or gives: these rows name a country and never a second shop in it. */
    private const OF_A_COUNTRY = ['withdrawal_methods', 'add_fund_bonus_categories'];

    public function __construct(private readonly StorefrontMarketRows $rows, private readonly StaffCountryScope $staff)
    {
    }

    /** Whether rows of this table are told apart by market at all: a form asks nothing, and a list names nothing, while they are not. */
    public function isAsked(string $table): bool
    {
        return $this->rows->applies($table);
    }

    /** @return list<string> the markets whoever is signed in may write a row of this table for */
    public function choices(string $table): array
    {
        $markets = $this->isAsked($table) ? StorefrontResolver::fromConfig()->configuredCountries() : [$this->rows->defaultCountry()];
        $held = $this->staff->countriesOf(auth('admin')->user());

        if (in_array($table, self::OF_A_COUNTRY, true)) {
            $markets = array_values(array_unique(array_map(StorefrontCountry::of(...), $markets)));
            $held = $held === null ? null : array_map(StorefrontCountry::of(...), $held);
        }

        return $held === null ? $markets : array_values(array_intersect($markets, $held));
    }

    /**
     * The market a request writes for.
     *
     * @throws ValidationException when it names one that is not theirs, or none where only they can say which
     */
    public function namedIn(Request $request, string $table): string
    {
        $choices = $this->choices($table);
        $named = $request->input(self::FIELD);
        $named = is_string($named) ? strtoupper(trim($named)) : '';

        return match (true) {
            $named !== '' && in_array($named, $choices, true) => $named,
            $named === '' && $this->staff->countriesOf(auth('admin')->user()) === null => $this->rows->defaultCountry(),
            $named === '' && count($choices) === 1 => $choices[0],
            default => throw ValidationException::withMessages([self::FIELD => translate('choose_one_of_the_markets_you_work_with')]),
        };
    }

    /** The one market a page shows the rows of, where it can show one market only: the one it was asked for, else the first of theirs. */
    public function shownBy(Request $request, string $table): string
    {
        $choices = $this->choices($table);
        $asked = $request->query(self::FIELD);
        $default = $this->rows->defaultCountry();

        return is_string($asked) && in_array($asked, $choices, true) ? $asked : (in_array($default, $choices, true) ? $default : $choices[0] ?? $default);
    }

    /**
     * The columns a new row is given, or the key that tells one market's row from another's. A row of the default storefront names none, as each always has.
     *
     * @return array<string, string|null>
     */
    public function attributesFrom(Request $request, string $table): array
    {
        $market = $this->namedIn($request, $table);

        return $this->isAsked($table) ? [self::FIELD => $this->storedAs($market)] : [];
    }

    /** The market a row is of, whether it says so or not. */
    public function of(Model $row): string
    {
        $named = strtoupper(trim((string) $row->getAttribute(self::FIELD)));

        return $named === '' ? $this->rows->defaultCountry() : $named;
    }

    /** Keeps a query of rows, already read past every scope, to the ones of one market. */
    public function onlyOf(Builder $rows, string $table, string $market): Builder
    {
        return $this->isAsked($table) ? $rows->where(self::FIELD, $this->storedAs($market)) : $rows;
    }

    /**
     * The rows a panel offers for ONE order: those of the market it was placed in, whatever the panel itself may see.
     *
     * @template TRow of Model
     * @param Collection<int, TRow> $rows
     * @return Collection<int, TRow>
     */
    public function servedIn(Collection $rows, string $table, ?string $market): Collection
    {
        $market = trim((string) $market) === '' ? $this->rows->defaultCountry() : $market;

        return $rows->filter(fn (Model $row): bool => $this->rows->rowIsServedIn($table, $row->getAttribute(self::FIELD), $market))->values();
    }

    /** Runs a callback in the money of a row's market: what is typed in a market's own currency is kept in it, and printed in it. */
    public function inMoneyOf(string $market, Closure $callback): mixed
    {
        return withinTheMarketOf(market: $market, callback: $callback);
    }

    /** A market as it is chosen in a form: its name in the language of the page, and the currency it sells in. */
    public function nameOf(string $market): string
    {
        $resolver = StorefrontResolver::fromConfig();
        $name = StorefrontChoice::nameOf(country: $market);

        return in_array($market, $resolver->configuredCountries(), true) ? $name . ' (' . $resolver->currencyOf($market) . ')' : $name;
    }

    /** The mark the amounts of a row of this market are typed and printed with. */
    public function currencySymbolOf(string $market): string
    {
        return $this->inMoneyOf(market: $market, callback: static fn (): string => (string) getCurrencySymbol(currencyCode: getCurrencyCode(type: 'default')));
    }

    private function storedAs(string $market): ?string
    {
        return $market === $this->rows->defaultCountry() ? null : $market;
    }
}
