<?php

namespace Tests;

use App\Models\User as CustomerOfTheCode;
use App\Services\Address\AddressSchema;
use App\Services\AuditLogger;
use App\Services\Fulfillment\FulfillmentSchema;
use App\Services\Fulfillment\Providers\Oto\OtoSchema;
use App\Services\SalesChannels\Dispatch\ChannelOrderMarker;
use App\Services\Shipping\CrossBorderPolicy;
use App\Services\Shipping\OrderCustomsQuote;
use App\Services\Shipping\OrderShippingDecision;
use App\Services\Shipping\ProductDestinationPermission;
use App\Services\Shipping\RegulatedShippingGate;
use App\Services\Staff\StaffCountryScope;
use App\Services\Storefront\CouponCountry;
use App\Services\Storefront\StorefrontCatalog;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\LocalisedSettings;
use App\User as CustomerOfTheGuards;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\LanguageFiles;
use Tests\Support\NamesOfProvidersAreMadeUp;
use Tests\Support\RefusesASilentColumnRead;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Structure\RealStructure;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;
    use RefusesASilentColumnRead;
    use RestoresLanguageFiles;

    /** Whether this run has already said that it shares its working tree with another, which it says once. */
    private static bool $sharedTreeWasRefused = false;

    /**
     * Signs a customer in as the model the guards read (`config/auth.php`), which is not the one most of the code and of the tests name. Handed the other one, a test
     * passes where a real customer is refused by the type of an argument.
     */
    public function be(Authenticatable $user, $guard = null): static
    {
        if ($user::class === CustomerOfTheCode::class) {
            $token = $user->token();
            $user = (new CustomerOfTheGuards())->newFromBuilder(attributes: $user->getAttributes(), connection: $user->getConnectionName());
            $token === null ?: $user->withAccessToken($token);
        }

        return parent::be($user, $guard);
    }

    /** Every test builds its own database, so what the schema classes remembered about the previous one must not carry over. */
    protected function setUp(): void
    {
        parent::setUp();

        NamesOfProvidersAreMadeUp::inThisApplication();
        FulfillmentSchema::flush();
        OtoSchema::flush();
        AddressSchema::flush();
        StorefrontCatalog::flush();
        // The shop's installed language list, memoised statically because `collapse()` is called once per section of every page. A test that
        // builds its own `business_settings` would otherwise be answered the list of whichever test built one before it -- which is the same
        // class of leak as the schema memos above, and showed up as a storefront list reporting another test's languages.
        LocalisedSettings::forget();

        // The shipping services remember what they read about the schema, because a cart of twenty lines must not ask the database twenty
        // times whether a column exists. On SQLite each test starts from an empty database and the question is asked again; on a real
        // server the process outlives the schema -- every test drops the tables and builds its own -- so an answer from the test before
        // would have this test reading a column that is no longer there. Cleared here rather than in each test, because a test that builds
        // an orders table should not have to know which services cached a fact about it.
        // The audit trail reads once per process whether it carries the market columns; every test builds its own table, so a leftover
        // answer would have a line written against a column that is no longer there.
        AuditLogger::forget();
        StaffCountryScope::forgetTheSchema();
        OrderShippingDecision::forget();
        ChannelOrderMarker::forget();
        OrderCustomsQuote::forget();
        ProductDestinationPermission::forget();
        RegulatedShippingGate::forget();
        CrossBorderPolicy::forget();
        // The coupon market narrowing caches a POSITIVE schema answer for the life of the process and never asks again -- right in
        // production, where `coupons.storefront_country` is only ever added, and wrong here, where every test builds its own tables. A
        // test that ran the coupon migration therefore made every LATER test in the process narrow by a column its own world does not
        // have, and the request died with `Unknown column 'coupons.storefront_country'` rather than failing an assertion. Measured:
        // StaffCouponRoutesTest followed by EachSubOrderCarriesItsOwnMarketTest in one process, which is four of the seven failures the
        // cross-track gate of 2026-11-26 found. `flush()` already existed for this and was simply never called from here.
        CouponCountry::flush();

        // Laravel's own default string length, put back before this test builds anything. `AppServiceProvider::boot()` calls
        // `Schema::defaultStringLength(191)` when it is serving an admin panel request, and the setting is a static on the schema
        // builder: it outlives the request, the test and the application instance, so ONE test that renders a panel page -- which is
        // what StaffRealViewsTest exists to do -- narrows every `string()` column every LATER file of the process builds to 191.
        // Measured: StaffRealViewsTest then ModulePermissionMiddlewareTest in one process on MariaDB, where BuildsAdminEmployees'
        // 204-character role name is refused with 1406 Data too long; on a lenient server the name is silently truncated instead.
        // Production is not wrong to do it -- it never builds a table during a request -- but a test that builds its own schema must
        // not inherit it.
        Schema::defaultStringLength(255);

        $this->startFromAnEmptyRealDatabase();
        StorefrontVisibility::flush();

        // Before the test as well as after it: PHPUnit does not call tearDown when setUp itself fails, so a test that rendered a page and
        // then threw would otherwise leave its key behind for good. Reading what the files are is stat-only once the process has its copy.
        $this->rememberLanguageFiles();
        $this->restoreLanguageFiles();
        $this->refuseToNameAnOffendingTestWhileAnotherRunSharesTheTree();

        // Last, so the log holds what the TEST ran and not what this method ran building its world. A column no table in
        // this test's world declares is the one fixture mistake SQLite answers instead of refusing, and it has cost this
        // branch two CI round trips in one day; `Tests\Support\RefusesASilentColumnRead` says what it narrows and why.
        $this->refuseASilentColumnRead();
    }

    /**
     * Two phpunit processes in one working tree share `resources/lang`, and the switch that NAMES the test which invented a key cannot
     * work there: each process diffs those files against its own copy, so it reads the other's writes as its own test's, and the other's
     * restore as a file that moved and gained nothing.
     *
     * Measured on 2026-12-05 on `ba0a6257`, the SQLite suite and the MariaDB suite started together in one worktree: 31 failures
     * in the reduced run alone, every one of them this guard. `Unit\Wallet\OneWalletWriterTest`, which reads source files and renders no
     * page, was failed for `address_not_found!`; eight storefront address tests were failed for `Code_is_required!` and
     * `The_minimum_order_quantity_is_required!`, which belong to the admin coupon and product forms of the other run; and others were
     * failed for "0 key(s)" and named none. None of it was a defect of the code under test, and a gate that reports artifacts as defects
     * is worse than no gate.
     *
     * So the contention is refused rather than described: the run stops at the first test, once, naming the other process. Each engine
     * gets its own worktree, which is also what CI does. The RESTORE is left alone and stays on in every process -- it replaces a whole
     * file and keeps the tree clean whatever else is running -- and with the switch off, which is how the suite ships, nothing here fires.
     */
    private function refuseToNameAnOffendingTestWhileAnotherRunSharesTheTree(): void
    {
        if (self::$sharedTreeWasRefused || !(bool) config('gcc.tests.language_file_writes_are_failures')) {
            return;
        }

        $others = LanguageFiles::otherLiveRuns();
        if ($others === []) {
            return;
        }

        self::$sharedTreeWasRefused = true;

        throw new RuntimeException(
            'Another test run (pid ' . implode(', ', $others) . ') is live in ' . base_path() . ', and '
            . 'GCC_TEST_LANGUAGE_FILE_WRITES_ARE_FAILURES is on. Both runs write resources/lang, so neither can say which test wrote a '
            . "key: the keys of one run get reported against the tests of the other.\n\nGive each run its own worktree, or run them one "
            . 'after the other. This is reported once; the rest of this run no longer names an offending test.',
        );
    }

    /**
     * The tracked language files are put back after EVERY test, not only after the ones that elected to remember them.
     *
     * translate() appends a humanised placeholder for any key it does not know, and 892 of this suite's test files carried no such
     * election, so a run left keys in resources/lang that look exactly like a key a real feature added -- which is the cost that matters:
     * a genuinely new translation key becomes indistinguishable from an artifact of a test run. Measured before this was written:
     * tests/Feature/Address/ApiAddressCrudTest alone added three.
     *
     * The restore is unconditional, because a gate that depends on a switch is not a gate. `gcc.tests.language_file_writes_are_failures`
     * decides only whether the test that wrote is also FAILED, which is how the offending test is found; off, which is how it ships, the
     * write is put back in silence and nothing about the suite changes but the state of the working tree.
     */
    protected function tearDown(): void
    {
        $written = $this->keysWrittenToTheLanguageFiles();
        $this->restoreLanguageFiles();
        $blames = (bool) config('gcc.tests.language_file_writes_are_failures') && !self::$sharedTreeWasRefused;
        $failures = $written !== [] && $blames ? $written : [];

        parent::tearDown();

        foreach ($failures as $path => $keys) {
            $this->fail(
                'This test let translate() write ' . count($keys) . ' key(s) into ' . basename(dirname($path)) . '/'
                . basename($path) . ': ' . implode(', ', $keys)
                . "\n\nA key a test invents is indistinguishable from one a feature added. Give the key a text in the language file if"
                . ' the feature needs it, or stop the test rendering it.',
            );
        }
    }

    /**
     * SQLite in memory is empty for every test. A real server keeps what the last test built, so a plain `Schema::create` of `users` or
     * `business_settings` meets a table that is already there and every test after the first of that class fails, and the application, which
     * booted before this runs, may have cached the settings of that leftover. Only a database that is unmistakably a throwaway one is touched:
     * its name says test and APP_ENV is testing.
     */
    private function startFromAnEmptyRealDatabase(): void
    {
        $connection = (string) config('database.default');
        if (config("database.connections.{$connection}.driver") === 'sqlite') {
            if (RealStructure::isAsked()) {
                RealStructure::refuseWithoutARealEngine();
            }

            return;
        }

        $database = (string) config("database.connections.{$connection}.database");
        if (app()->environment('testing') && preg_match('/(^|_)test(s|ing)?($|_)/i', $database) === 1) {
            Schema::dropAllTables();
            RealStructure::lay();
            Cache::flush();
        } elseif (RealStructure::isAsked()) {
            RealStructure::refuseWithoutARealEngine();
        }
        StorefrontVisibility::flush();
    }
}
