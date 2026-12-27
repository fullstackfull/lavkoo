<?php

namespace Tests\Feature\PlatformAdmin;

use App\Enums\PlatformAdmin\MfaMethod;
use App\Models\PlatformAdminGrant;
use App\Services\PlatformAdmin\PlatformAlertAcknowledgements;
use App\Services\PlatformAdmin\PlatformMarketNotes;
use App\Services\PlatformAdmin\PlatformMarketOperationalSettings;
use App\Services\PlatformAdmin\PlatformSellerTaskApprovals;
use App\Services\PlatformAdmin\PlatformStockReviews;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\RendersAnswersToFiles;
use Tests\Support\SeedsPlatformMarketData;

/**
 * The answers of the platform admin API, rendered from the test world into `docs/gcc/platform-admin-fixtures/` and compared on every run.
 *
 * ## Why this file exists
 *
 * The seller app does not talk to a server in its tests. It loads hand-written JSON from
 * `test/platform_admin/fixtures/`, and forty of those files say in the app's own index: `"source": "hand-written from
 * GCC-20-PLATFORM-ADMIN-API.md"`. So those tests prove that the app parses what somebody once wrote in a document, and a
 * document is not a server.
 *
 * On 2026-12-19 that cost something real. `GET /markets` answered one platform-wide company name for all six markets until
 * 2026-11-25, when it began answering the company `legal_entities` records for each country. The contract document was not
 * changed, the app's `markets_owner.json` was not changed, and the app's test went on asserting
 * `expect(find.text('Lavkoo Trading Co.'), findsNWidgets(6))` -- one company under six markets, which is the exact thing
 * L-08's identity criterion forbids. Three weeks of green app runs said nothing, because every one of them read the fixture.
 *
 * These files are rendered by asking the server. A member the server stops sending, starts sending, or renames fails this
 * test on the next run, and the app's copy of the file is then a diff somebody has to look at rather than a document
 * somebody has to remember to update.
 *
 * ## What is rendered
 *
 * Every GET read of the API as the owner of all six markets, and the refusals a client has to be able to read. Each file
 * holds the status and the body, because the app parses both: a 403 with a body is not a 200 with the same body.
 *
 * The writes are not here. The sign-in, the step-up, the sign-out, the ending of a session and the registering of a device
 * each answer something this API's own tests already pin, and rendering them would mean a token in a committed file.
 *
 * ## Why the answers are reproducible
 *
 * `seedMarketScenario()` freezes the clock at 2026-11-17 12:00 in the application time zone and builds a world of known
 * numbers, which fifteen other files of this suite already read. So `generated_at`, the thirty-day window and the expiry of
 * a token are the same on every run and on every machine, and the ids are the ids the seeder writes.
 *
 * Nothing is replaced, and that was measured rather than assumed. The renderer was first written to replace a password
 * fingerprint and the audit trail's hash chain; taking both replacements out and rebuilding changed not one byte, because
 * this API serves neither. The audit answer gives a line's id, action, market, token id, address, agent and context and NOT
 * the hash that chains it, and no answer carries a token or a fingerprint at all.
 * {@see test_nothing_in_a_rendered_answer_is_a_credential} is what keeps that true: it is a property of this API, and a
 * change that started serving a hash would fail it rather than quietly commit one.
 *
 * ## Rebuilding
 *
 * `PLATFORM_ADMIN_FIXTURES_REBUILD=1 php vendor/bin/phpunit tests/Feature/PlatformAdmin/ContractFixturesTest.php` writes
 * the files; without it the test compares and fails on any difference. Committing a rebuild is committing a change to what
 * this API answers, which is what the diff is for. CI never rebuilds, and
 * {@see test_no_workflow_asks_this_test_to_rebuild_the_files} is what makes that true rather than intended.
 */
class ContractFixturesTest extends PlatformAdminTestCase
{
    use RendersAnswersToFiles;
    use SeedsPlatformMarketData;

    private const DIRECTORY = __DIR__ . '/../../../docs/gcc/platform-admin-fixtures';

    private const REBUILD = 'PLATFORM_ADMIN_FIXTURES_REBUILD';

    /** The markets of the world the seeder builds, so that a drill-down is rendered for a market that holds rows and for one that holds none. */
    private const SAUDI = 'SA';

    private const EMPTY_MARKET = 'QA';

    /** The Saudi order that has waited too long, as an alert. An alert's id is made of its code and its market, so it is the same on every run. */
    private const SAUDI_ALERT = 'ec9a46872bbdb300';

    /**
     * Each refusal rendered by {@see test_the_refusals_of_the_api_answer_what_the_committed_fixtures_say}, against the code the contract says
     * that refusal carries (GCC-20-PLATFORM-ADMIN-API.md, the table of refusals). It is the whole set, so that
     * {@see test_the_directory_holds_exactly_the_answers_this_test_renders} knows it without running the other test.
     *
     * The codes are here and not only in the files because a file can hold one refusal under the name of another, and did: from 2026-12-18
     * until 2026-12-19 `error_step_up_required.json` held a 409 `order_market_not_recorded`, because the second factor is switched off for
     * this case and the step-up middleware therefore let the request through to the controller. The directory census above could not see it
     * -- the file was there, under the name the test renders -- and neither could the credential test. What sees it is
     * {@see test_every_refusal_holds_the_code_its_name_promises}, which is in this file because of that.
     *
     * `error_unauthenticated` is the one whose name is not its code: every failure to authenticate answers the same `platform_admin_auth`
     * body whatever the cause, which is the point of it, and naming the file after the cause would be naming something the body does not say.
     *
     * @var array<string, string>
     */
    private const REFUSAL_CODES = [
        'error_unauthenticated' => 'platform_admin_auth',
        'error_invalid_market' => 'invalid_market',
        'error_one_market_only' => 'one_market_only',
        'error_market_not_allowed' => 'market_not_allowed',
        'error_capability_not_allowed' => 'capability_not_allowed',
        'error_alert_not_found' => 'alert_not_found',
        'error_step_up_required' => 'step_up_required',
        'error_order_market_not_recorded' => 'order_market_not_recorded',
        'error_order_legal_entity_not_recorded' => 'order_legal_entity_not_recorded',
        'error_invalid_legal_entity' => 'invalid_legal_entity',
    ];

    /** The one read that is rendered in a world of its own ({@see test_the_figures_of_markets_that_sold_answer_what_the_committed_fixture_says}). */
    private const FIGURES_OF_SALES = 'figures_all_sold';

    private ?string $owner = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
        $this->registerTheLegalEntities();
        $this->raiseOneSupportIssue();
        $this->askOneStockReview();
        $this->acknowledgeOneAlert();
        $this->writeOneMarketNote();
        $this->setOneMarketSetting();
        $this->decideOneSellerTask();
    }

    /**
     * One stock review of the Saudi market, so that the fixture of that read holds a ROW: the shape of an ask is what a shell has to learn, and an
     * empty list teaches it nothing. The market that holds none renders the empty list beside it.
     */
    /**
     * One acknowledgement of the Saudi pending-order alert, so that the `alerts` fixture holds BOTH shapes of `acknowledged`.
     *
     * The world raises the same condition in Saudi Arabia and in Kuwait, so acknowledging one of them renders an alert carrying who said they had
     * seen it beside an alert carrying null -- which is what a shell needs to be held to, because a member that is sometimes an object and sometimes
     * null is the shape a reader written from one example gets wrong. It also proves in the bytes that acknowledging SILENCES NOTHING: both alerts
     * are still in the fixture, at the severity they had.
     */
    /**
     * One operational setting of the Saudi market, SET, so that the fixture holds both shapes (L2-5).
     *
     * The other two settings of the scope are left alone on purpose: the answer then shows one that has been set beside two that never have, which is
     * the distinction a screen gets wrong if it is written from one example.
     */
    private function setOneMarketSetting(): void
    {
        DB::table(PlatformMarketOperationalSettings::TABLE)->insert([
            'storefront_country' => self::SAUDI,
            'setting' => 'support_telephone',
            'value' => '+966 11 800 1000',
            'changed_by' => 4,
            'changed_at' => '2026-11-14 09:00:00',
            'created_at' => '2026-11-14 09:00:00',
            'updated_at' => '2026-11-14 09:00:00',
        ]);
    }

    /**
     * One decision about the Saudi shop's payout requests, so that the fixture of that read holds a ROW (L2-6).
     *
     * Seller 10 is the Saudi shop the seeder gives live products, so it is the one a decision may be taken about at all. The other two tasks of the
     * scope are left undecided on purpose: the answer then shows the whole log beside the three tasks the meta names, which is how a shell learns that
     * a task with no row is a task nobody has decided about rather than one that was refused.
     */
    private function decideOneSellerTask(): void
    {
        DB::table(PlatformSellerTaskApprovals::TABLE)->insert([
            'storefront_country' => self::SAUDI,
            'seller_id' => 10,
            'task' => 'payouts.request',
            'decision' => PlatformSellerTaskApprovals::APPROVED,
            'decided_by' => 4,
            'decided_at' => '2026-11-13 08:00:00',
            'note' => 'Their finance lead has been with the shop two years',
            'created_at' => '2026-11-13 08:00:00',
            'updated_at' => '2026-11-13 08:00:00',
        ]);
    }

    /** One note on the Saudi market's log, so that the fixture of that read holds a ROW and not an empty list (L2-4). */
    private function writeOneMarketNote(): void
    {
        DB::table(PlatformMarketNotes::TABLE)->insert([
            'storefront_country' => self::SAUDI,
            'written_by' => 4,
            'written_at' => '2026-11-15 14:30:00',
            'note' => 'Courier late this week; chased them on Tuesday and again on Thursday',
            'created_at' => '2026-11-15 14:30:00',
            'updated_at' => '2026-11-15 14:30:00',
        ]);
    }

    private function acknowledgeOneAlert(): void
    {
        DB::table(PlatformAlertAcknowledgements::TABLE)->insert([
            'alert_code' => 'orders_pending_too_long',
            'storefront_country' => self::SAUDI,
            'acknowledged_by' => 4,
            'acknowledged_at' => '2026-11-16 11:00:00',
            'note' => 'Chased the courier, waiting on them',
            'created_at' => '2026-11-16 11:00:00',
            'updated_at' => '2026-11-16 11:00:00',
        ]);
    }

    private function askOneStockReview(): void
    {
        DB::table(PlatformStockReviews::TABLE)->insert([
            'product_id' => 1,
            'seller_id' => 10,
            'storefront_country' => self::SAUDI,
            'legal_entity_id' => null,
            'requested_by' => 4,
            'requested_at' => '2026-11-12 08:00:00',
            'note' => 'Two customers say this is out of stock',
            'created_at' => '2026-11-12 08:00:00',
            'updated_at' => '2026-11-12 08:00:00',
        ]);
    }

    /**
     * One support issue of the Saudi market, so that the fixture of that read holds a ROW and not an empty list.
     *
     * It is raised here rather than in the shared seeder because no other test of this API needs one, and because what the app's own fixtures have to
     * learn from this file is the SHAPE of an issue -- an empty list teaches a reader nothing about the members, and the first thing a shell gets
     * wrong is a member it has never seen. The market that holds no rows (QA) renders the empty list beside it, which is the other half of the shape.
     *
     * What the customer wrote is put in on purpose: the fixture is then the proof that the API does NOT answer it.
     */
    private function raiseOneSupportIssue(): void
    {
        DB::table('support_tickets')->insert([
            'customer_id' => 1,
            'subject' => 'Parcel has not arrived',
            'type' => 'delivery',
            'priority' => 'medium',
            'description' => 'What the customer wrote, which this API never answers',
            'status' => 'pending',
            'storefront_country' => self::SAUDI,
            'created_at' => '2026-11-10 09:00:00',
            'updated_at' => '2026-11-10 09:00:00',
        ]);
    }

    public function test_the_reads_of_the_api_answer_what_the_committed_fixtures_say(): void
    {
        foreach ($this->reads() as $name => $query) {
            $this->fixture($name, $this->getJson(self::PREFIX . $query, $this->bearer($this->ownerToken())));
        }
    }

    public function test_the_refusals_of_the_api_answer_what_the_committed_fixtures_say(): void
    {
        $restricted = $this->platformAdmin(countries: ['AE']);

        $this->fixture('error_unauthenticated', $this->getJson(self::PREFIX . '/markets', ['Accept' => 'application/json']));
        $this->fixture('error_invalid_market', $this->getJson(self::PREFIX . '/overview?market=XX', $this->bearer($this->ownerToken())));
        $this->fixture('error_one_market_only', $this->getJson(self::PREFIX . '/orders?market=all', $this->bearer($this->ownerToken())));
        $this->fixture('error_market_not_allowed', $this->getJson(self::PREFIX . '/overview?market=SA', $this->bearer($this->mintToken($restricted))));
        $this->fixture('error_capability_not_allowed', $this->getJson(self::PREFIX . '/markets', $this->bearer($this->mintToken($this->platformAdmin(countries: null, grantOverrides: ['capabilities' => json_encode(['overview'])])))));

        // An alert that is over, one of a market the grant does not hold and an id nobody ever made are one answer.
        $this->fixture('error_alert_not_found', $this->getJson(self::PREFIX . '/alerts/0000000000000000', $this->bearer($this->ownerToken())));

        // The second factor is switched off for every test of this case (PlatformAdminTestCase::setUp), because a one-step sign-in is what a
        // staging server runs and otherwise every answer here would have to prove it. The export is the one route that asks for it again, so it
        // is switched on for this one request and off again straight after. Without that, PlatformAdminStepUp::isFresh() answers true outright --
        // there is no factor to prove -- the middleware lets the request through, and what gets rendered is the controller's own refusal. That is
        // exactly what the file named `error_step_up_required` held from 2026-12-18 until 2026-12-19: a 409 under the name of a 403.
        // The token has to carry how the factor was proved as well. With the factor required, PlatformAdminTokenService::principalFor() reads a
        // session that records no method as no session at all, so a plain minted token answers the 401 of a failure to authenticate and never
        // reaches the step-up at all. That is what this very call rendered on the first try.
        config(['gcc.platform_admin.mfa.required' => true]);
        $proved = $this->mintToken($this->platformAdminWithEveryCapability(), ['mfa_method' => MfaMethod::Totp->value]);
        $this->fixture('error_step_up_required', $this->getJson(self::PREFIX . '/exports/orders?market=SA', $this->bearer($proved)));
        config(['gcc.platform_admin.mfa.required' => false]);

        // The refusal that was rendered under the step-up name, now under its own: the export of a market's orders on an installation where an
        // order records no market, which is this seeded world and every installation whose GCC-05 migration has not run.
        $this->fixture('error_order_market_not_recorded', $this->getJson(self::PREFIX . '/exports/orders?market=SA', $this->bearer($this->ownerToken())));

        // Dividing a market's orders by the company that sold them, on the same installation: there is no such column here either, so the narrowing
        // is refused rather than answered as though every order of the market had been sold by the company asked for.
        $this->fixture('error_order_legal_entity_not_recorded', $this->getJson(self::PREFIX . '/orders?market=SA&legal_entity=1', $this->bearer($this->ownerToken())));
    }

    /**
     * The same ask once the column IS there: a company no order of this market names.
     *
     * It is a test of its own, and not the last line of the one above, because the column has to be there before the first request of the test and
     * cannot be added part-way through it. PlatformMarketFigures is `#[Scoped]` and memoises which columns `orders` has on first use, so a
     * request made before the migration leaves behind a reader that answers "no company column" for the rest of the test. Measured on 2026-12-19:
     * after the migration ran mid-test, `Schema::hasColumn('orders', 'legal_entity_id')` answered true and the controller's own reader answered
     * false in the same call, with the same object id as the request before it -- `forgetScopedInstances()` did not hand the controller a fresh
     * one. What that rendered was the 409 of the test above, under this file's name, which is what
     * {@see test_every_refusal_holds_the_code_its_name_promises} was written for.
     *
     * One Saudi order is given the Saudi company first, so the refusal shows the shape a client reads: the ids it may ask for, not an empty list.
     */
    public function test_the_refusal_of_a_company_no_order_names_answers_what_the_committed_fixture_says(): void
    {
        (require database_path('migrations/2026_11_27_100100_add_legal_entity_to_orders_table.php'))->up();
        DB::table('orders')->where('id', 1)->update(['legal_entity_id' => 1]);

        $this->fixture('error_invalid_legal_entity', $this->getJson(self::PREFIX . '/orders?market=SA&legal_entity=4040', $this->bearer($this->ownerToken())));
    }

    /**
     * The figures once orders record what they are sold in. The other world has no such column, so there no sale is told, and a phone has to draw both.
     *
     * It is a test of its own for the reason above: the columns have to be there before the first request.
     */
    public function test_the_figures_of_markets_that_sold_answer_what_the_committed_fixture_says(): void
    {
        foreach (['2026_11_26_100000_add_storefront_snapshot_to_orders_table', '2026_11_27_100100_add_legal_entity_to_orders_table'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        DB::table('currencies')->insert([
            ['id' => 1, 'name' => 'Saudi riyal', 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1, 'status' => 1],
            ['id' => 2, 'name' => 'Kuwaiti dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 1, 'status' => 1],
        ]);
        DB::table('business_settings')->insert([['type' => 'currency_model', 'value' => 'single_currency'], ['type' => 'system_default_currency', 'value' => '1']]);
        Cache::flush();

        foreach ([1 => ['SA', 'SAR', '129.95'], 2 => ['SA', 'SAR', '310.00'], 3 => ['SA', 'SAR', '86.50'], 4 => ['KW', 'KWD', '12.750'], 5 => ['KW', 'KWD', '31.500'], 6 => ['KW', 'KWD', '9.250'], 16 => ['SA', 'KWD', '4.500']] as $order => [$market, $currency, $amount]) {
            DB::table('orders')->where('id', $order)->update(['storefront_country' => $market, 'currency_code' => $currency, 'currency_rate' => 1, 'order_amount' => $amount, 'legal_entity_id' => $market === 'SA' ? 1 : 3]);
        }

        $this->fixture(self::FIGURES_OF_SALES, $this->getJson(self::PREFIX . '/figures?market=all&period=custom_date&from=2026-11-11&to=2026-11-17', $this->bearer($this->ownerToken())));
    }

    /**
     * Every file in the directory is one of these answers, so a rename leaves no orphan behind.
     *
     * Without this, renaming a read would leave the old file committed and passing: nothing would read it, and the next person to open the
     * directory would find two files for one answer with no way to tell which the server still sends.
     */
    public function test_the_directory_holds_exactly_the_answers_this_test_renders(): void
    {
        $committed = array_map(
            static fn (string $path): string => basename($path, '.json'),
            glob(self::DIRECTORY . '/*.json') ?: []
        );
        sort($committed);

        $rendered = array_merge(array_keys($this->reads()), array_keys(self::REFUSAL_CODES), [self::FIGURES_OF_SALES]);
        sort($rendered);

        $this->assertSame($rendered, $committed, 'the directory holds a file this test does not render, or is missing one it does');
    }

    /**
     * Every refusal holds the refusal its name promises.
     *
     * The census above asks whether a file is there. This asks whether it is the right one, which is a different question and the one that was
     * not being asked: a request can be refused for a reason that comes BEFORE the one being rendered, and then the file is a faithful answer
     * filed under the wrong name. A reader of `error_step_up_required.json` would take the API to answer `409 order_market_not_recorded` when
     * a step-up is wanted, which it does not, and the seller app's `PlatformAdminFailure.fromResponse` would read it as something else again.
     *
     * The status is checked as a refusal too, because the same mistake the other way -- a route that stopped refusing -- would otherwise be
     * committed as a 200 with a body of data under a name beginning `error_`.
     */
    public function test_every_refusal_holds_the_code_its_name_promises(): void
    {
        foreach (self::REFUSAL_CODES as $name => $code) {
            $path = self::DIRECTORY . '/' . $name . '.json';
            $this->assertFileExists($path);

            $answer = json_decode((string) file_get_contents($path), true);

            $this->assertIsArray($answer, $name . '.json: not an answer this test wrote');
            $this->assertGreaterThanOrEqual(400, $answer['status'], $name . '.json: a file named for a refusal that holds an answer of success');
            $this->assertSame($code, $answer['body']['errors'][0]['code'] ?? null, $name . '.json: the file holds one refusal under the name of another');
        }
    }

    /**
     * No rendered answer carries a credential.
     *
     * The answers of a signed-in API are the likeliest place for one to end up in a committed file: a token, the hash it is stored as, the
     * fingerprint of a password. Today none of them is served, and this is what says so on every run rather than once.
     *
     * The run of hex is looked for at 32 characters and not shorter, because an alert's id is a short hex digest of its code and its market
     * (`ec9a46872bbdb300`, 16 characters) and is meant to be in the answer: it is how the app knows two readings are of the same cause. A
     * sha256 is 64 and a sha1 is 40, so 32 separates the two without naming either.
     */
    public function test_nothing_in_a_rendered_answer_is_a_credential(): void
    {
        foreach (glob(self::DIRECTORY . '/*.json') ?: [] as $path) {
            $text = (string) file_get_contents($path);
            $name = basename($path);

            $this->assertStringNotContainsString('lkpa_', $text, "{$name}: a token of this API is in a committed file");
            $this->assertStringNotContainsString('$2y$', $text, "{$name}: a bcrypt hash is in a committed file");
            $this->assertStringNotContainsString('@example.test', $text, "{$name}: a test account's e-mail address is in a committed file");
            $this->assertSame([], $this->hexRunsIn($text), "{$name}: a long run of hex is in a committed file, which is what a hash or a token looks like");
        }
    }

    /**
     * No workflow asks this test to rebuild the files.
     *
     * A rebuild in CI would make the comparison answer itself: the job would write the files it then compares, and every drift would pass. The
     * variable is read with getenv, so a workflow naming it under `env:` at any level is what this looks for.
     */
    public function test_no_workflow_asks_this_test_to_rebuild_the_files(): void
    {
        $workflows = glob(__DIR__ . '/../../../.github/workflows/*.yml') ?: [];
        $this->assertNotEmpty($workflows, 'no workflow file was found, so this test would prove nothing');

        foreach ($workflows as $path) {
            $this->assertStringNotContainsString(
                self::REBUILD,
                (string) file_get_contents($path),
                basename($path) . ': a workflow names the rebuild variable, so a CI run could write the files it compares'
            );
        }
    }

    /**
     * The runs of 32 hex characters or more in the text, which is what a hash or a token looks like.
     *
     * @return list<string>
     */
    private function hexRunsIn(string $text): array
    {
        preg_match_all('/[0-9a-f]{32,}/', $text, $matches);

        return $matches[0];
    }

    /**
     * The reads of the API, each with the query a client sends it.
     *
     * A one-market read is rendered twice: over Saudi Arabia, which the seeder fills, and over Qatar, which it leaves
     * empty, because the shape of "nothing recorded" is a shape the app has to draw and is the one most easily got wrong.
     *
     * @return array<string, string>
     */
    private function reads(): array
    {
        $reads = [
            'me' => '/me',
            'markets' => '/markets',
            'overview_all' => '/overview?market=all',
            'overview_sa' => '/overview?market=SA',
            'alerts' => '/alerts',
            'alert_entities_sa' => '/alerts/' . self::SAUDI_ALERT,
            'audit_logs' => '/audit-logs',
            'health' => '/health',
            'devices' => '/devices',
            'sessions' => '/sessions',
        ];

        // The read of the daily-operations class (GCC-20 level 2, L2-1). It is here for the reason every read of this API is: the app's own
        // fixtures are built from these files, so an answer the shell has to read is held to the bytes the server actually sends.
        $reads['support_issues_sa'] = '/support-issues?market=' . self::SAUDI;
        $reads['support_issues_' . strtolower(self::EMPTY_MARKET)] = '/support-issues?market=' . self::EMPTY_MARKET;
        $reads['stock_reviews_sa'] = '/stock-reviews?market=' . self::SAUDI;
        $reads['stock_reviews_' . strtolower(self::EMPTY_MARKET)] = '/stock-reviews?market=' . self::EMPTY_MARKET;
        $reads['market_notes_sa'] = '/market-notes?market=' . self::SAUDI;
        $reads['market_notes_' . strtolower(self::EMPTY_MARKET)] = '/market-notes?market=' . self::EMPTY_MARKET;
        $reads['market_settings_sa'] = '/market-settings?market=' . self::SAUDI;
        $reads['market_settings_' . strtolower(self::EMPTY_MARKET)] = '/market-settings?market=' . self::EMPTY_MARKET;
        $reads['seller_task_approvals_sa'] = '/seller-task-approvals?market=' . self::SAUDI;
        $reads['seller_task_approvals_' . strtolower(self::EMPTY_MARKET)] = '/seller-task-approvals?market=' . self::EMPTY_MARKET;

        foreach (['orders', 'returns', 'products', 'inventory', 'sellers', 'logistics', 'configuration', 'reports'] as $read) {
            $reads[$read . '_sa'] = '/' . $read . '?market=' . self::SAUDI;
            $reads[$read . '_' . strtolower(self::EMPTY_MARKET)] = '/' . $read . '?market=' . self::EMPTY_MARKET;
        }

        // Where the Saudi alert above leads: the same list under the alert's condition, over the days the condition counts and not the window.
        $reads['orders_sa_pending_too_long'] = '/orders?market=' . self::SAUDI . '&condition=pending_too_long';
        $reads['figures_all'] = '/figures?market=all&period=this_week';
        $reads['figures_sa'] = '/figures?market=' . self::SAUDI . '&period=this_week';

        return $reads;
    }

    /** The company each of the six countries sells through, as `GET /markets` reads them: one per country, which `legal_entities.country` being UNIQUE is the rule for. */
    private function registerTheLegalEntities(): void
    {
        (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();

        $rows = [];
        foreach ([
            'SA' => ['Lavkoo Arabia Trading Co.', 'Lavkoo'],
            'AE' => ['Lavkoo Emirates FZ-LLC', 'Lavkoo'],
            'KW' => ['Lavkoo Kuwait W.L.L.', null],
            'QA' => ['Lavkoo Qatar W.L.L.', 'Lavkoo Qatar'],
            'BH' => ['Lavkoo Bahrain W.L.L.', 'Lavkoo'],
            'OM' => ['Lavkoo Oman L.L.C.', 'Lavkoo'],
        ] as $country => [$legalName, $tradeName]) {
            $rows[] = ['country' => $country, 'legal_name' => $legalName, 'trade_name' => $tradeName, 'status' => true, 'created_at' => now(), 'updated_at' => now()];
        }

        DB::table('legal_entities')->insert($rows);
    }

    /**
     * The one admin every read above is rendered for: every market, every capability, and the highest CLASS a grant may be made at.
     *
     * The class is here because the reads of this API are no longer all of one class: a read of daily operations is answered to a grant of that
     * class and refused to a monitor, so an owner token at level 1 would have rendered a 403 under the name of a read (GCC-20 level 2).
     */
    private function ownerToken(): string
    {
        return $this->owner ??= $this->mintToken($this->platformAdmin(
            null,
            adminOverrides: ['name' => 'The platform owner'],
            grantOverrides: [
                'capabilities' => json_encode(PlatformAdminGrant::CAPABILITIES),
                'level' => PlatformAdminGrant::LEVEL_DAILY_OPERATIONS,
            ],
        ));
    }
}
