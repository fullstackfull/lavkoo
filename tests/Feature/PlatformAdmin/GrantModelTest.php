<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\PlatformAdminGrant;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsPlatformAdminWorld;
use Tests\TestCase;

/**
 * What a grant says about what it includes and when it ends, read from the row the way a request reads it.
 */
class GrantModelTest extends TestCase
{
    /** Daily management and theme drafts (the owner's directive of 2026-12-25): a key to an act, spelled out here as the others are below. */
    private const DAILY_MANAGEMENT = [
        'own_products', 'product_drafts', 'product_words', 'product_pictures', 'product_visibility', 'order_steps', 'support_status',
        'banners', 'banner_drafts', 'banner_words', 'banner_pictures', 'banner_visibility', 'coupon_drafts', 'campaign_drafts',
        'themes', 'theme_drafts', 'theme_starts', 'theme_additions', 'theme_words', 'theme_arrangement', 'theme_look',
        'product_details', 'product_figures', 'product_prices', 'product_stock',
        'offers', 'offer_drafts', 'offer_changes', 'offer_products', 'offer_switch', 'coupons', 'coupon_changes', 'coupon_switch',
        'product_sets', 'product_set_drafts', 'product_set_changes', 'product_set_switch',
        'theme_versions', 'theme_publication', 'theme_restoration',
        'order_delivery', 'order_cancellation', 'rider_appointment', 'offline_payments', 'customer_answers',
    ];

    use BuildsPlatformAdminWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildPlatformAdminWorld();
        DB::table('admins')->insert(['id' => 7, 'name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'x']);
    }

    public function test_the_capabilities_that_exist_are_exactly_these_in_this_order(): void
    {
        $expected = [
            'overview', 'markets', 'alerts', 'audit', 'sessions', 'health', 'reports', 'export',
            // The market drill-downs, newest last. `orders` came with the first of them; `returns`, `products` and `inventory`
            // completed the first criterion of L-13 and were added without this declaration being updated with them -- which is what the
            // coordinator's group run caught, because the track that added them did not run this file.
            'orders', 'returns', 'products', 'inventory',
            // The rest of the drill-down: the market's shops and who may work in it, whether it can deliver, and what it is configured to be.
            'sellers', 'logistics', 'configuration',
            // THE FIRST KEY THAT IS NOT A READ (GCC-20 level 2, authorised 2026-12-20): assigning one market's support issue to a named employee. It
            // is last because the list is in the order the API reports it and a key is appended, never inserted -- an operator reading their own
            // capabilities should see the same ones in the same places after a release as before it.
            'support_assignment',
            // L2-2: asking a seller to review the stock of one of their products. A request, never a write of stock.
            'stock_reviews',
            'alert_acknowledgement',
            'market_notes',
            'market_settings',
            // L2-6, the last of the six the owner authorised: deciding whether one shop's team may carry out one of three delegated tasks. The key
            // buys a REQUIREMENT and never a grant, which is what keeps it in this class.
            'seller_task_approvals',
            // What a market still lacks, which only reads; and then daily management and theme drafts, one key to an act, asked for by the owner on
            // 2026-12-25 (F-036, F-037); and on 2026-12-26 the price, the stock, the offers, the coupons, the sets of products and the publishing and
            // restoring of a theme (F-048), again one key to an act.
            'market_readiness',
            ...self::DAILY_MANAGEMENT,
            // The expenses, asked for with the books of Odoo: to read them, to write one, to decide and to pay.
            'expenses', 'expense_entry', 'expense_approval', 'expense_payments',
        ];

        $this->assertSame($expected, PlatformAdminGrant::CAPABILITIES);
        // The number is in the assertion and not in the name of this test: a count in a name is checked by nothing, and one of them said
        // sixteen while the registry held fourteen.
        $this->assertCount(71, PlatformAdminGrant::CAPABILITIES);
        $this->assertSame(
            ['support_assignment', 'stock_reviews', 'alert_acknowledgement', 'market_notes', 'market_settings', 'seller_task_approvals', ...self::DAILY_MANAGEMENT,
                'expenses', 'expense_entry', 'expense_approval', 'expense_payments'],
            PlatformAdminGrant::CAPABILITIES_OF_DAILY_OPERATIONS,
            'the acts of level 2 are named one at a time, and a key is added in the change that gates a route with it',
        );
    }

    /**
     * Which of them a grant that names none does NOT get.
     *
     * The first five were there when the first grant was made, so naming none meant all of them and still does. Everything after them was added
     * afterwards, and giving them to every existing grant the moment the code shipped would have widened what an operator may read -- for the
     * export, what they may TAKE OFF the platform; for the four lists, a market's rows one by one rather than as a count; and for the three that
     * complete the drill-down, who sells in a market, what it delivers with and which marketplaces and books it is wired to -- without anybody
     * deciding.
     *
     * So this list grows with EVERY capability added after the first grant, and the assertion below is the thing that makes "no existing grant
     * acquires it by a merge" true rather than claimed.
     */
    public function test_a_capability_added_after_the_first_grant_is_not_given_by_a_grant_that_names_none(): void
    {
        $this->assertSame([
            'health', 'reports', 'export', 'orders', 'returns', 'products', 'inventory',
            'sellers', 'logistics', 'configuration', 'market_readiness',
            // Every act of daily operations is withheld, and for the strongest version of this rule: a key that CHANGES something must never be
            // acquired because a release shipped.
            'support_assignment', 'stock_reviews', 'alert_acknowledgement', 'market_notes', 'market_settings', 'seller_task_approvals',
            ...self::DAILY_MANAGEMENT,
            'expenses', 'expense_entry', 'expense_approval', 'expense_payments',
        ], PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT);
        $this->assertSame(
            PlatformAdminGrant::CAPABILITIES_OF_DAILY_OPERATIONS,
            array_values(array_intersect(PlatformAdminGrant::CAPABILITIES_OF_DAILY_OPERATIONS, PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT)),
            'an act of daily operations that was given by default would be a power an operator acquired without anybody deciding',
        );
        $this->assertSame([], array_diff(PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT, PlatformAdminGrant::CAPABILITIES), 'a capability that is not given by default has to be a capability');

        $namesNone = new PlatformAdminGrant();

        $this->assertSame(['overview', 'markets', 'alerts', 'audit', 'sessions'], $namesNone->capabilityList());
        foreach (PlatformAdminGrant::NOT_GIVEN_BY_DEFAULT as $withheld) {
            $this->assertFalse($namesNone->allows(capability: $withheld), $withheld);
        }
        $this->assertTrue($namesNone->allows(capability: 'overview'));
    }

    /** @return array<string, array{0: ?string, 1: list<string>}> */
    public static function storedCapabilities(): array
    {
        $all = ['overview', 'markets', 'alerts', 'audit', 'sessions'];

        return [
            'SQL NULL is every capability that exists' => [null, $all],
            'a list is those capabilities' => ['["alerts","overview"]', ['overview', 'alerts']],
            'in the order the list has them: the order of the capabilities' => ['["sessions","audit","markets"]', ['markets', 'audit', 'sessions']],
            'an empty list is none' => ['[]', []],
            'the JSON text null is none, not every one' => ['null', []],
            'a name that is not a capability is dropped' => ['["overview","payments"]', ['overview']],
            'only names that are not capabilities is none' => ['["payments"]', []],
            'a repeated name is one' => ['["alerts","alerts"]', ['alerts']],
            'names in another case are not capabilities' => ['["Overview"]', []],
            'damaged JSON is none' => ['["overview"', []],
            'an object is none' => ['{"overview":true}', []],
            'an object whose values are capabilities is none' => ['{"first":"overview"}', []],
            'a bare string is none' => ['"overview"', []],
            'non-string entries are dropped' => ['["markets",7,null,true]', ['markets']],
        ];
    }

    /** @param list<string> $expected */
    #[DataProvider('storedCapabilities')]
    public function test_only_sql_null_means_every_capability(?string $stored, array $expected): void
    {
        if ($stored !== null) {
            json_decode($stored);
            if (json_last_error() !== JSON_ERROR_NONE && DB::getDriverName() !== 'sqlite') {
                $this->markTestSkipped('A JSON column on this engine refuses damaged text, so it cannot be stored at all.');
            }
        }
        $this->grant(['capabilities' => $stored]);

        $grant = PlatformAdminGrant::query()->firstOrFail();

        $this->assertSame($expected, $grant->capabilityList());
        foreach (PlatformAdminGrant::CAPABILITIES as $capability) {
            $this->assertSame(in_array($capability, $expected, true), $grant->allows(capability: $capability), $capability);
        }
        $this->assertFalse($grant->allows(capability: 'payments'), 'a part that does not exist is never allowed');
    }

    public function test_a_grant_has_no_end_until_it_is_given_one_and_ends_at_the_very_moment_it_names(): void
    {
        $this->travelTo('2026-11-17 10:00:00');
        $this->grant(['expires_at' => null]);
        $grant = PlatformAdminGrant::query()->firstOrFail();
        $this->assertFalse($grant->hasExpired());
        $this->assertTrue($grant->isActive());

        foreach ([['2026-11-17 10:00:01', false], ['2026-11-17 10:00:00', true], ['2026-11-17 09:59:59', true]] as [$ends, $expired]) {
            DB::table('platform_admin_grants')->update(['expires_at' => $ends]);
            $grant = PlatformAdminGrant::query()->firstOrFail();

            $this->assertSame($expired, $grant->hasExpired(), $ends);
            $this->assertSame(!$expired, $grant->isActive(), $ends);
        }
    }

    public function test_an_expired_grant_is_withdrawn_by_time_and_a_revoked_one_is_withdrawn_by_the_operator_and_either_is_not_active(): void
    {
        $this->travelTo('2026-11-17 10:00:00');
        $this->grant(['expires_at' => now()->subDay()]);
        $grant = PlatformAdminGrant::query()->firstOrFail();

        $this->assertTrue($grant->hasExpired());
        $this->assertFalse($grant->isWithdrawn(), 'time ended it, nobody withdrew it');

        DB::table('platform_admin_grants')->update(['revoked_at' => now(), 'expires_at' => now()->addDay()]);
        $grant = PlatformAdminGrant::query()->firstOrFail();
        $this->assertTrue($grant->isWithdrawn());
        $this->assertFalse($grant->hasExpired());
        $this->assertFalse($grant->isActive());

        DB::table('platform_admin_grants')->update(['revoked_at' => null, 'level' => 0]);
        $this->assertTrue(PlatformAdminGrant::query()->firstOrFail()->isWithdrawn(), 'a level that does not exist is withdrawn too');
        $this->assertFalse(PlatformAdminGrant::query()->firstOrFail()->isActive());
    }

    public function test_the_end_of_a_grant_is_read_as_a_moment(): void
    {
        $this->grant(['expires_at' => '2027-03-31 23:59:59']);

        $this->assertSame('2027-03-31 23:59:59', PlatformAdminGrant::query()->firstOrFail()->expires_at->format('Y-m-d H:i:s'));
    }

    /** @param array<string, mixed> $overrides */
    private function grant(array $overrides): void
    {
        DB::table('platform_admin_grants')->insert(array_merge([
            'admin_id' => 7, 'admin_fingerprint' => $this->adminFingerprint(adminId: 7), 'level' => 1, 'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ], $overrides));
    }
}
