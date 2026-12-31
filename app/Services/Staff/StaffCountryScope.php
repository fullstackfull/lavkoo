<?php

namespace App\Services\Staff;

use App\Models\Admin;
use App\Models\SalesChannelAccount;
use App\Models\Scopes\StaffCountryChannelAccountScope;
use App\Services\Marketplace\LedgerChain;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\SalesChannels\Inventory\InventoryLocationMarket;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\HomeCountry;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontCategoryShippingCosts;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontCurrency;
use App\Services\Storefront\StorefrontMarketRows;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontShippingMethods;
use App\Services\Storefront\StorefrontVisibility;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The countries the signed-in employee works with (GCC-14c, slices 1 to 3: the product screens, the order, POS and refund screens, and the shared layout, the dashboard
 * and the reports, of the admin panel).
 *
 * It is the only place that knows the switch (`gcc.staff.country_scopes`), the table of countries and how they become an employee's scope. The switch ships off and
 * acts as off until the table and `products.storefront_country` exist: nothing is read then, and every answer is the one the panel has always given.
 *
 * An employee with no row is unrestricted, so turning the switch on changes nothing until a country is assigned. With rows the employee is restricted to the
 * countries that are still configured; a stored value that names none grants nothing, and an employee whose values all grant nothing is restricted to nothing,
 * never widened. The master admin is never restricted.
 *
 * A row names a COUNTRY, and what it becomes is the storefronts that stand in it ({@see StorefrontCountry}): the rows an employee is narrowed over record the
 * storefront they belong to, and somebody who works for a country works with every shop in it. For a country with one shop the two are the same code.
 *
 * What a request is narrowed to lives on that request alone (never in the container, a static or the cache), so the next request of the same process, a queue
 * worker and a console command start unbound.
 *
 * A row may name the role the employee works with in its country (g:254, `gcc.staff.country_roles`, which ships off). This class says which role that is and holds no
 * opinion of what a role allows: `StaffModuleAccess` does. A request is then narrowed to the countries whose role holds the module of its route, so every list, search,
 * export and count that narrows by the employee's countries narrows by this as well, and a record of any other country answers like one that does not exist.
 */
final class StaffCountryScope
{
    public const SWITCH = 'gcc.staff.country_scopes';

    /** What turning {@see SWITCH} off again means once the panel has more than one market's rows in it (M1-18). */
    public const OFF_IS_ONE_MARKET = 'gcc.staff.off_is_one_market';

    public const TABLE = 'admin_country_scopes';

    /** The permission the orders and the refund requests are read with, wherever they are read. */
    private const MODULE_OF_THE_ORDERS = 'orders';

    private const MASTER_ADMIN_ROLE_ID = 1;

    public const GRANTED_BY = 'granted_by';

    public const EXPIRES_AT = 'expires_at';

    /** The setting that lets a row carry a role of its own (g:254). Off as it ships: a role saved on a row is then asked by nobody. */
    public const COUNTRY_ROLES = 'gcc.staff.country_roles';

    /** The role a row names for its country; empty means the employee's own. */
    public const ROLE = 'admin_role_id';

    /** Whether a scope row carries its grant trail. Asked once per process: every bind of a request asks it. */
    private static ?bool $rowsRecordTheirGrant = null;

    /** Whether a scope row has the column of a role. Asked once per process, for the same reason. */
    private static ?bool $rowsCanNameARole = null;

    /** The orders a request lists: their lists, counters and exports. */
    public const SUBJECT_ORDERS = 'orders';

    /** The refund requests a request lists. */
    public const SUBJECT_REFUNDS = 'refunds';

    /** The order lines a request reads: their lists, sums and counts, each through the order it belongs to. */
    public const SUBJECT_ORDER_LINES = 'order_lines';

    /** The money records of orders a request reads (`order_transactions`), each through the order it belongs to. */
    public const SUBJECT_ORDER_TRANSACTIONS = 'order_transactions';

    /** The money records of refunds a request reads (`refund_transactions`), each through the order line it is about. */
    public const SUBJECT_REFUND_TRANSACTIONS = 'refund_transactions';

    /**
     * The wallet ledger rows a request reads (`wallet_transactions`), each by the market the ROW records -- not through an order, because a
     * movement may have none: a top-up by an administrator, a conversion of points, a bonus.
     */
    public const SUBJECT_WALLET_TRANSACTIONS = 'wallet_transactions';

    /** The loyalty ledger rows a request reads (`loyalty_point_transactions`), by the market the row records, for the same reason. */
    public const SUBJECT_LOYALTY_TRANSACTIONS = 'loyalty_point_transactions';

    /** The returns a request lists (`return_shipments`), each through the order it is a return of (slice 5). */
    public const SUBJECT_RETURNS = 'returns';

    /** The fulfilments a request lists (`order_fulfillments`), each through the order it ships (slice 5). */
    public const SUBJECT_FULFILLMENTS = 'fulfillments';

    /** The provider shipments a request lists (`provider_fulfillments`), each through the order the provider is shipping (slice 6). */
    public const SUBJECT_PROVIDER_FULFILLMENTS = 'provider_fulfillments';

    /** The ledger payouts a request lists (`vendor_payout_requests`), each through the market of the shop whose money it moves (G-14.2). */
    public const SUBJECT_PAYOUTS = 'payouts';

    /** The withdrawal requests of shops a request lists (`withdraw_requests`), each through the market of the shop, as a payout is (G-14.2). */
    public const SUBJECT_SELLER_WITHDRAWS = 'seller_withdraws';

    /** The withdrawal requests and the cash hand-overs of riders a request lists, each through the currency its row names (G-14.2, i:140). */
    public const SUBJECT_RIDER_MONEY = 'rider_money';

    /** The banners and the deals a request lists, each by the markets it is mapped to (a:234): a promotion shown in none of the employee's is not listed. */
    public const SUBJECT_PROMOTIONS = 'promotions';

    private const REQUEST_ATTRIBUTE = 'staff_country_scope';

    /** Every country the employee of a bound request holds, whatever the roles of the rows keep of them for this request. */
    private const HELD_ATTRIBUTE = 'staff_country_scope_held';

    private const SUBJECTS_ATTRIBUTE = 'staff_country_scope_subjects';

    /** Whether the switch is on. Nothing else is asked while it is off. */
    public function isOn(): bool
    {
        return filter_var(config(self::SWITCH, false), FILTER_VALIDATE_BOOLEAN);
    }

    /** Whether scopes are enforced: the switch is on and both the table of countries and the column of the products exist. */
    public function enabled(): bool
    {
        return $this->isOn() && $this->tablesReady();
    }

    /** Whether there is anything to narrow BY: the table of countries and the column of the products. Asked by both states of the switch. */
    private function tablesReady(): bool
    {
        return Schema::hasTable(self::TABLE) && Schema::hasColumn('products', StorefrontCatalog::COLUMN);
    }

    /**
     * The market the panel is left with once the country scopes have been turned OFF AGAIN, or null while nothing is left behind (M1-18).
     *
     * Off used to mean "narrow nothing", which is the right answer for the platform of today -- one market, one country's rows, no column
     * to narrow by -- and the WRONG answer AFTER the switch has been used. A second market's rows are then in the tables, every scope row
     * that was written stops being read, and the employee who was restricted to Dubai is served Riyadh's products, orders, refunds and
     * money. So turning the switch off was never a way of stopping the feature; it was a way of handing every employee every market, which
     * is the thing the criterion asks a switch not to do.
     *
     * Off now means ONE MARKET, as `gcc.storefronts.off_is_one_market` already means for the catalogue: the panel is the market the platform
     * started as (`gcc.storefronts.default_country`), and the rows of the markets that were added stay out of every screen until the switch
     * is turned on again. Nothing is deleted and no scope row is rewritten, so turning it back on restores exactly what was granted.
     *
     * It ships off (`gcc.staff.off_is_one_market`) and off is today's behaviour in every detail. It is inert until there is something to
     * narrow by, so a platform that never ran the storefront migration is untouched whatever the switch says.
     *
     * The platform admin API is NOT answered from here ({@see countriesOfAdmin}): it is a cross-country API by design, reached only through
     * its own switch, and what it serves an admin is bounded by that admin's own `platform_admin_grants` row and not by this one.
     */
    private function theMarketLeftBehind(): ?string
    {
        if ($this->isOn() || !filter_var(config(self::OFF_IS_ONE_MARKET, false), FILTER_VALIDATE_BOOLEAN) || !$this->tablesReady()) {
            return null;
        }

        return StorefrontResolver::fromConfig()->defaultCountry();
    }

    /**
     * What an employee is restricted to while the switch is off and one market is left behind: that market, and never more than the rows
     * they were granted already allowed.
     *
     * The overlap and not the market alone, because this branch may only ever narrow. An employee granted Dubai alone is restricted to
     * NOTHING once the panel is one Saudi market: they were never granted Riyadh, and a switch being turned off is not a grant. An employee
     * who holds no row is restricted to the one market, which is what every employee of a one-market platform already sees.
     *
     * @return list<string>|null
     */
    private function countriesOfTheMarketLeftBehind(int $adminId, ?int $roleId): ?array
    {
        $market = $this->theMarketLeftBehind();

        if ($market === null) {
            return null;
        }

        $granted = $this->resolve(adminId: $adminId, roleId: $roleId);

        return $granted === null ? [$market] : array_values(array_intersect($granted, [$market]));
    }

    /**
     * Resolves the employee of a request and binds the result to that request: their countries, and once a row of theirs names a role the ones whose role holds the
     * module of the route.
     *
     * @return list<string>|null the countries the request is narrowed to, or null when it is not narrowed
     */
    public function bind(Request $request, ?Admin $admin): ?array
    {
        return $this->bindForModules(request: $request, admin: $admin, modules: StaffModuleAccess::modulesOf(request: $request));
    }

    /**
     * Narrows what the rest of a bound request reads by the module of WHAT IS READ instead of the module of its route: a screen that reads several kinds of things, or
     * sits on a route that names no module, says before each read which permission that read is. Nothing changes for an employee whose rows name no role.
     */
    public function readFor(Request $request, ?Admin $admin, string $module): void
    {
        if ($this->restricts() && $this->rowsMayNameARole()) {
            $this->bindForModules(request: $request, admin: $admin, modules: [[$module]]);
        }
    }

    /**
     * @param list<list<string>> $modules
     * @return list<string>|null
     */
    private function bindForModules(Request $request, ?Admin $admin, array $modules): ?array
    {
        $held = $this->countriesHeldBy(admin: $admin);
        $countries = $this->keepWhereTheRoleHolds(admin: $admin, countries: $held, modules: $modules);
        $request->attributes->set(self::HELD_ATTRIBUTE, $held);
        $request->attributes->set(self::REQUEST_ATTRIBUTE, $countries);

        return $countries;
    }

    /**
     * The countries an employee is restricted to for the module of the current route, resolved without binding anything to the request: for what reads shared data that every
     * employee is served from, and for what narrows what it hands back itself. {@see countriesHeldBy} answers for the employee whatever their rows' roles hold.
     *
     * @return list<string>|null null when the employee is not restricted
     */
    public function countriesOf(?Admin $admin): ?array
    {
        return $this->countriesFor(admin: $admin, modules: StaffModuleAccess::modulesOf(request: request()));
    }

    /**
     * {@see countriesOf} for the modules that are named, whatever route is open and where none is: a worker, or an address that is asked about.
     *
     * @param list<list<string>> $modules
     * @return list<string>|null null when the employee is not restricted
     */
    public function countriesFor(?Admin $admin, array $modules): ?array
    {
        return $this->keepWhereTheRoleHolds(admin: $admin, countries: $this->countriesHeldBy(admin: $admin), modules: $modules);
    }

    /**
     * Keeps the countries whose role holds one of the modules of every list; all of them while no row in force names a role, and nothing is asked then.
     *
     * @param list<string>|null $countries
     * @param list<list<string>> $modules
     * @return list<string>|null
     */
    private function keepWhereTheRoleHolds(?Admin $admin, ?array $countries, array $modules): ?array
    {
        if ($countries === null || $countries === [] || $modules === [] || !$this->rowsMayNameARole()) {
            return $countries;
        }

        $access = app(StaffModuleAccess::class);

        return array_reduce(
            $modules,
            static fn (array $kept, array $anyOf): array => $access->countriesHolding(admin: $admin, countries: $kept, permissions: $anyOf),
            $countries,
        );
    }

    /**
     * Every country an employee is restricted to, whatever the roles of their rows hold: for what asks each thing it reads for a permission of its own, such as the search of
     * the header, whose hits are orders, products and customers alike.
     *
     * @return list<string>|null null when the employee is not restricted
     */
    public function countriesHeldBy(?Admin $admin): ?array
    {
        if ($admin === null || $this->isMasterAdmin(roleId: $admin->admin_role_id)) {
            return null;
        }

        return $this->enabled()
            ? $this->resolve(adminId: (int) $admin->getKey(), roleId: $admin->admin_role_id)
            : $this->countriesOfTheMarketLeftBehind(adminId: (int) $admin->getKey(), roleId: $admin->admin_role_id);
    }

    /**
     * {@see countriesHeldBy} for the employees of a list, asked once for all of them: whether somebody has rows and which of them are still in force stay two questions.
     *
     * @param iterable<Admin> $admins
     * @return array<int, list<string>|null> by employee
     */
    public function countriesHeldByEach(iterable $admins): array
    {
        $admins = collect($admins)->keyBy(static fn (Admin $admin): int => (int) $admin->getKey());
        if (!$this->enabled()) {
            return $admins->map(fn (Admin $admin): ?array => $this->countriesHeldBy(admin: $admin))->all();
        }

        $held = $admins->reject(fn (Admin $admin): bool => $this->isMasterAdmin(roleId: $admin->admin_role_id))->keys();
        $rows = DB::table(self::TABLE)->whereIn('admin_id', $held);
        $stored = (clone $rows)->distinct()->pluck('admin_id')->flip();
        $inForce = $this->onlyWhatIsStillInForce(rows: $rows)->orderBy('country')->get(['admin_id', 'country'])->groupBy('admin_id');

        return $admins->map(fn (Admin $admin, int $id): ?array => $stored->has($id)
            ? $this->storefrontsOf(countries: $inForce->get($id, collect())->map(static fn (object $row): string => (string) $row->country)->all())
            : null)->all();
    }

    /**
     * What the shared layout of every admin page reads of the orders (the counters of its sidebar and the latest pending orders of its header) is narrowed to the employee's
     * countries on the screens that no middleware bound: the layout is rendered after the screen, so it binds the request itself, once, when nothing has.
     *
     * Those figures are orders and refunds whatever screen they sit beside, so the countries are the ones whose role holds {@see MODULE_OF_THE_ORDERS} and not the ones of
     * the screen: a page of the Saudi reports counts no Saudi order for an employee who works with the orders of Kuwait alone.
     */
    public function narrowLayout(Request $request, ?Admin $admin): void
    {
        if (!$request->attributes->has(self::REQUEST_ATTRIBUTE)) {
            $this->bind(request: $request, admin: $admin);
        }

        $this->readFor(request: $request, admin: $admin, module: self::MODULE_OF_THE_ORDERS);
        $this->narrowTo(request: $request, subjects: [self::SUBJECT_ORDERS, self::SUBJECT_REFUNDS]);
    }

    /**
     * What the rows of an employee make of their scope, whatever the switch says: null for the master admin and for an employee with no row, otherwise the
     * storefronts of the stored countries that are configured, which may be none.
     *
     * @return list<string>|null
     */
    public function resolve(int $adminId, ?int $roleId): ?array
    {
        if ($this->isMasterAdmin(roleId: $roleId)) {
            return null;
        }

        // Read TWICE on purpose (G1-14). An employee with NO row is unrestricted on this platform, so "ignore the expired rows" written as
        // one query would turn the last row's expiry into a privilege escalation on a timer: the employee would hold no country and be
        // read as unrestricted. Whether the employee HAS rows and which of them are still in force are two different questions, and an
        // employee whose every row has expired is restricted to NOTHING.
        $stored = $this->storedCountriesOf(adminId: $adminId);
        if ($stored === []) {
            return null;
        }

        return $this->storefrontsOf(countries: $this->countriesStillInForceFor(adminId: $adminId));
    }

    /**
     * @param list<string> $countries those of the rows in force
     * @return list<string> the storefronts of the ones that are configured
     */
    private function storefrontsOf(array $countries): array
    {
        $countries = array_intersect($countries, $this->configuredCountries());
        $granted = array_values(array_unique(array_merge([], ...array_map(StorefrontCountry::storefrontsIn(...), array_values($countries)))));
        sort($granted);

        return $granted;
    }

    /** Whether a scope row can record who granted it and when it ends, and whether anything should read or write those. */
    public function rowsRecordTheirGrant(): bool
    {
        return self::$rowsRecordTheirGrant ??= Schema::hasTable(self::TABLE)
            && Schema::hasColumn(self::TABLE, self::GRANTED_BY)
            && Schema::hasColumn(self::TABLE, self::EXPIRES_AT);
    }

    /**
     * The countries of an employee whose grant has not ended: every row of theirs before the expiry column exists, which is the same
     * answer, since a row that cannot record an end never ends.
     *
     * @return list<string>
     */
    public function countriesStillInForceFor(int $adminId): array
    {
        return $this->onlyWhatIsStillInForce(rows: DB::table(self::TABLE)->where('admin_id', $adminId)->orderBy('country'))
            ->pluck('country')
            ->map(static fn ($country): string => (string) $country)
            ->all();
    }

    private function onlyWhatIsStillInForce(QueryBuilder $rows): QueryBuilder
    {
        return $rows->when($this->rowsRecordTheirGrant(), static fn (QueryBuilder $rows): QueryBuilder => $rows
            ->where(static fn (QueryBuilder $row) => $row->whereNull(self::EXPIRES_AT)->orWhere(self::EXPIRES_AT, '>', now())));
    }

    /** Forgets what was read about the scope table's shape, for a test that migrates it mid-run. */
    public static function forgetTheSchema(): void
    {
        self::$rowsRecordTheirGrant = null;
        self::$rowsCanNameARole = null;
    }

    /** Whether a role named on a row is asked: the setting is on and the migration has run. Nothing is read of the database while it is off. */
    public function rowsMayNameARole(): bool
    {
        return filter_var(config(self::COUNTRY_ROLES, false), FILTER_VALIDATE_BOOLEAN) && $this->rowsCanNameARole();
    }

    /** Whether a scope row can record a role at all, for what writes and lists the rows whatever the setting says. */
    public function rowsCanNameARole(): bool
    {
        return self::$rowsCanNameARole ??= Schema::hasTable(self::TABLE) && Schema::hasColumn(self::TABLE, self::ROLE);
    }

    /** Whether anybody's row names a role, for what tells the operator that nothing asks it yet. */
    public function aRowNamesARole(): bool
    {
        return $this->rowsCanNameARole() && DB::table(self::TABLE)->whereNotNull(self::ROLE)->exists();
    }

    /**
     * The role each country an employee holds names, for the countries still in force: null where the row names none, which is the employee's own role. Empty when roles are
     * not asked, when the employee is not restricted and when no country is in force.
     *
     * A row names a country, so its role answers for every storefront that stands there: a second shop is not one the own role decides alone.
     *
     * @return array<string, int|null> by storefront
     */
    public function rolesByCountryOf(Admin $admin): array
    {
        $countries = $this->rowsMayNameARole() ? $this->countriesHeldBy(admin: $admin) : null;
        if ($countries === null || $countries === []) {
            return [];
        }

        $named = DB::table(self::TABLE)->where('admin_id', (int) $admin->getKey())->whereNotNull(self::ROLE)->pluck(self::ROLE, 'country');

        return array_combine($countries, array_map(static function (string $storefront) use ($named): ?int {
            $roleId = $named->get(StorefrontCountry::of($storefront));

            return $roleId === null ? null : (int) $roleId;
        }, $countries));
    }

    private function isMasterAdmin(?int $roleId): bool
    {
        return $roleId === self::MASTER_ADMIN_ROLE_ID;
    }

    /**
     * Every value stored for an employee, damaged ones included.
     *
     * @return list<string>
     */
    public function storedCountriesOf(int $adminId): array
    {
        return DB::table(self::TABLE)->where('admin_id', $adminId)->orderBy('country')->pluck('country')->map(static fn ($country): string => (string) $country)->all();
    }

    /**
     * Every country the platform knows, open or not: a country's catalogue is prepared before its storefront opens. A second shop in a country is not one of
     * them: its rows are reached through the country it stands in.
     *
     * @return list<string>
     */
    public function configuredCountries(): array
    {
        return StorefrontCountry::served();
    }

    /**
     * The countries the rows of an admin restrict them to, for what is not a screen of the admin panel and so has nothing bound to its request: the platform admin API reads it for
     * the admin who signs in to it, on every request. It is the rule of `bind()` without the binding, read from the rows as they are now and kept nowhere. The admin may have been
     * loaded without their role, which is then read.
     *
     * @return list<string>|null null when the admin is not restricted: the switch is off or not enforced, they are the master admin, or they hold no row
     */
    public function countriesOfAdmin(Admin $admin): ?array
    {
        if (!$this->isOn()) {
            return null;
        }

        $roleId = $this->roleOf(admin: $admin);

        return $roleId === self::MASTER_ADMIN_ROLE_ID || !$this->enabled() ? null : $this->resolve(adminId: (int) $admin->getKey(), roleId: $roleId);
    }

    private function roleOf(Admin $admin): ?int
    {
        return array_key_exists('admin_role_id', $admin->getAttributes()) ? $admin->admin_role_id : Admin::query()->whereKey($admin->getKey())->value('admin_role_id');
    }

    /** @return list<string>|null what the current request is narrowed to: null when it is not narrowed, an empty list when it may see nothing */
    public function boundCountries(): ?array
    {
        $bound = request()->attributes->get(self::REQUEST_ATTRIBUTE);

        return is_array($bound) ? $bound : null;
    }

    public function restricts(): bool
    {
        return $this->boundCountries() !== null;
    }

    /**
     * Narrows the orders, or the refund requests, that the rest of a bound request reads. Products are narrowed as soon as a request is bound; an order is not, because an
     * action that changes one runs on the real data (the count of a customer's delivered orders that decides a referral bonus, the number of orders that gives the next order
     * id, the uses of a coupon): only what a screen lists, and only the actions that say so, are narrowed. A request that is not bound is never narrowed.
     *
     * @param list<string> $subjects
     */
    public function narrowTo(Request $request, array $subjects): void
    {
        if ($this->restricts()) {
            $request->attributes->set(self::SUBJECTS_ATTRIBUTE, array_values(array_unique([...$this->narrowedSubjects(), ...$subjects])));
        }
    }

    /**
     * For a page no registry has a rule for, which counts some orders beside what it is about: the rest of the request reads these subjects as the employee's own lists show them.
     *
     * @param list<string> $subjects
     */
    public function readAsTheEmployee(Request $request, ?Admin $admin, array $subjects): void
    {
        if ($this->bind(request: $request, admin: $admin) !== null) {
            $this->narrowTo(request: $request, subjects: $subjects);
        }
    }

    /**
     * Narrows a read of the orders that is not made through the model (a sum or a count over the table), as the scope of the orders narrows the model, when the current request is
     * narrowed for them. A request that is not narrowed gets the query back as it was.
     */
    public function narrowRawOrders(QueryBuilder $query, string $orderIdColumn): QueryBuilder
    {
        $countries = $this->narrowedCountries(subject: self::SUBJECT_ORDERS);

        if ($countries !== null) {
            StaffOrderVisibility::constrainOrders(query: $query, orderIdColumn: $orderIdColumn, countries: $countries);
        }

        return $query;
    }

    public function narrows(string $subject): bool
    {
        return $this->narrowedCountries(subject: $subject) !== null;
    }

    /** @return list<string>|null the countries the queries of a subject are narrowed to in the current request: null when they are not narrowed, an empty list when none may be seen */
    public function narrowedCountries(string $subject): ?array
    {
        $bound = $this->boundCountries();

        if ($bound === null || !in_array($subject, $this->narrowedSubjects(), true)) {
            return null;
        }

        // G1-11: a role may hold the named permission to read customer TRANSACTIONS of every country -- the finance reader the requirement
        // names -- while the rest of that employee's panel stays narrowed. It lifts the four transaction subjects and nothing else, it is
        // held by no role until an operator adds it, and it can only widen what this scope governs: see StaffEveryCountryTransactions.
        if (app(StaffEveryCountryTransactions::class)->granted(admin: auth('admin')->user(), subject: $subject)) {
            return null;
        }

        return $bound;
    }

    /** @return list<string> */
    private function narrowedSubjects(): array
    {
        $subjects = request()->attributes->get(self::SUBJECTS_ATTRIBUTE);

        return is_array($subjects) ? $subjects : [];
    }

    public function allows(string $country): bool
    {
        $bound = $this->boundCountries();

        return $bound === null || in_array($country, $bound, true);
    }

    /**
     * Keeps the countries the current request may work with, in the order they were given. A request that is not narrowed keeps them all.
     *
     * @param list<string> $countries
     * @return list<string>
     */
    public function narrow(array $countries): array
    {
        $bound = $this->boundCountries();

        return $bound === null ? $countries : array_values(array_intersect($countries, $bound));
    }

    /**
     * The country the rows of a bulk import are saved in for the current request, or null when the request is not narrowed. The sheet has no country column, so every row
     * takes one country: with countries tracked, the only country of the employee, as its own shop; while they are not, the default of the table, which has to be one of
     * theirs. An employee with several countries, or none, has no such country and may not import.
     */
    public function countryOfImportedRows(bool $countriesAreTracked): ?string
    {
        $bound = $this->boundCountries();

        return match (true) {
            $bound === null => null,
            $countriesAreTracked => $this->theOnlyCountryHeld(),
            default => in_array(HomeCountry::code(), $bound, true) ? HomeCountry::code() : null,
        };
    }

    /**
     * The one country the employee of this request holds, for what takes a country as understood because there is only one; null when there are several or none.
     *
     * Counted over every country they HOLD and not over the ones a role leaves them for this request: a role that takes the second country away must not turn "say which one"
     * into an answer nobody gave, and what was refused before a row could name a role stays refused.
     */
    private function theOnlyCountryHeld(): ?string
    {
        $bound = $this->boundCountries();

        return $bound === null || $this->countryAllStandIn(storefronts: $this->countriesHeldInThisRequest()) === null ? null : $this->countryAllStandIn(storefronts: $bound);
    }

    /**
     * The one country these storefronts stand in, which is the key of its own shop, or null when they stand in several or there are none. A second shop in a
     * country does not make somebody who works for that country alone one who works with two.
     *
     * @param list<string> $storefronts
     */
    private function countryAllStandIn(array $storefronts): ?string
    {
        $countries = array_values(array_unique(array_map(StorefrontCountry::of(...), $storefronts)));

        return count($countries) === 1 ? $countries[0] : null;
    }

    /** @return list<string> */
    private function countriesHeldInThisRequest(): array
    {
        $held = request()->attributes->get(self::HELD_ATTRIBUTE);

        return is_array($held) ? $held : ($this->boundCountries() ?? []);
    }

    /** @return string|null the language key of why a narrowed request may not import a sheet, or null when it may or the request is not narrowed */
    public function whyItMayNotImport(bool $countriesAreTracked): ?string
    {
        $bound = $this->boundCountries();
        if ($bound === null || $this->countryOfImportedRows(countriesAreTracked: $countriesAreTracked) !== null) {
            return null;
        }

        return $countriesAreTracked && count($this->countriesHeldInThisRequest()) > 1
            ? 'the_import_sheet_has_no_country_and_your_account_works_with_more_than_one'
            : 'the_products_of_this_sheet_would_be_saved_in_a_country_your_account_does_not_work_with';
    }

    /**
     * Whether every one of these products exists and belongs to a country the current request may work with. A request that is not narrowed may work with every
     * product, existing or not: the screens answer for an unknown one as they always did.
     *
     * @param list<int> $productIds
     */
    public function coversEveryProduct(array $productIds): bool
    {
        $bound = $this->boundCountries();
        $ids = array_values(array_unique($productIds));
        if ($bound === null || $ids === []) {
            return true;
        }

        return DB::table('products')->whereIn('id', $ids)->whereIn(StorefrontCatalog::COLUMN, $bound)->count() === count($ids);
    }

    /**
     * Whether every one of these coupons belongs to a country the current request may work with. A request that is not narrowed may work
     * with every coupon, existing or not: the screens answer for an unknown one as they always did.
     *
     * The rule of which country a coupon belongs to is CouponCountry's and stays there -- a coupon with none is the default storefront's.
     *
     * @param list<int|string> $couponIds
     */
    public function coversEveryCoupon(array $couponIds): bool
    {
        $bound = $this->boundCountries();
        $ids = array_values(array_unique($couponIds));

        if ($bound === null || $ids === []) {
            return true;
        }

        return CouponCountry::allBelongTo(couponIds: $ids, countries: $bound);
    }

    /**
     * Whether every market each of these promotions runs in is one the current request may work with (a:234): who may CHANGE a banner or a deal.
     *
     * A promotion belongs to a SET of markets and the set is the mapping's (`StorefrontVisibility`), which stays the only place that says what
     * naming none means: every market, so such a promotion needs an employee who holds them all. While no promotion can name a market --
     * storefronts are off, or the mapping has not been migrated -- there is nothing to judge one by, and the screens answer as they always did.
     *
     * @param string $entityType the entity type `StorefrontVisibility` maps this kind of promotion by
     * @param list<int> $promotionIds
     */
    public function coversEveryPromotion(string $entityType, array $promotionIds): bool
    {
        $bound = $this->boundCountries();

        return $bound === null || !StorefrontVisibility::isTracked() || collect($promotionIds)->every(
            static fn (int $promotionId): bool => array_diff(StorefrontVisibility::reachOf(entityType: $entityType, entityId: $promotionId), $bound) === [],
        );
    }

    /**
     * Whether each of these promotions runs in at least one market the current request may work with (a:234): who is SHOWN a banner or a deal,
     * and so who may put a product of their own market into a deal that runs in it.
     *
     * @param string $entityType the entity type `StorefrontVisibility` maps this kind of promotion by
     * @param list<int> $promotionIds
     */
    public function isShownEveryPromotion(string $entityType, array $promotionIds): bool
    {
        $bound = $this->boundCountries();

        return $bound === null || !StorefrontVisibility::isTracked() || collect($promotionIds)->every(
            static fn (int $promotionId): bool => array_intersect(StorefrontVisibility::reachOf(entityType: $entityType, entityId: $promotionId), $bound) !== [],
        );
    }

    /**
     * Whether the current request may write what every market shares about its promotions (a:234): the order a deal shows its products in, or
     * whether the home page shows the shops' clearance sales. Such a setting changes all of the markets at once, as a promotion that names no
     * market runs in all of them, so it needs an employee who holds them all -- and, like it, is judged only while a promotion can name one.
     */
    public function coversWhatEveryMarketShares(): bool
    {
        $bound = $this->boundCountries();

        return $bound === null || !StorefrontVisibility::isTracked() || array_diff($this->configuredCountries(), $bound) === [];
    }

    /**
     * Whether the money of every one of these sellers belongs to a market the current request may work with (G-14, second criterion).
     *
     * A seller's money -- a withdrawal approved, a payout paid -- is the business of the market the shop sells in, and that rule already
     * exists in ONE place: `SellerMarketScope::soleMarketOfShop()`, which the platform monitor reads to file a payout awaiting approval
     * under a market (L-09). It is read here and never restated.
     *
     * Two states, and the difference between them is the whole of this method:
     *
     *  - while the seller market grants are not in force -- which is every installation today -- no shop names a market at all, so a
     *    shop's money is the DEFAULT storefront's, by the one rule the whole platform follows for a row naming no market
     *    (`coversTheDefaultMarket()`). A one-market platform therefore keeps working: the employees of that market decide its payouts and
     *    nobody else does. Reading `soleMarketOfShop()` alone here would refuse EVERY payout to EVERY restricted employee, which is safe
     *    and useless;
     *  - with the grants in force, a shop granted exactly one market belongs to it. A shop granted SEVERAL, and a shop granted none and so
     *    unrestricted, belongs to no single market, and its money is refused rather than guessed at -- the same answer a sales-channel
     *    account naming no country gets, and for the same reason: this decides whether money leaves the platform.
     *
     * @param list<int|string> $sellerIds
     */
    public function coversEverySeller(array $sellerIds): bool
    {
        $bound = $this->boundCountries();
        $ids = array_values(array_unique($sellerIds));

        if ($bound === null || $ids === []) {
            return true;
        }

        $markets = app(SellerMarketScope::class);
        if (!$markets->enabled()) {
            return $this->coversTheDefaultMarket();
        }

        foreach ($ids as $id) {
            $market = $markets->soleMarketOfShop(sellerId: $id);
            if ($market === null || !in_array($market, $bound, true)) {
                return false;
            }
        }

        return true;
    }

    /** The country of the company whose balance a payout was drawn from, or null while balances are not told apart, or where it names none (E-17.2). */
    public function marketOfTheCompanyThatPays(int $payoutId): ?string
    {
        if (!self::payoutsNameTheirCompany()) {
            return null;
        }

        return DB::table('vendor_payout_requests')
            ->join('legal_entities', 'legal_entities.id', '=', 'vendor_payout_requests.legal_entity_id')
            ->where('vendor_payout_requests.id', $payoutId)
            ->value('legal_entities.country');
    }

    public static function payoutsNameTheirCompany(): bool
    {
        return LedgerChain::areKeptApart() && Schema::hasColumn('vendor_payout_requests', LedgerChain::ENTITY_COLUMN) && Schema::hasTable('legal_entities');
    }

    /**
     * The shops whose money the current request may list, for a screen that was narrowed to `SUBJECT_PAYOUTS`, or to the other subject whose
     * rows are a shop's money, `SUBJECT_SELLER_WITHDRAWS` (G-14, second criterion).
     *
     * The two states are `coversEverySeller()`'s and are not restated: while the seller market grants are off -- every installation today
     * -- no shop names a market, so every shop's money is the DEFAULT storefront's, and the answer is "every shop" or "no shop" with
     * nothing in between. With the grants in force a shop granted exactly one market belongs to it, and a shop granted several or none
     * belongs to no single market and so to no restricted employee.
     *
     * Only the GRANTED shops are read, not every seller on the platform: with the grants in force a shop outside that table belongs to no
     * market, so it can never be listed. There are tens to hundreds of shops, and this runs once per narrowed query -- the same trade
     * `channelAccountIdsOfTheRequest()` makes, and for the same reason: a shop's market is derived rather than stored, so no SQL can ask
     * the question.
     *
     * @return list<int>|null null when nothing is to be narrowed (the request is not narrowed to this subject, or every shop's money is
     *                       this employee's); an empty list when no shop's money is
     */
    public function sellerIdsOfPayoutsOfTheRequest(string $subject = self::SUBJECT_PAYOUTS): ?array
    {
        $countries = $this->narrowedCountries(subject: $subject);

        if ($countries === null) {
            return null;
        }

        $markets = app(SellerMarketScope::class);

        if (!$markets->enabled()) {
            return $this->coversTheDefaultMarket() ? null : [];
        }

        if (!Schema::hasTable(SellerMarketScope::TABLE)) {
            return [];
        }

        $granted = DB::table(SellerMarketScope::TABLE)
            ->where('staff_id', SellerMarketScope::OWNER_STAFF_ID)
            ->distinct()
            ->pluck('seller_id');

        return $granted
            ->filter(static fn ($sellerId): bool => in_array($markets->soleMarketOfShop(sellerId: $sellerId), $countries, true))
            ->map(static fn ($sellerId): int => (int) $sellerId)
            ->values()
            ->all();
    }

    /**
     * Whether a rider's money of this currency is the business of the markets the current request may work with (G-14, second criterion).
     *
     * A rider belongs to no market and carries orders of several, so what says whose money a withdrawal or a hand-over of cash is, is the
     * CURRENCY it names: dinars were earned and collected in the market that sells in dinars. Where two markets sell in one currency nobody can
     * say which of them it came from, so the employee needs both. A currency no market sells in is the default storefront's when it is the
     * platform's own, and nobody's otherwise. Money that names no currency is refused: it may be any market's.
     */
    public function coversTheMarketsOfCurrency(mixed $currencyCode): bool
    {
        if ($this->boundCountries() === null) {
            return true;
        }

        $markets = $this->marketsOfCurrency(currencyCode: $currencyCode);

        return $markets !== [] && $this->narrow(countries: $markets) === $markets;
    }

    /**
     * The currencies a rider's money may be listed in for the current request, or null when it is not narrowed to `SUBJECT_RIDER_MONEY`.
     *
     * @return list<string>|null
     */
    public function currenciesOfRiderMoneyOfTheRequest(): ?array
    {
        if (!$this->narrows(subject: self::SUBJECT_RIDER_MONEY)) {
            return null;
        }

        $resolver = StorefrontResolver::fromConfig();

        return collect($resolver->configuredCountries())
            ->map(static fn (string $country): string => strtoupper($resolver->currencyOf($country)))
            ->push(strtoupper((string) app(StorefrontCurrency::class)->platformCurrencyCode()))
            ->unique()
            ->filter(fn (string $currencyCode): bool => $this->coversTheMarketsOfCurrency(currencyCode: $currencyCode))
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function marketsOfCurrency(mixed $currencyCode): array
    {
        $code = is_string($currencyCode) ? strtoupper(trim($currencyCode)) : '';

        if ($code === '') {
            return [];
        }

        $resolver = StorefrontResolver::fromConfig();
        $markets = array_values(array_filter(
            $resolver->configuredCountries(),
            static fn (string $country): bool => strcasecmp($resolver->currencyOf($country), $code) === 0,
        ));

        return $markets === [] && strcasecmp((string) app(StorefrontCurrency::class)->platformCurrencyCode(), $code) === 0
            ? [$resolver->defaultCountry()]
            : $markets;
    }

    /**
     * Whether every one of these orders is visible to the current request: it has a line and every line is a product of the employee's countries. An order that does not
     * exist is not. A request that is not narrowed may work with every order, existing or not: the screens answer for an unknown one as they always did.
     *
     * @param list<int> $orderIds
     */
    public function coversEveryOrder(array $orderIds): bool
    {
        $bound = $this->boundCountries();
        $ids = array_values(array_unique($orderIds));
        if ($bound === null || $ids === []) {
            return true;
        }

        $orders = DB::table('orders')->whereIn('orders.id', $ids);
        StaffOrderVisibility::constrainOrders(query: $orders, orderIdColumn: 'orders.id', countries: $bound);

        return $orders->count() === count($ids);
    }

    /**
     * Whether every one of these refund requests is about an order line whose product is one of the employee's.
     *
     * @param list<int> $refundIds
     */
    public function coversEveryRefund(array $refundIds): bool
    {
        $bound = $this->boundCountries();
        $ids = array_values(array_unique($refundIds));
        if ($bound === null || $ids === []) {
            return true;
        }

        $refunds = DB::table('refund_requests')->whereIn('refund_requests.id', $ids);
        StaffOrderVisibility::constrainRefunds(query: $refunds, orderLineIdColumn: 'refund_requests.order_details_id', countries: $bound);

        return $refunds->count() === count($ids);
    }

    /**
     * The market a shipping row this request creates belongs to (GCC-14c slice 6; H1-14).
     *
     * A restricted employee creates in the ONE market they work with. An employee of several has not said which, and an employee of none is
     * restricted to nothing; neither may create, because a row made with no market becomes the DEFAULT storefront's -- the one market whose
     * rows that employee is least likely to have meant and most likely to be unable to touch afterwards.
     *
     * A request that is not narrowed answers null and the row is written exactly as it always was: unmarked, which is the default
     * storefront's. That is every request while the staff country scopes are off.
     *
     * The same shape as `countryOfImportedRows()`, which settles this for a sheet of products, and for the same reason: one country or a
     * refusal, never a guess.
     */
    public function countryOfNewShippingRow(): ?string
    {
        return $this->theOnlyCountryHeld();
    }

    /** @return string|null the language key of why a narrowed request may not create a shipping row, or null when it may */
    public function whyItMayNotCreateAShippingRow(): ?string
    {
        $bound = $this->boundCountries();

        if ($bound === null || $this->theOnlyCountryHeld() !== null) {
            return null;
        }

        return $bound === []
            ? 'your_account_works_with_no_country_so_it_cannot_create_a_shipping_rule'
            : 'your_account_works_with_more_than_one_country_so_say_which_one_this_shipping_rule_is_for';
    }

    /**
     * Whether every one of these shipping methods belongs to a country the current request may work with (GCC-14c slice 6; H1-14).
     *
     * The rule of which market a method belongs to is `StorefrontShippingMethods`' and stays there -- a method with none is the default
     * storefront's. A request that is not narrowed may work with every method, existing or not.
     *
     * @param list<int|string> $methodIds
     */
    public function coversEveryShippingMethod(array $methodIds): bool
    {
        $bound = $this->boundCountries();
        $ids = array_values(array_unique($methodIds));

        if ($bound === null || $ids === []) {
            return true;
        }

        return app(StorefrontShippingMethods::class)->allMethodsBelongTo(methodIds: $ids, countries: $bound);
    }

    /**
     * Whether every one of these inventory locations is in a country the current request may work with (GCC-14c slice 5 and 6; G1-05).
     *
     * A warehouse is in a country, and since `inventory_locations.storefront_country` it says so. Before that the only country a stock
     * screen could be asked about was the PRODUCT's, which answers for the units on the shelf and never for the shelf -- so a restricted
     * employee could be shown another market's warehouse itself, with its code, its name and its figures.
     *
     * The rule of which market a location is in is `InventoryLocationMarket`'s and stays there: a location with no market is the default
     * storefront's. A request that is not narrowed may work with every location, existing or not.
     *
     * @param list<int|string> $locationIds
     */
    public function coversEveryInventoryLocation(array $locationIds): bool
    {
        $bound = $this->boundCountries();
        $ids = array_values(array_unique($locationIds));

        if ($bound === null || $ids === []) {
            return true;
        }

        return app(InventoryLocationMarket::class)->allLocationsBelongTo(locationIds: $ids, countries: $bound);
    }

    /**
     * Whether every one of these themes belongs to a market the current request may work with (GCC-14c slice 4; F-01).
     *
     * A theme has a market of its own (`themes.storefront_country`, the `2026_12_04` migration), so unlike a deal or a banner it can be
     * judged directly. The rule of which market a theme belongs to is `StorefrontMarketRows`' and stays there: a theme that names no market
     * is the DEFAULT storefront's, which is every theme that exists today, and before the column exists every theme is that storefront's --
     * the same answer, not a special case. A theme that does not exist is not covered, so which ids are themes is not something an employee
     * can find out by asking.
     *
     * @param list<int|string> $themeIds
     */
    public function coversEveryTheme(array $themeIds): bool
    {
        $bound = $this->boundCountries();
        $ids = array_values(array_unique($themeIds));

        if ($bound === null || $ids === []) {
            return true;
        }

        return app(StorefrontMarketRows::class)->allRowsBelongTo(table: 'themes', ids: $ids, countries: $bound);
    }

    /**
     * Whether every one of these per-category shipping costs belongs to a country the current request may work with (GCC-14c slice 6; H1-14).
     *
     * @param list<int|string> $costIds
     */
    public function coversEveryCategoryShippingCost(array $costIds): bool
    {
        $bound = $this->boundCountries();
        $ids = array_values(array_unique($costIds));

        if ($bound === null || $ids === []) {
            return true;
        }

        return app(StorefrontCategoryShippingCosts::class)->allCostsBelongTo(costIds: $ids, countries: $bound);
    }

    /**
     * Whether the order of every one of these order lines is visible to the current request: a line is reached through its order.
     *
     * @param list<int> $lineIds
     */
    public function coversEveryOrderLine(array $lineIds): bool
    {
        $bound = $this->boundCountries();
        $ids = array_values(array_unique($lineIds));
        if ($bound === null || $ids === []) {
            return true;
        }

        $lines = DB::table('order_details')->whereIn('order_details.id', $ids)->whereExists(static function ($orders) use ($bound): void {
            $orders->selectRaw('1')->from('orders')->whereColumn('orders.id', 'order_details.order_id');
            StaffOrderVisibility::constrainOrders(query: $orders, orderIdColumn: 'orders.id', countries: $bound);
        });

        return $lines->count() === count($ids);
    }

    /**
     * Whether the current request may work with the market that the rows carrying NO market belong to (GCC-14c slice 6).
     *
     * Two kinds of slice-6 screen need this. A provider's own catalogue -- M5azn's items, the Torod point-of-sale matching -- has no market
     * column at all and imports what it matches into the default storefront, so the screen belongs to that market and to no other. And a row
     * of a table that CAN carry a market but does not is the default storefront's by the one rule the whole platform follows
     * (`StorefrontMarketRows`), which is why this asks that class for the market rather than naming `SA` again here.
     *
     * A request that is not narrowed may work with it, as it may with everything.
     */
    public function coversTheDefaultMarket(): bool
    {
        return $this->allows(country: app(StorefrontMarketRows::class)->defaultCountry());
    }

    /**
     * Whether every one of these sales-channel accounts sells in a market the current request may work with (GCC-14c slice 6; H2-04).
     *
     * A channel account is the one thing on the sales-channel screens that always has a market: Trendyol names its storefront, noon its
     * country, and an Amazon account names marketplace ids that say which country it sells in. The rule of how an account's settings become
     * a country is `ChannelAccountCountry`'s and stays there.
     *
     * An account whose settings name NO country -- an Amazon account holding two countries' marketplaces, an empty setting, a country this
     * platform has no storefront for -- belongs to no market and so to no restricted employee: it fails closed. That is the same answer an
     * order with no line gets, and for the same reason: nobody has said which market it is, and guessing on a screen that pushes prices and
     * stock to a marketplace is the one thing that must not happen.
     *
     * @param list<int|string> $accountIds
     */
    public function coversEveryChannelAccount(array $accountIds): bool
    {
        $bound = $this->boundCountries();
        $ids = array_values(array_unique($accountIds));

        if ($bound === null || $ids === []) {
            return true;
        }

        $covered = $this->channelAccountIdsIn(countries: $bound, onlyIds: $ids);

        return count($covered) === count($ids);
    }

    /**
     * The sales-channel accounts that sell in the countries of the current request, for the listing scopes of slice 6: the channel listings,
     * the channel orders and their lines are rows of an account, so what an employee may see of them is what their account's market says.
     *
     * Resolved in PHP because an account's market is read from its settings and not from a column, so no SQL can ask the question. There are
     * tens of accounts on a platform, not thousands, and the scopes that call this run once per query.
     *
     * @return list<int>|null null when the request is not narrowed and nothing should be narrowed
     */
    public function channelAccountIdsOfTheRequest(): ?array
    {
        $bound = $this->boundCountries();

        return $bound === null ? null : $this->channelAccountIdsIn(countries: $bound);
    }

    /**
     * @param list<string> $countries
     * @param list<int|string>|null $onlyIds the accounts asked about, or null for every account there is
     * @return list<int>
     */
    private function channelAccountIdsIn(array $countries, ?array $onlyIds = null): array
    {
        if ($countries === [] || !Schema::hasTable('sales_channel_accounts')) {
            return [];
        }

        // Without the scope, because this IS the query that answers it: `SalesChannelAccount` carries
        // `StaffCountryChannelAccountScope` so the hub and the account pages are narrowed (H2-06), and that scope asks this method which
        // accounts are in the request's markets. Leaving it on would make the answer depend on itself.
        $accounts = SalesChannelAccount::query()
            ->withoutGlobalScope(StaffCountryChannelAccountScope::class)
            ->when($onlyIds !== null, static fn ($query) => $query->whereIn('id', (array) $onlyIds))
            ->get();
        $market = app(ChannelAccountCountry::class);
        // An Odoo connection lives in this table and sells nowhere, so it is its company's country's (G1-12).
        $companies = app(StaffCompanyScope::class);

        return $accounts
            ->filter(static fn (SalesChannelAccount $account): bool => in_array($companies->countryOfTheBooks($account) ?? $market->of($account), $countries, true))
            ->map(static fn (SalesChannelAccount $account): int => (int) $account->getKey())
            ->values()
            ->all();
    }
}
