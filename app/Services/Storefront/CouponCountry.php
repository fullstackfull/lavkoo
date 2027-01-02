<?php

namespace App\Services\Storefront;

use App\Rules\NewCouponCountryInStaffScope;
use App\Services\Staff\StaffCountryScope;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * The storefront a coupon belongs to (GCC-05 slice 5). A coupon is three numbers with no unit (the discount, the minimum purchase, the cap), typed in one
 * currency, so it may be offered only by the storefront whose currency it was typed in. NULL in `coupons.storefront_country` is the default storefront's
 * coupon, in the platform's money, which is every coupon that exists today.
 *
 * While the storefront currency is switched off, or before the coupons migration has run on the default storefront, nothing here narrows anything, and a
 * query is left as it was (no predicate and no schema probe while off). A storefront other than the default one never meets a coupon before the column
 * exists: it meets none.
 */
final class CouponCountry
{
    private const TABLE = 'coupons';

    private const COLUMN = 'storefront_country';

    private const NEGATIVE_ANSWER_SECONDS = 30;

    /** @var array{value: bool, at: int}|null */
    private static ?array $columnAnswer = null;

    /** Whether coupons are stamped with, and read by, the storefront they belong to. */
    public static function isTracked(): bool
    {
        return app(StorefrontCurrency::class)->isEnabled() && self::columnReady();
    }

    /**
     * Keeps the coupons the storefront may offer: its own, and for the default storefront also those with no country. The storefront is the one given, else
     * the one the request is served from, else the default one (a panel and a queue see no storefront, and work in the platform's money).
     */
    public static function narrow(Builder $query, ?string $country = null): Builder
    {
        if (!app(StorefrontCurrency::class)->isEnabled()) {
            return $query;
        }

        return self::belongingTo(query: $query, country: $country ?? StorefrontCatalog::storefront() ?? StorefrontResolver::fromConfig()->defaultCountry());
    }

    /**
     * Keeps the coupons that are of this storefront by what they record, whether or not the storefronts have money of their own now: a coupon that was
     * typed for another one does not become the default storefront's when the currencies are switched off.
     */
    public static function belongingTo(Builder $query, string $country): Builder
    {
        $default = StorefrontResolver::fromConfig()->defaultCountry();
        $country = strtoupper($country);

        if (!self::columnReady()) {
            return $country === $default ? $query : $query->whereRaw('1 = 0');
        }

        $column = $query->getModel()->getTable() . '.' . self::COLUMN;

        return $country === $default
            ? $query->where(fn (Builder $inner): Builder => $inner->whereNull($column)->orWhere($column, $default))
            : $query->where($column, $country);
    }

    /**
     * Whether every one of these coupons exists and belongs to one of these countries (GCC-14c, G-11).
     *
     * A coupon with no country of its own is the DEFAULT storefront's, which is the rule narrow() already applies, and until the column
     * exists every coupon is: a shop that has not run the migration has one market's coupons, so holding the default country is holding all
     * of them. A coupon that does not exist is not covered, so an employee cannot learn which ids are coupons by asking.
     *
     * @param list<int|string> $couponIds
     * @param list<string> $countries
     */
    public static function allBelongTo(array $couponIds, array $countries): bool
    {
        $ids = array_values(array_unique($couponIds));

        if ($ids === [] || $countries === []) {
            return $ids === [];
        }

        $default = StorefrontResolver::fromConfig()->defaultCountry();
        $holdsTheDefault = in_array($default, $countries, true);

        if (!self::columnReady()) {
            return $holdsTheDefault && DB::table(self::TABLE)->whereIn('id', $ids)->count() === count($ids);
        }

        $coupons = DB::table(self::TABLE)->whereIn('id', $ids)->where(
            function (QueryBuilder $inner) use ($countries, $holdsTheDefault): void {
                $inner->whereIn(self::COLUMN, $countries);

                if ($holdsTheDefault) {
                    $inner->orWhereNull(self::COLUMN);
                }
            },
        );

        return $coupons->count() === count($ids);
    }

    /** The country a coupon belongs to, or null when it has none (or none is tracked). */
    public static function countryOf(int|string $couponId): ?string
    {
        if (!self::isTracked()) {
            return null;
        }

        $country = DB::table(self::TABLE)->where('id', $couponId)->value(self::COLUMN);

        return is_string($country) && $country !== '' ? $country : null;
    }

    /** The store a coupon is given in: its own, the default one for a coupon that names none, and null while coupons are not tracked. */
    public static function storeOf(int|string $couponId): ?string
    {
        return self::isTracked() ? self::countryOf(couponId: $couponId) ?? StorefrontResolver::fromConfig()->defaultCountry() : null;
    }

    /**
     * What a coupon that is created now records of its storefront: nothing while untracked, NULL for the default storefront and for a country that is not a
     * configured one (the coupon is then the default storefront's), the country otherwise.
     *
     * @return array<string, string|null>
     */
    public static function attributesOfNewCoupon(?string $requestedCountry): array
    {
        if (!self::isTracked()) {
            return [];
        }

        $country = strtoupper(trim((string) $requestedCountry));
        $configured = StorefrontResolver::fromConfig()->configuredCountries();

        return [self::COLUMN => $country !== '' && $country !== StorefrontResolver::fromConfig()->defaultCountry() && in_array($country, $configured, true) ? $country : null];
    }

    /**
     * The validation of the storefront field of a new coupon: a configured country, and for a storefront with its own currency, one whose currency is
     * active, because the amounts are typed in that currency and stored as typed. Nothing is validated while coupons are not tracked.
     *
     * For a RESTRICTED employee the storefront is also checked against the markets they work with (GCC-14c; G-11), and it is checked even
     * while coupons are untracked: a coupon stored with no country is the default market's, so an employee who does not hold the default
     * market may not create one either. This is the rule `StaffCouponRoutes` named as missing under `new_not_checked` -- the coupon form
     * offers every storefront whose currency is active, and the id-checking middleware has nothing to check on a coupon that does not exist
     * yet. It sits here rather than in the form request, as the product rule sits in `ProductCountry`, so that every writer of a new coupon
     * asks for it by asking what a new coupon must be.
     *
     * @return array<string, list<mixed>>
     */
    public static function newCouponRules(): array
    {
        $restricted = app(StaffCountryScope::class)->restricts();

        if (!self::isTracked()) {
            return $restricted ? [self::COLUMN => ['bail', new NewCouponCountryInStaffScope()]] : [];
        }

        $rules = ['bail', 'nullable', Rule::in(ProductCountry::options()), self::mustHaveAnActiveCurrency(...)];

        return [self::COLUMN => $restricted ? [...$rules, new NewCouponCountryInStaffScope()] : $rules];
    }

    /**
     * The storefronts the admin may type a coupon for: the default one, and every other that trades in its own currency and has it active.
     *
     * @return list<string>
     */
    public static function options(): array
    {
        $currency = app(StorefrontCurrency::class);
        $resolver = StorefrontResolver::fromConfig();

        return array_values(array_filter(
            ProductCountry::options(),
            static fn (string $country): bool => $currency->isReady(country: $country, currencyCode: $resolver->currencyOf($country)),
        ));
    }

    /** The mark the amounts of a coupon of this storefront are typed with: its currency's, else the platform's, which is what the form prints without a market. */
    public static function currencySymbolOf(string $country): string
    {
        $currency = app(StorefrontCurrency::class)->currencyOfSales($country);

        return (string) ($currency?->symbol ?? getCurrencySymbol(currencyCode: getCurrencyCode()));
    }

    /** Runs the callback in the money of the storefront the coupon belongs to, so an amount typed in dinars is shown as dinars. */
    public static function inMoneyOf(mixed $coupon, Closure $callback): mixed
    {
        return app(StorefrontCurrency::class)->within(country: data_get($coupon, self::COLUMN), callback: $callback);
    }

    /**
     * Whether a coupon's amounts can still be read and written in the money they were typed in. The default storefront's can always: they are in
     * the platform's own money. Another storefront's can while the currency it trades in is active; switched off, the platform's settings stand
     * again, and the three numbers would be read, shown and saved as if they had been typed in the platform's money.
     */
    public static function isInItsOwnMoney(int|string $couponId): bool
    {
        return !self::tradesWithoutItsCurrency((string) self::countryOf($couponId));
    }

    /**
     * The amounts of each coupon of a page, written in the money of its own storefront and keyed by the coupon's id: the discount, or its
     * percentage, which has no currency, the most that percentage takes off, and the minimum purchase. The rows are read one storefront at
     * a time, so a page that holds the coupons of several storefronts enters the money of each once rather than once a row.
     *
     * @param iterable<mixed> $coupons
     * @return array<int|string, array{discount: string, maximumDiscount: string|null, minimumPurchase: string}>
     */
    public static function amountsOfEach(iterable $coupons): array
    {
        $rowsOfCountry = [];

        foreach ($coupons as $coupon) {
            $rowsOfCountry[strtoupper(trim((string) data_get($coupon, self::COLUMN)))][] = $coupon;
        }

        $amounts = [];

        foreach ($rowsOfCountry as $country => $rows) {
            $amounts += self::amountsOfOneStorefront(country: (string) $country, coupons: $rows);
        }

        return $amounts;
    }

    /** Forgets what was learnt about the schema, for a test that builds its own tables. */
    public static function flush(): void
    {
        self::$columnAnswer = null;
    }

    /**
     * @param list<mixed> $coupons
     * @return array<int|string, array{discount: string, maximumDiscount: string|null, minimumPurchase: string}>
     */
    private static function amountsOfOneStorefront(string $country, array $coupons): array
    {
        if (self::tradesWithoutItsCurrency($country)) {
            $currencyCode = StorefrontResolver::fromConfig()->currencyOf($country);
            $decimals = app(StorefrontCurrency::class)->decimalsOf($currencyCode);

            return self::written(coupons: $coupons, write: static fn (float $amount): string => besideItsCode(written: amountInFigures(amount: $amount, decimals: $decimals, currencyCode: $currencyCode), currencyCode: $currencyCode));
        }

        return app(StorefrontCurrency::class)->within(
            country: $country,
            callback: static fn (): array => self::written(
                coupons: $coupons,
                write: static fn (float $amount): string => setCurrencySymbol(amount: usdToDefaultCurrency(amount: $amount), currencyCode: getCurrencyCode()),
            ),
        );
    }

    /**
     * @param list<mixed> $coupons
     * @param Closure(float): string $write
     * @return array<int|string, array{discount: string, maximumDiscount: string|null, minimumPurchase: string}>
     */
    private static function written(array $coupons, Closure $write): array
    {
        $amounts = [];

        foreach ($coupons as $coupon) {
            $amounts[data_get($coupon, 'id')] = [
                'discount' => data_get($coupon, 'discount_type') === 'percentage'
                    ? percentInFigures(figure: data_get($coupon, 'discount'))
                    : $write((float) data_get($coupon, 'discount')),
                'maximumDiscount' => data_get($coupon, 'max_discount') > 0 ? $write((float) data_get($coupon, 'max_discount')) : null,
                'minimumPurchase' => $write((float) data_get($coupon, 'min_purchase')),
            ];
        }

        return $amounts;
    }

    /**
     * Whether a storefront's coupons have lost the money they were typed in: it trades in its own currency and an operator has switched that
     * currency off. A country that is no longer a configured storefront keeps the platform's money, as it always did.
     */
    private static function tradesWithoutItsCurrency(string $country): bool
    {
        $resolver = StorefrontResolver::fromConfig();

        return $country !== ''
            && in_array($country, $resolver->configuredCountries(), true)
            && !app(StorefrontCurrency::class)->isReady(country: $country, currencyCode: $resolver->currencyOf($country));
    }

    private static function mustHaveAnActiveCurrency(string $attribute, mixed $country, Closure $fail): void
    {
        $country = is_string($country) ? strtoupper($country) : '';

        if (!app(StorefrontCurrency::class)->isReady(country: $country, currencyCode: StorefrontResolver::fromConfig()->currencyOf($country))) {
            $fail(translate('the_currency_of_this_storefront_is_not_active_so_a_coupon_cannot_be_typed_for_it'));
        }
    }

    private static function columnReady(): bool
    {
        $answer = self::$columnAnswer;
        if ($answer !== null && ($answer['value'] || time() - $answer['at'] < self::NEGATIVE_ANSWER_SECONDS)) {
            return $answer['value'];
        }

        $ready = Schema::hasColumn(self::TABLE, self::COLUMN);
        self::$columnAnswer = ['value' => $ready, 'at' => time()];

        return $ready;
    }
}
