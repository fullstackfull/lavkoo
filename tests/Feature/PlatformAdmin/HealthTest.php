<?php

namespace Tests\Feature\PlatformAdmin;

use Carbon\Carbon;
use App\Models\PlatformAdminGrant;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use App\Services\Marketplace\SellerMarketScope;
use Tests\Support\SeedsPlatformHealthData;

/**
 * L-09: operational health per market -- the payment attempts that never came back, and the integrations that have stopped syncing.
 *
 * Three things are pinned here that are easy to get wrong and expensive to get wrong:
 *
 *  - a row whose market is not recorded is reported APART and never counted as Saudi Arabia, which would make one market look busy because another one is;
 *  - the answer carries counts and timestamps only. The test reads the whole body and asserts that no amount, customer, gateway reference or credential
 *    is anywhere in it, because this endpoint is meant to be safe to give an operator who is not trusted with money;
 *  - the capability is its own, and it is NOT given by a grant that names no capability. Every other capability works the other way round, so this is the
 *    one place where "names none" does not mean "all", and a grant made before this endpoint existed must not have acquired it.
 */
class HealthTest extends PlatformAdminTestCase
{
    use SeedsPlatformHealthData;

    private const URL = self::PREFIX . '/health';

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildHealthWorld();
    }

    public function test_the_capability_is_not_given_by_a_grant_that_names_none(): void
    {
        $everything = $this->mintToken($this->platformAdmin());

        $this->getJson(self::URL, $this->bearer($everything))->assertForbidden();
    }

    public function test_an_operator_granted_the_capability_is_let_in(): void
    {
        $this->health()->assertOk();
    }

    public function test_each_market_gets_its_own_figures_and_nothing_is_added_across_markets(): void
    {
        $markets = collect($this->health()->json('data.markets'))->keyBy('market');

        $this->assertSame(2, $markets['SA']['payments']['stuck_attempts'], 'two Saudi attempts are old enough to be stuck');
        $this->assertSame(1, $markets['KW']['payments']['stuck_attempts']);
        $this->assertSame(0, $markets['AE']['payments']['stuck_attempts'], 'a market with nothing says zero');
    }

    public function test_an_attempt_that_is_not_old_enough_yet_is_not_called_stuck(): void
    {
        $markets = collect($this->health()->json('data.markets'))->keyBy('market');

        $this->assertSame(
            2,
            $markets['SA']['payments']['stuck_attempts'],
            'the third Saudi attempt was started a minute ago: a shopper still typing their card number is not an incident',
        );
    }

    public function test_a_paid_attempt_is_not_stuck_however_old_it_is(): void
    {
        DB::table('payment_requests')->where('id', 'sa-old-1')->update(['is_paid' => true]);

        $markets = collect($this->health()->json('data.markets'))->keyBy('market');

        $this->assertSame(1, $markets['SA']['payments']['stuck_attempts']);
    }

    public function test_an_attempt_whose_market_is_not_recorded_is_reported_apart_and_never_as_the_default(): void
    {
        $body = $this->health('?market=all')->json('data');
        $markets = collect($body['markets'])->keyBy('market');

        $this->assertSame(1, $body['unattributed']['payments']['stuck_attempts'], 'the order with no market recorded');
        $this->assertSame('no_market_recorded', $body['unattributed']['reason']);
        $this->assertSame(2, $markets['SA']['payments']['stuck_attempts'], 'and Saudi Arabia did not absorb it');
    }

    public function test_an_attempt_that_was_not_for_an_order_is_left_out_rather_than_guessed_at(): void
    {
        $body = $this->health()->json('data');
        $total = collect($body['markets'])->sum(fn (array $market): int => $market['payments']['stuck_attempts'])
            + ($body['unattributed']['payments']['stuck_attempts'] ?? 0);

        $this->assertSame(4, $total, 'the wallet top-up is not counted in any market, nor in the unattributed bucket');
    }

    /**
     * A payment row keeps the moment it was started where an order's id would be looked for, so the storefront a checkout was started in is what says whose
     * it is, whatever number that moment happens to equal.
     */
    public function test_a_checkouts_payment_is_of_the_storefront_it_was_started_in_and_of_no_order(): void
    {
        DB::table('payment_requests')->where('id', 'kw-old-1')->update(['attribute_id' => '901']);

        $markets = collect($this->health()->json('data.markets'))->keyBy('market');

        $this->assertSame([2, 1], [$markets['SA']['payments']['stuck_attempts'], $markets['KW']['payments']['stuck_attempts']], 'order 901 is a Saudi one, and it is not what this payment is for');
        $this->assertSame([0, 0], [$markets['SA']['payments']['stuck_attempts_of_an_order'], $markets['KW']['payments']['stuck_attempts_of_an_order']]);
    }

    /** What an edited order still owes is paid for that order, so the payment is in the market the ORDER records, wherever the payer was. */
    public function test_the_payment_of_what_an_edited_order_owes_is_in_the_market_of_that_order(): void
    {
        $this->startedPaymentOfAnEditedOrder(id: 'due-kw', orderId: 904);
        $this->startedPaymentOfAnEditedOrder(id: 'due-of-no-market', orderId: 905);
        $this->startedPaymentOfAnEditedOrder(id: 'due-of-no-order', orderId: 999);

        $body = $this->health()->json('data');
        $markets = collect($body['markets'])->keyBy('market');

        $this->assertSame([2, 0], [$markets['SA']['payments']['stuck_attempts'], $markets['SA']['payments']['stuck_attempts_of_an_order']], 'it was paid from the Saudi storefront and is not a Saudi order');
        $this->assertSame([2, 1], [$markets['KW']['payments']['stuck_attempts'], $markets['KW']['payments']['stuck_attempts_of_an_order']], 'the checkout, and the payment of order 904');
        $this->assertSame([3, 1], [$body['unattributed']['payments']['stuck_attempts'], $body['unattributed']['payments']['stuck_attempts_of_an_order']], 'the checkout, order 905, and an order that is not there');
    }

    /** A payment that keeps something unreadable where its storefront belongs is of no market; it does not fail the answer for the others. */
    public function test_a_payment_whose_record_cannot_be_read_is_in_no_market(): void
    {
        DB::table('payment_requests')->where('id', 'sa-old-1')->update(['additional_data' => 'not json']);
        DB::table('payment_requests')->where('id', 'sa-old-2')->update(['additional_data' => null]);

        $body = $this->health()->assertOk()->json('data');

        $this->assertSame(0, collect($body['markets'])->keyBy('market')['SA']['payments']['stuck_attempts']);
        $this->assertSame(3, $body['unattributed']['payments']['stuck_attempts']);
    }

    /** Every figure of the answer says in words what it is a count of, so a figure added to a market is explained or it is red here. */
    public function test_every_figure_of_a_market_is_explained(): void
    {
        $body = $this->health()->json('data');
        $means = array_keys($body['means']);
        $market = $body['markets'][0];
        $explained = static fn (string $figure): bool => collect($means)->contains(static fn (string $key): bool => $key === $figure || str_starts_with($figure, "{$key}."));

        foreach (['payments' => $market['payments'], 'integrations.webhooks' => $market['integrations']['webhooks']] as $group => $figures) {
            foreach (array_keys($figures) as $figure) {
                $this->assertTrue($explained("{$group}.{$figure}"), "{$group}.{$figure} is given and never explained");
            }
        }
    }

    /**
     * The cost reconciliations nobody has settled, by the market the cost belongs to.
     *
     * A backlog rather than a window: a variance from last month that nobody has accepted is still money the platform cannot account for, so this figure
     * does not fall when the window moves. The states a person has reached -- matched, resolved, disputed -- are not breaks; a dispute is open with the
     * supplier, not on this platform's desk.
     */
    /**
     * The company that sells in a market, from `legal_entities`, which is keyed by country.
     *
     * Not the one configured platform-wide: repeating that under every market would say six markets are sold by one company, which is the opposite of the
     * plan's decision that each country has its own.
     */
    public function test_each_market_names_its_own_selling_company_and_the_unattributed_row_names_none(): void
    {
        $this->giveLegalEntities();

        $body = $this->health()->json('data');
        $markets = collect($body['markets'])->keyBy('market');

        $this->assertSame('Lavkoo Trading Company', $markets['SA']['legal_entity']);
        $this->assertSame('Lavkoo Kuwait', $markets['KW']['legal_entity']);
        $this->assertNull($markets['AE']['legal_entity'], 'a market with no company recorded says so rather than borrowing one');
        $this->assertNull($body['unattributed']['legal_entity'], 'rows nobody attributed belong to no company');
    }

    public function test_the_unsettled_reconciliations_are_counted_by_the_market_of_the_cost(): void
    {
        $this->giveReconciliations();

        $body = $this->health()->json('data');
        $markets = collect($body['markets'])->keyBy('market');

        $this->assertSame(2, $markets['SA']['payments']['reconciliation_breaks'], 'the variance and the unmatched invoice of the Saudi order');
        $this->assertSame(1, $markets['KW']['payments']['reconciliation_breaks'], 'the Kuwaiti channel account\'s');
        $this->assertSame(0, $markets['AE']['payments']['reconciliation_breaks']);
        $this->assertSame(1, $body['unattributed']['payments']['reconciliation_breaks'], 'a cost with neither an account nor an order');
    }

    public function test_a_reconciliation_somebody_has_settled_is_not_a_break(): void
    {
        $this->giveReconciliations();
        DB::table('operational_cost_reconciliations')->where('status', 'variance')->update(['status' => 'resolved']);

        $markets = collect($this->health()->json('data.markets'))->keyBy('market');

        $this->assertSame(1, $markets['SA']['payments']['reconciliation_breaks'], 'the unmatched invoice is still a break');
    }

    public function test_a_dispute_is_open_with_the_supplier_and_not_a_break_here(): void
    {
        $this->giveReconciliations();
        DB::table('operational_cost_reconciliations')->update(['status' => 'disputed']);

        $body = $this->health()->json('data');

        $this->assertSame(0, collect($body['markets'])->sum(fn (array $market): int => $market['payments']['reconciliation_breaks']));
        $this->assertSame(0, $body['unattributed']['payments']['reconciliation_breaks']);
    }

    public function test_the_answer_says_that_the_reconciliation_figure_is_a_backlog(): void
    {
        $means = $this->health()->json('data.means');

        $this->assertStringContainsString('BACKLOG', $means['payments.reconciliation_breaks']);
        $this->assertStringContainsString('does not fall when the window moves', $means['payments.reconciliation_breaks']);
    }

    public function test_the_open_shop_issues_are_counted_in_the_market_of_the_shop(): void
    {
        $this->giveSellerIssues();

        $body = $this->health()->json('data');
        $markets = collect($body['markets'])->keyBy('market');

        $this->assertSame(2, $markets['SA']['issues']['open_shop_issues'], 'the Saudi shop has two open breaches');
        $this->assertSame(1, $markets['KW']['issues']['open_shop_issues']);
        $this->assertSame(0, $markets['AE']['issues']['open_shop_issues'], 'a market with no shop of its own says zero');
    }

    public function test_a_cleared_breach_is_not_an_open_issue(): void
    {
        $this->giveSellerIssues();
        DB::table('seller_sla_breaches')->update(['status' => 'cleared', 'cleared_at' => now()]);

        $body = $this->health()->json('data');

        $this->assertSame(0, collect($body['markets'])->sum(fn (array $market): int => $market['issues']['open_shop_issues']));
        $this->assertSame(0, $body['unattributed']['issues']['open_shop_issues']);
    }

    /**
     * A shop granted SEVERAL markets belongs to no single one of them, so its issues are reported apart rather than put under the first
     * market found -- which would be a count an operator acts on.
     */
    public function test_a_shop_of_several_markets_has_its_issues_reported_apart(): void
    {
        $this->giveSellerIssues();
        DB::table(SellerMarketScope::TABLE)->insert([
            'seller_id' => self::SAUDI_SHOP, 'staff_id' => 0, 'country' => 'BH', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $body = $this->health()->json('data');
        $markets = collect($body['markets'])->keyBy('market');

        $this->assertSame(0, $markets['SA']['issues']['open_shop_issues'], 'the shop is no longer only Saudi');
        $this->assertSame(3, $body['unattributed']['issues']['open_shop_issues'], 'its two, beside the one of the shop that is granted nothing');
    }

    /** And a shop granted nothing is not narrowed at all, so nothing of its own can be attributed either. */
    public function test_a_shop_granted_no_market_has_its_issues_reported_apart(): void
    {
        $this->giveSellerIssues();

        $body = $this->health()->json('data');

        $this->assertSame(1, $body['unattributed']['issues']['open_shop_issues'], 'the shop with no grant at all');
    }

    public function test_the_pending_approvals_are_counted_in_the_market_of_the_shop_that_asked(): void
    {
        $this->giveApprovalRequests();

        $body = $this->health()->json('data');
        $markets = collect($body['markets'])->keyBy('market');

        $this->assertSame(1, $markets['SA']['issues']['pending_approvals'], 'the one the Saudi shop asked for, and not the one an admin of the same id asked for');
        $this->assertSame(1, $markets['KW']['issues']['pending_approvals']);
        $this->assertSame(1, $body['unattributed']['issues']['pending_approvals'], 'the admin\'s, because nothing on that row names a shop');
    }

    public function test_an_approval_somebody_has_decided_is_no_longer_pending(): void
    {
        $this->giveApprovalRequests();
        DB::table('approval_requests')->update(['status' => 'approved', 'decided_at' => now()]);

        $body = $this->health()->json('data');

        $this->assertSame(0, collect($body['markets'])->sum(fn (array $market): int => $market['issues']['pending_approvals']));
        $this->assertSame(0, $body['unattributed']['issues']['pending_approvals']);
    }

    /**
     * The criterion names staff issues and escalations too. Neither has a record anywhere in this platform, so neither is SENT: a zero would
     * read as "none open", which is a different and untrue statement.
     */
    public function test_the_answer_says_that_staff_issues_and_escalations_are_not_recorded_at_all(): void
    {
        $body = $this->health()->json('data');

        $this->assertSame(['open_shop_issues', 'pending_approvals'], array_keys($body['markets'][0]['issues']));
        $this->assertStringContainsString('BACKLOG', $body['means']['issues.open_shop_issues']);
        $this->assertStringContainsString('keeps no record of either', $body['means']['issues.open_shop_issues']);
    }

    /**
     * The accounting queue by market, and the three figures kept apart because they are three different questions.
     *
     * A posting's market is the market of the COST it is for, which is the same rule the reconciliation figure uses, so the two figures of
     * one market are about the same costs.
     */
    public function test_the_accounting_postings_are_counted_by_the_market_of_the_cost(): void
    {
        $this->givePostings();

        $body = $this->health()->json('data');
        $markets = collect($body['markets'])->keyBy('market');

        $this->assertSame(2, $markets['SA']['integrations']['books']['queued_postings'], 'one pending and one that may have posted');
        $this->assertSame(1, $markets['SA']['integrations']['books']['postings_needing_a_person'], 'the one that needs review');
        $this->assertSame(1, $markets['SA']['integrations']['books']['overdue_postings'], 'the pending one whose turn has passed');
        $this->assertSame(1, $markets['KW']['integrations']['books']['postings_needing_a_person'], 'the dead one of the Kuwaiti account');
        $this->assertSame(0, $markets['KW']['integrations']['books']['queued_postings']);
        $this->assertSame(0, $markets['AE']['integrations']['books']['queued_postings'], 'a market with nothing says zero');
    }

    /** A posted entry is neither queued nor waiting on anybody: it is done, and only its moment is reported. */
    public function test_a_posted_entry_is_not_queued_and_its_moment_is_the_latest_one(): void
    {
        $this->givePostings();

        $markets = collect($this->health()->json('data.markets'))->keyBy('market');

        // Computed, not written out: the row is stored in the application's time zone and the answer is Zulu, so a literal here would be
        // pinning the offset of the machine that happened to run the test.
        $this->assertSame(
            Carbon::parse('2026-11-24 09:00:00')->utc()->toIso8601ZuluString(),
            $markets['SA']['integrations']['books']['last_posted_at'],
            'the later of the two Saudi postings',
        );
        $this->assertNull($markets['KW']['integrations']['books']['last_posted_at'], 'nothing of that market has ever posted');
    }

    /** An entry whose turn has not come yet is queued and NOT overdue: the queue is working, not stopped. */
    public function test_an_entry_whose_turn_has_not_come_is_not_overdue(): void
    {
        $this->givePostings();
        DB::table('odoo_posting_queue')->update(['available_at' => now()->addHour()]);

        $markets = collect($this->health()->json('data.markets'))->keyBy('market');

        $this->assertSame(2, $markets['SA']['integrations']['books']['queued_postings']);
        $this->assertSame(0, $markets['SA']['integrations']['books']['overdue_postings']);
    }

    /** A posting of something that is not a cost entry has no market to read and is counted apart rather than guessed at. */
    public function test_a_posting_of_something_that_is_not_a_cost_is_reported_apart(): void
    {
        $this->givePostings();

        $this->assertSame(1, $this->health()->json('data.unattributed.integrations.books.queued_postings'));
    }

    public function test_the_answer_says_what_the_accounting_figures_mean(): void
    {
        $means = $this->health()->json('data.means');

        $this->assertStringContainsString('Not a fault', $means['integrations.books.queued_postings']);
        $this->assertStringContainsString('BACKLOG', $means['integrations.books.postings_needing_a_person']);
        $this->assertStringContainsString('stopped worker', $means['integrations.books.overdue_postings']);
        $this->assertStringContainsString('not bounded by the window', $means['integrations.books.last_posted_at']);
    }

    public function test_the_integrations_of_each_market_report_their_accounts_failures_and_lateness(): void
    {
        $markets = collect($this->health()->json('data.markets'))->keyBy('market');

        $this->assertSame(1, $markets['SA']['integrations']['channels']['accounts']);
        $this->assertSame(1, $markets['SA']['integrations']['channels']['failing_resources'], 'three failures in a row is failing');
        $this->assertSame(1, $markets['KW']['integrations']['channels']['late_resources'], 'no success inside the window is late');
        $this->assertSame(0, $markets['AE']['integrations']['channels']['accounts'], 'a market with no account says zero');
    }

    public function test_failing_and_late_are_different_questions(): void
    {
        $markets = collect($this->health()->json('data.markets'))->keyBy('market');

        $this->assertSame(1, $markets['SA']['integrations']['channels']['failing_resources']);
        $this->assertSame(0, $markets['SA']['integrations']['channels']['late_resources'], 'it failed three times AND succeeded inside the window');
    }

    /**
     * The carriers of a market, told apart from its sales channels.
     *
     * Both answer "is this integration working", and they answer it from different tables with different columns, so the two figures are reported
     * separately and the sentence beside each says how it was worked out. A single "failing integrations" number would have added a count of three
     * failures in a row to a count of last-event-was-a-failure.
     */
    public function test_the_carriers_of_a_market_are_reported_apart_from_its_channels(): void
    {
        $markets = collect($this->health()->json('data.markets'))->keyBy('market');
        $body = $this->health()->json('data');

        $this->assertArrayHasKey('carriers', $markets['SA']['integrations']);
        $this->assertArrayHasKey('channels', $markets['SA']['integrations']);
        $this->assertSame(
            0,
            $markets['SA']['integrations']['carriers']['connections'],
            'this platform records no market for a carrier until storefronts are on, so its carriers are unattributed',
        );
        $this->assertSame(2, $body['unattributed']['integrations']['carriers']['connections'], 'the two shipped carriers');
        $this->assertStringContainsString(
            'different test',
            $this->health()->json('data.means')['integrations.carriers.failing_capabilities'],
            'the answer must say that this figure is not made the same way as the channels one',
        );
    }

    public function test_a_carriers_last_event_decides_whether_it_is_failing(): void
    {
        DB::table('provider_sync_states')->insert([
            ['provider' => 'torod_point', 'capability' => 'orders', 'last_success_at' => now()->subHour(), 'last_failure_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['provider' => 'torod_point', 'capability' => 'tracking', 'last_success_at' => now(), 'last_failure_at' => now()->subHour(), 'created_at' => now(), 'updated_at' => now()],
            ['provider' => 'm5azn', 'capability' => 'orders', 'last_success_at' => null, 'last_failure_at' => now(), 'created_at' => now(), 'updated_at' => now()],
        ]);

        $carriers = $this->health()->json('data.unattributed.integrations.carriers');

        $this->assertSame(2, $carriers['failing_capabilities'], 'the one that failed after succeeding, and the one that never succeeded');
        $this->assertSame(
            1,
            $carriers['late_capabilities'],
            'only the one that never succeeded: the other two succeeded inside the window, and failing is not the same question as late',
        );
    }

    /** A carrier with an account per country is a connection of each, and the one that fails is the failure of the country whose account it is. */
    public function test_a_countrys_own_account_with_a_carrier_is_counted_in_that_countrys_market(): void
    {
        foreach (['2026_12_23_100000_add_country_to_provider_credentials_and_cities', '2027_02_22_100100_keep_each_accounts_lists_apart'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        foreach (['' => [now(), null], 'KW' => [null, now()]] as $country => [$success, $failure]) {
            DB::table('integration_settings')->insert(['provider' => 'torod_point', 'country' => $country, 'enabled' => true, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('provider_sync_states')->insert([
                'provider' => 'torod_point', 'country' => $country, 'capability' => 'products', 'last_success_at' => $success, 'last_failure_at' => $failure,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $body = $this->health()->json('data');
        $carriersOf = static fn (array $health): array => array_intersect_key($health['integrations']['carriers'], ['connections' => 0, 'failing_capabilities' => 0]);

        $this->assertSame(['connections' => 1, 'failing_capabilities' => 1], $carriersOf(collect($body['markets'])->firstWhere('market', 'KW')));
        $this->assertSame(['connections' => 0, 'failing_capabilities' => 0], $carriersOf(collect($body['markets'])->firstWhere('market', 'SA')));
        $this->assertSame(['connections' => 2, 'failing_capabilities' => 0], $carriersOf($body['unattributed']), 'the platform-wide accounts, one of each carrier');
    }

    public function test_the_answer_says_what_each_figure_means(): void
    {
        $means = $this->health()->json('data.means');

        $this->assertStringContainsString('never confirmed', $means['payments.stuck_attempts']);
        $this->assertStringContainsString('closed the tab', $means['payments.stuck_attempts'], 'the figure is not a count of failures and must not be read as one');
        $this->assertStringContainsString('in a row', $means['integrations.channels.failing_resources']);
        $this->assertStringContainsString('never counted as the default market', $means['unattributed']);
    }

    /** The whole body, read for anything that is not a count or a timestamp. */
    public function test_the_answer_carries_no_amount_no_customer_no_reference_and_no_credential(): void
    {
        $body = $this->health()->json();
        $text = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        foreach (['199.50', '45.000', 'alharbi@example.test', 'txn-sa-old-1', 'a-secret-token', 'Visa'] as $mustNotAppear) {
            $this->assertStringNotContainsString($mustNotAppear, (string) $text, "the answer must not carry {$mustNotAppear}");
        }
    }

    public function test_a_market_an_operator_is_not_granted_is_not_in_their_answer(): void
    {
        $kuwaitOnly = $this->mintToken($this->platformAdmin(
            countries: ['KW'],
            grantOverrides: ['capabilities' => json_encode([PlatformAdminGrant::CAPABILITY_HEALTH])],
        ));

        $markets = collect($this->getJson(self::URL, $this->bearer($kuwaitOnly))->json('data.markets'))->pluck('market')->all();

        $this->assertSame(['KW'], $markets);
    }

    private function health(string $query = ''): TestResponse
    {
        return $this->getJson(self::URL . $query, $this->bearer($this->healthToken()));
    }

    private function healthToken(): string
    {
        return $this->mintToken($this->platformAdmin(
            grantOverrides: ['capabilities' => json_encode([PlatformAdminGrant::CAPABILITY_HEALTH])],
        ));
    }
}
