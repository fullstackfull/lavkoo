<?php

namespace Tests\Feature\PlatformAdmin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DailyManagementRoutes;
use Tests\Support\DoesDailyManagement;
use Tests\Support\RendersAnswersToFiles;

/**
 * The answers of daily management and of the theme drafts, rendered from a synthetic world into `docs/gcc/platform-admin-fixtures/daily-management/`.
 *
 * The same files stand in the seller app, whose tests draw its screens from them, for the reason {@see ContractFixturesTest} gives. Rebuild with
 * `PLATFORM_ADMIN_FIXTURES_REBUILD=1` and copy what changed to the app.
 */
class DailyManagementContractFixturesTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;
    use RendersAnswersToFiles {
        render as private asText;
    }

    private const DIRECTORY = __DIR__ . '/../../../docs/gcc/platform-admin-fixtures/daily-management';

    private const REBUILD = 'PLATFORM_ADMIN_FIXTURES_REBUILD';

    private const REFUSAL_CODES = [
        'error_not_possible' => 'not_possible',
        'error_theme_draft_changed' => 'theme_draft_changed',
        'error_invalid_body' => 'invalid_body',
        'error_panel_permission_missing' => 'panel_permission_missing',
        'error_theme_draft_not_found' => 'theme_draft_not_found',
        'error_level_not_allowed' => 'level_not_allowed',
    ];

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-17 12:00:00');
        Storage::fake('public');
        $this->buildDailyManagementWorld();
        $this->token = $this->operator()['token'];
        $this->withHeader('Accept-Language', 'en');
    }

    public function test_the_reads_answer_what_the_committed_files_say(): void
    {
        // So that a list holds a row: an empty one teaches a reader nothing of its members.
        foreach (['coupon_drafts.write', 'campaign_drafts.write', 'theme_pictures.keep'] as $act) {
            $this->perform(act: $act, token: $this->token)->assertOk();
        }

        foreach ($this->reads() as $name => [$path, $query]) {
            $this->fixture($name, $this->read(token: $this->token, path: $path, query: $query)->assertOk());
        }
    }

    public function test_a_change_of_a_draft_answers_what_the_committed_file_says(): void
    {
        $this->fixture('theme_change', $this->perform(act: 'theme_section.words', token: $this->token)->assertOk());
    }

    public function test_the_refusals_answer_what_the_committed_files_say(): void
    {
        $this->fixture('error_not_possible', $this->send(token: $this->token, path: 'theme-draft'));
        $this->fixture('error_theme_draft_changed', $this->send(token: $this->token, path: 'theme-draft/step', body: ['stamp' => 'read-long-ago', 'direction' => 'undo']));
        $this->fixture('error_invalid_body', $this->send(token: $this->token, path: 'coupon-drafts', body: ['title' => 'Spring']));
        $this->fixture('error_level_not_allowed', $this->perform(act: 'banners.draft', token: $this->operator(level: 1)['token']));
        $this->fixture('error_panel_permission_missing', $this->perform(act: 'banners.draft', token: $this->operator(adminOverrides: ['id' => 9, 'admin_role_id' => $this->roleWithNothing()])['token']));

        $this->prepareFor(act: 'theme_draft.start');
        $this->fixture('error_theme_draft_not_found', $this->read(token: $this->token, path: 'theme-draft'));
    }

    public function test_every_read_there_is_has_a_file_and_no_file_stands_alone(): void
    {
        $this->assertCount(count(DailyManagementRoutes::READINESS) + count(DailyManagementRoutes::READS), $this->reads(), 'a read of daily management is not rendered');

        $committed = array_map(static fn (string $path): string => basename($path, '.json'), glob(self::DIRECTORY . '/*.json'));
        $this->assertEqualsCanonicalizing([...array_keys($this->reads()), 'theme_change', ...array_keys(self::REFUSAL_CODES)], $committed);
    }

    public function test_every_refusal_holds_the_code_its_name_promises(): void
    {
        foreach (self::REFUSAL_CODES as $name => $code) {
            $answer = json_decode((string) file_get_contents(self::DIRECTORY . "/{$name}.json"), true);

            $this->assertGreaterThanOrEqual(400, $answer['status']);
            $this->assertSame($code, $answer['body']['errors'][0]['code'], $name);
        }
    }

    /** @return array<string, array{0: string, 1: array<string, string>}> */
    private function reads(): array
    {
        $market = ['market' => self::MANAGED_MARKET];

        return [
            'market_readiness' => ['market-readiness', $market],
            'own_products' => ['own-products', $market],
            'own_product' => ['own-products/' . self::OWN_PRODUCT, []],
            'order_step' => ['orders/' . self::ORDER . '/step', []],
            'banners' => ['banners', $market],
            'coupon_drafts' => ['coupon-drafts', $market],
            'campaign_drafts' => ['campaign-drafts', $market],
            'themes' => ['themes', []],
            'theme_versions' => ['theme-versions', $market],
            'theme_draft' => ['theme-draft', $market],
            'theme_section' => ["theme-sections/{$this->hero->id}", $market],
            'theme_look' => ['theme-look', $market],
            'theme_pictures' => ['theme-pictures', $market],
            'theme_preview' => ['theme-preview', $market],
            'theme_starts' => ['theme-starts', $market],
            'theme_parts' => ['theme-parts', $market + ['page' => 'home']],
        ];
    }

    /**
     * The three things that are new on every run: the stamp of a draft, the name a picture is stored under, and the key of a preview, which is not for a
     * file of the repository besides.
     */
    private function render(TestResponse $response): string
    {
        $response->setContent(preg_replace(
            ['/"stamp":"[0-9a-f]{20}"/', '/theme-1-[A-Za-z0-9]+-/', '/theme_preview=[^"&]+/'],
            ['"stamp":"the-stamp-it-has-now"', 'theme-1-picture-', 'theme_preview=KEY'],
            $response->getContent(),
        ));

        return $this->asText($response);
    }

    private function roleWithNothing(): int
    {
        return DB::table('admin_roles')->insertGetId(['name' => 'Reads nothing', 'module_access' => json_encode([]), 'status' => 1]);
    }
}
