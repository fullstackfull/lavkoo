<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\MarketsAnOperatorHasOpened;
use App\Services\Storefront\StorefrontLifecycle;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApprovesStorefrontTax;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\TestCase;

/**
 * A1-18: "an operator can switch each market on and off separately", and the OPENING half of it, which was a developer's job.
 *
 * CLOSING has been an operator's since the lifecycle was built: `gcc:storefront:state ... pause` and the admin screen stop one market
 * in one of three modes, in the database, per market, with an audit line ({@see StorefrontLifecycleTest}). OPENING was not.
 * `StorefrontResolver::isActive()` read the literal `active` key of `config/gcc.php`'s `countries` map and nothing else, and no
 * command, screen or setting writes that key -- so the lifecycle decided whether a market SELLS while a code change and a deploy
 * decided whether it is REACHABLE. `servesStorefront()`, `reachableCountries()`, the explicit choice and the path prefix all ask
 * `isActive()`, so none of them could reach a market the configuration did not already serve, however active its record was.
 *
 * What is proved here:
 *
 * - **As the platform ships, nothing changes.** The switch is off, a market taken to active is still unreachable, and the reader is
 *   never asked -- so an installation that has not opted in makes no query where it made none before.
 * - **Switched on, a market an operator activated becomes reachable**, by its path, by an explicit choice, by the header, and in the
 *   list of reachable markets -- the four answers that all ask `isActive()`.
 * - **It only ever opens.** A market the configuration serves stays reachable whatever its record says, including while it is PAUSED,
 *   because browse-only means shown and not selling and that is the lifecycle's own job. Saudi Arabia is one of those markets.
 * - **Only a market an operator has opened is reachable**: a draft and a ready one are not. A market opened here and then STOPPED
 *   stays reachable, in the mode the operator chose, for the same reason a configured market does.
 * - **A market the configuration does not describe at all is not conjured** by a record, and an incomplete entry is not either.
 * - **It is inert while storefronts are off**, where every request resolves to the default country anyway.
 */
class AnOperatorOpensAMarketWithoutACodeChangeTest extends TestCase
{
    use ApprovesStorefrontTax;
    use BuildsStorefrontLegalDocuments;

    private const PERSON = 'The head of the Kuwait market';

    private const REASON = 'Decision of the launch meeting';

    private const REFERENCE = 'Minutes of the launch meeting, 2026-11-17';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildStorefrontLegalDocumentsTable();
        $this->buildTheTablesOfAStorefrontDecision(settingPrefix: 'storefront_lifecycle_');
        DB::table('audit_logs')->delete();
        DB::table('business_settings')->where('type', 'like', 'storefront_lifecycle_%')->delete();
        clearWebConfigCacheKeys();

        // Kuwait as the platform really ships it: described in the configuration and NOT served by it.
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => false]);
    }

    private function openTheSwitch(): void
    {
        config(['gcc.storefronts.lifecycle.opens_a_market' => true]);
        app(MarketsAnOperatorHasOpened::class)->forget();
    }

    /** Takes Kuwait to active the way an operator does, through the lifecycle's own two steps. */
    private function anOperatorActivatesKuwait(): void
    {
        $this->publishRequiredLegalDocuments(country: 'KW', activated: false);
        $this->approveNoTaxFor('KW');

        $lifecycle = app(StorefrontLifecycle::class);
        $lifecycle->markReady(country: 'KW', by: self::PERSON, reason: self::REASON);
        $lifecycle->activate(country: 'KW', by: self::PERSON, reference: self::REFERENCE, reason: self::REASON);

        app(MarketsAnOperatorHasOpened::class)->forget();
    }

    private function resolver(): StorefrontResolver
    {
        return StorefrontResolver::fromConfig();
    }

    // ---- as the platform ships --------------------------------------------------------------------------------------

    public function test_as_the_platform_ships_a_market_an_operator_activated_is_still_unreachable(): void
    {
        $this->anOperatorActivatesKuwait();

        $this->assertSame(StorefrontLifecycle::ACTIVE, app(StorefrontLifecycle::class)->statusOf('KW')['state'], 'the operator did take it to active');
        $this->assertFalse($this->resolver()->servesStorefront('KW'), 'with the switch off the configuration alone decides what is reachable');
        $this->assertNotContains('KW', $this->resolver()->reachableCountries());
    }

    /** With the switch off the reader is not asked, so an installation that has not opted in reads no row where it read none. */
    public function test_as_the_platform_ships_the_reader_is_never_asked(): void
    {
        $this->anOperatorActivatesKuwait();

        $counted = $this->countLifecycleReadsWhile(fn (): mixed => $this->resolver());

        $this->assertSame(0, $counted, 'the switch must be answered before the reader is asked anything');
    }

    // ---- switched on -----------------------------------------------------------------------------------------------

    public function test_switched_on_a_market_an_operator_activated_is_reachable(): void
    {
        $this->anOperatorActivatesKuwait();
        $this->openTheSwitch();

        $this->assertTrue($this->resolver()->servesStorefront('KW'));
        $this->assertContains('KW', $this->resolver()->reachableCountries());
    }

    /** The four answers that all ask isActive(), so that opening a market opens every way into it and not only one. */
    public function test_switched_on_the_market_is_reached_by_its_path_by_a_choice_and_by_the_header(): void
    {
        $this->anOperatorActivatesKuwait();
        $this->openTheSwitch();

        $path = (string) config('gcc.storefronts.countries.KW.path');

        $this->assertSame('KW', $this->resolver()->countryOfPathPrefix($path), 'the path prefix of the market an operator opened');
        $this->assertSame('KW', $this->resolver()->resolve(explicitChoice: 'KW'), 'a visitor who chose it');
        $this->assertSame('KW', $this->resolver()->resolve(headerChoice: 'KW'), 'the header an app sends');
        $this->assertSame('KW', $this->resolver()->resolve(rememberedChoice: 'KW'), 'the choice an earlier page remembered');
        $this->assertSame('KW', $this->resolver()->contextForRequest(request()->create('/' . $path . '/anything'))->country);
    }

    // ---- only a market an operator opened ---------------------------------------------------------------------------

    /** @return array<string, array{0: string}> */
    public static function theStatesOfAMarketNobodyHasOpened(): array
    {
        return ['a draft' => ['draft'], 'ready' => ['ready']];
    }

    #[DataProvider('theStatesOfAMarketNobodyHasOpened')]
    public function test_only_a_market_an_operator_has_opened_is_reachable(string $state): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => StorefrontLifecycle::settingName('KW')],
            ['value' => json_encode(['state' => $state]), 'updated_at' => now()],
        );
        clearWebConfigCacheKeys();
        $this->openTheSwitch();

        $this->assertFalse($this->resolver()->servesStorefront('KW'), 'a market in ' . $state . ' is not one an operator has opened');
    }

    // ---- it only ever opens ----------------------------------------------------------------------------------------

    /**
     * The market the configuration serves is left exactly as it is. Saudi Arabia has no lifecycle record at all and is reachable; a
     * record that PAUSES a configured market does not make it unreachable, because browse-only means shown and not selling.
     */
    public function test_a_market_the_configuration_serves_stays_reachable_whatever_its_record_says(): void
    {
        config(['gcc.storefronts.countries.KW.active' => true]);
        DB::table('business_settings')->updateOrInsert(
            ['type' => StorefrontLifecycle::settingName('KW')],
            ['value' => json_encode(['state' => 'paused', 'mode' => 'browse_only']), 'updated_at' => now()],
        );
        clearWebConfigCacheKeys();
        $this->openTheSwitch();

        $this->assertTrue($this->resolver()->servesStorefront('KW'), 'a paused market is shown and does not sell; reachability is not what a pause takes away');
        $this->assertTrue($this->resolver()->servesStorefront('SA'), 'the default market has no record and must not need one');
        $this->assertContains('SA', $this->resolver()->reachableCountries());
    }

    /**
     * A market this reader opened and an operator has since STOPPED stays reachable, and the stop decides what it may sell.
     *
     * This was a defect, and the test beside it carried the defect in its own data: `paused` was listed as a state that opens no
     * market, so the same pause meant two different things. A configured market paused in browse-only is shown and does not sell --
     * the test directly above says so -- while a market opened here vanished instead: no stop page, and the operator's own
     * message to its customers never drawn. A pause is reached from active and nowhere else, so a paused market is one an operator
     * opened; what a pause takes away is selling, which is the lifecycle's job and is proven in its own suite.
     */
    public function test_a_market_an_operator_opened_and_then_stopped_is_still_reachable_and_still_stopped(): void
    {
        $this->anOperatorActivatesKuwait();
        $this->openTheSwitch();
        $this->assertTrue($this->resolver()->servesStorefront('KW'), 'the market an operator opened');

        app(StorefrontLifecycle::class)->pause(
            country: 'KW',
            mode: StorefrontLifecycle::BROWSE_ONLY,
            by: self::PERSON,
            reason: self::REASON,
        );
        clearWebConfigCacheKeys();
        app(MarketsAnOperatorHasOpened::class)->forget();

        $this->assertSame(StorefrontLifecycle::PAUSED, app(StorefrontLifecycle::class)->statusOf('KW')['state'], 'the operator did stop it');
        $this->assertTrue($this->resolver()->servesStorefront('KW'), 'a stop decides what a market SELLS, not whether it is there');
        $this->assertContains('KW', $this->resolver()->reachableCountries(), 'it is still one of the markets a visitor can reach');
        $this->assertSame(
            StorefrontLifecycle::BROWSE_ONLY,
            app(StorefrontLifecycle::class)->stopModeOf('KW'),
            'and the mode the operator chose is the one the stop is shown in',
        );
    }

    // ---- what a record cannot do -----------------------------------------------------------------------------------

    public function test_a_record_for_a_market_the_configuration_does_not_describe_conjures_nothing(): void
    {
        DB::table('business_settings')->updateOrInsert(
            ['type' => StorefrontLifecycle::settingName('EG')],
            ['value' => json_encode(['state' => StorefrontLifecycle::ACTIVE]), 'updated_at' => now()],
        );
        clearWebConfigCacheKeys();
        $this->openTheSwitch();

        $this->assertNotContains('EG', $this->resolver()->reachableCountries());
        $this->assertFalse($this->resolver()->servesStorefront('EG'));
    }

    /**
     * A configured market with no currency is refused by the resolver's own constructor, BEFORE anything here could open it -- which
     * is why this overlay carries no completeness check of its own: it would be a branch nothing can reach. Asserted rather than
     * reasoned, so that a later change to that constructor cannot leave this overlay quietly opening a half-described market.
     */
    public function test_a_configured_market_missing_a_currency_is_refused_before_a_record_could_open_it(): void
    {
        // The record is written FIRST, with the market fully described: the lifecycle builds a resolver of its own, so a half-described
        // configuration refuses the activation itself rather than the reading this case is about.
        $this->anOperatorActivatesKuwait();
        config(['gcc.storefronts.countries.KW' => ['path' => 'kw', 'active' => false]]);
        $this->openTheSwitch();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Storefront country [KW] needs a path and a currency.');

        $this->resolver();
    }

    // ---- inert while storefronts are off ---------------------------------------------------------------------------

    public function test_with_storefronts_off_an_activated_market_is_not_reachable(): void
    {
        $this->anOperatorActivatesKuwait();
        $this->openTheSwitch();
        config(['gcc.storefronts.enabled' => false]);

        $this->assertFalse($this->resolver()->servesStorefront('KW'));
        $this->assertSame(['SA'], $this->resolver()->reachableCountries());
    }

    // ---- the reader itself ------------------------------------------------------------------------------------------

    public function test_the_reader_names_the_markets_an_operator_activated_and_reads_once(): void
    {
        $this->anOperatorActivatesKuwait();

        $reader = app(MarketsAnOperatorHasOpened::class);
        $this->assertSame(['KW'], $reader->codes());
        $this->assertTrue($reader->has('kw'), 'the code is compared in upper case, whatever the caller holds');

        $this->assertSame(
            0,
            $this->countLifecycleReadsWhile(function () use ($reader): mixed {
                $reader->codes();
                $reader->codes();

                return null;
            }),
            'the answer is read once for the life of the instance, which the container keeps for the request',
        );

        // And the counter itself counts: a reader asked from scratch DOES read, so a zero above is a memo and not a blind listener.
        // The first version of this case filtered on the SQL text for `storefront_lifecycle_`, which is a BINDING and never appears
        // there, so it passed while measuring nothing -- found by dropping the memo and seeing the case stay green.
        $this->assertSame(1, $this->countLifecycleReadsWhile(fn (): mixed => (new MarketsAnOperatorHasOpened())->codes()));
    }

    /**
     * The safety fallback, driven rather than asserted: with no `business_settings` table -- an install, or a test that has not built
     * one -- the reader opens nothing and the resolver still builds. A market is never opened by a missing table, and a resolver must
     * not fail because one is.
     */
    public function test_a_platform_with_no_settings_table_opens_no_market_and_still_resolves(): void
    {
        $this->anOperatorActivatesKuwait();
        $this->openTheSwitch();
        Schema::drop('business_settings');

        $this->assertSame([], (new MarketsAnOperatorHasOpened())->codes());
        $this->assertFalse($this->resolver()->servesStorefront('KW'));
        $this->assertSame('SA', $this->resolver()->defaultCountry());
    }

    /**
     * How many times the markets' own `business_settings` rows were read while the closure ran.
     *
     * The prefix is in the query's BINDINGS and not in its SQL -- `where type like ?` -- so both are read. A listener that only looked
     * at the SQL would count nothing and report every case green.
     *
     * @param \Closure(): mixed $while
     */
    private function countLifecycleReadsWhile(\Closure $while): int
    {
        $reads = 0;

        DB::listen(function ($query) use (&$reads): void {
            $names = implode(' ', array_map(fn (mixed $binding): string => is_scalar($binding) ? (string) $binding : '', (array) $query->bindings));

            if (str_contains((string) $query->sql, 'business_settings') && str_contains($names, 'storefront_lifecycle_')) {
                $reads++;
            }
        });

        $while();

        return $reads;
    }
}
