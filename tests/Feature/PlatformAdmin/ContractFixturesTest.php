<?php

namespace Tests\Feature\PlatformAdmin;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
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
    use SeedsPlatformMarketData;

    private const DIRECTORY = __DIR__ . '/../../../docs/gcc/platform-admin-fixtures';

    private const REBUILD = 'PLATFORM_ADMIN_FIXTURES_REBUILD';

    /** The markets of the world the seeder builds, so that a drill-down is rendered for a market that holds rows and for one that holds none. */
    private const SAUDI = 'SA';

    private const EMPTY_MARKET = 'QA';

    /**
     * The refusals rendered by {@see test_the_refusals_of_the_api_answer_what_the_committed_fixtures_say}, named here as well so that
     * {@see test_the_directory_holds_exactly_the_answers_this_test_renders} knows the whole set without running the other test.
     *
     * @var list<string>
     */
    private const REFUSALS = [
        'error_unauthenticated',
        'error_invalid_market',
        'error_one_market_only',
        'error_market_not_allowed',
        'error_capability_not_allowed',
        'error_step_up_required',
    ];

    private ?string $owner = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedMarketScenario();
        $this->registerTheLegalEntities();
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
        $this->fixture('error_step_up_required', $this->getJson(self::PREFIX . '/exports/orders?market=SA', $this->bearer($this->ownerToken())));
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

        $rendered = array_merge(array_keys($this->reads()), self::REFUSALS);
        sort($rendered);

        $this->assertSame($rendered, $committed, 'the directory holds a file this test does not render, or is missing one it does');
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
            'audit_logs' => '/audit-logs',
            'health' => '/health',
            'devices' => '/devices',
            'sessions' => '/sessions',
        ];

        foreach (['orders', 'returns', 'products', 'inventory', 'sellers', 'logistics', 'configuration', 'reports'] as $read) {
            $reads[$read . '_sa'] = '/' . $read . '?market=' . self::SAUDI;
            $reads[$read . '_' . strtolower(self::EMPTY_MARKET)] = '/' . $read . '?market=' . self::EMPTY_MARKET;
        }

        return $reads;
    }

    /** Writes the answer when a rebuild is asked for, and otherwise says that the committed file is what the server answers. */
    private function fixture(string $name, TestResponse $response): void
    {
        $path = self::DIRECTORY . '/' . $name . '.json';
        $rendered = $this->render($response);

        if (getenv(self::REBUILD) !== false) {
            file_put_contents($path, $rendered);

            return;
        }

        $this->assertFileExists($path, "{$name}: the API answers something no committed fixture holds. Rebuild with " . self::REBUILD . '=1 and read the diff.');
        $this->assertSame(
            file_get_contents($path),
            $rendered,
            "{$name}: what the API answers is not what the committed fixture says. Either the answer changed and the seller app's copy of this file has to change with it, or it changed by accident."
        );
    }

    /**
     * The status and the body of an answer as the text of the file: pretty printed, with a newline at the end.
     *
     * The answer goes in as the server sends it. Nothing is normalised, because nothing needs to be: the clock is frozen,
     * the world is seeded, and the one thing that moved -- the random name of the admin the helper makes -- is pinned by
     * giving the owner a name instead of masking the one it got.
     */
    private function render(TestResponse $response): string
    {
        $body = json_decode($response->getContent(), true);

        return json_encode(
            ['status' => $response->getStatusCode(), 'body' => $body],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        ) . "\n";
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

    private function ownerToken(): string
    {
        return $this->owner ??= $this->mintToken($this->platformAdminWithEveryCapability(adminOverrides: ['name' => 'The platform owner']));
    }
}
