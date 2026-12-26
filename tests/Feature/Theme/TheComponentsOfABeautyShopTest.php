<?php

namespace Tests\Feature\Theme;

use App\Services\Theme\SectionDataResolver;
use App\Services\Theme\SectionReadiness;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeSourceMap;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery\MockInterface;
use Tests\Support\BuildsStaffScopeWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The campaign that fills the screen, the offer that floats, the messages that run, the story with its products, the brands by letter and the facts side by side.
 */
class TheComponentsOfABeautyShopTest extends TestCase
{
    use BuildsStaffScopeWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildStaffAdminTables();
        $this->buildStaffProductTables();
        $this->buildStaffPromotionTables();
        $this->runStaffScopeMigration();
        $this->primeTaxSystemCache();
        $this->buildThemeWorld();
        foreach (['slug', 'image'] as $column) {
            Schema::hasColumn('brands', $column) || Schema::table('brands', static fn (Blueprint $table) => $table->string($column)->nullable());
        }
        DB::table('brands')->delete();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->rollBackStaffScopeMigration();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_brands_stand_under_the_letter_a_shopper_looks_under(): void
    {
        $this->brands(['Zoya', 'أمواج', 'إيلاف', 'العربية للعود', 'avene', '3INA', 'Aesop', 'Switched off' => 0]);

        $found = app(SectionDataResolver::class)->brandsByLetter(200);

        $this->assertSame(['A', 'Z', 'ا', 'ع', '#'], array_map(strval(...), $found->keys()->all()));
        $this->assertSame(['Aesop', 'avene'], $found['A']->pluck('name')->all());
        $this->assertEqualsCanonicalizing(['أمواج', 'إيلاف'], $found['ا']->pluck('name')->all());
        $this->assertSame(['العربية للعود'], $found['ع']->pluck('name')->all());
        $this->assertSame(['3INA'], $found['#']->pluck('name')->all());
    }

    public function test_a_directory_with_no_brand_is_not_drawn(): void
    {
        $settings = app(SectionRegistry::class)->normalizeSettings('brand_directory', []);
        $readiness = app(SectionReadiness::class);

        $this->assertFalse($readiness->willRender('brand_directory', $settings, [], ['brandsByLetter' => []]));
        $this->assertSame(SectionReadiness::NO_CONTENT, $readiness->verdict('brand_directory', $settings, [])['state']);
        $this->brands(['Aesop']);
        $this->assertSame(SectionReadiness::READY, $readiness->verdict('brand_directory', $settings, [])['state']);
    }

    public function test_a_campaign_goes_when_its_time_is_over_or_stays_without_its_clock(): void
    {
        $readiness = app(SectionReadiness::class);
        $campaign = fn (array $own): array => app(SectionRegistry::class)->normalizeSettings('campaign_takeover', ['title' => 'Season', ...$own]);
        $past = now()->subHour()->format('Y-m-d H:i');

        $this->assertFalse($readiness->willRender('campaign_takeover', $campaign(['title' => '']), [], []));
        $this->assertTrue($readiness->willRender('campaign_takeover', $campaign([]), [], []));
        $this->assertFalse($readiness->willRender('campaign_takeover', $campaign(['ends_on' => $past]), [], []));
        $this->assertTrue($readiness->willRender('campaign_takeover', $campaign(['ends_on' => $past, 'when_over' => 'keep']), [], []));

        $this->assertStringNotContainsString('role="timer"', $this->drawn('campaign_takeover', ['title' => 'Season', 'ends_on' => $past, 'when_over' => 'keep']));
        $this->assertStringContainsString('role="timer"', $this->drawn('campaign_takeover', ['title' => 'Season', 'ends_on' => now()->addDay()->format('Y-m-d H:i')]));
    }

    public function test_a_card_of_a_campaign_has_a_colour_of_its_own_and_words_that_are_read_on_it(): void
    {
        $registry = app(SectionRegistry::class);
        $cards = array_map(fn (array $own): array => ['type' => 'column', 'settings' => $registry->normalizeBlockSettings('column', ['title' => 'Season', ...$own])], [
            ['background' => '#F3D9DC'], ['background' => '#053522'], ['background' => '#fff'], ['background' => 'pink'], ['background' => 'red;position:fixed'], [],
        ]);

        $row = $this->drawn('content_columns', ['title' => 'Campaigns', 'arrangement' => 'rail'], $cards);

        preg_match_all('/--lk-panel:([^;]+);--lk-ink:([^"]+)"/', $row, $colours, PREG_SET_ORDER);
        $this->assertSame([['#F3D9DC', '#14221B'], ['#053522', '#FFFFFF'], ['#fff', '#14221B'], ['pink', '#14221B']], array_map(static fn (array $found): array => [$found[1], $found[2]], $colours));
        $this->assertSame(6, substr_count($row, 'class="lk-column '));
        $this->assertStringNotContainsString('position:fixed', $row);
        $this->assertMatchesRegularExpression('/data-ml-rail="(ml-cards-[^"]+)".+class="lk-columns lk-items is-plain is-rail[^>]+id="\1" tabindex="0"/s', $row, 'the arrows move this row, and the keyboard reaches it');

        $still = $this->drawn('content_columns', ['title' => 'Campaigns'], $cards);
        $this->assertStringContainsString('is-plain is-grid', $still);
        $this->assertStringNotContainsString('data-ml-rail', $still);
    }

    public function test_a_floating_offer_waits_and_can_be_closed(): void
    {
        $page = $this->drawn('floating_strip', ['text' => 'Gift wrapping', 'after_seconds' => 9, 'closed_for_days' => 3]);

        $this->assertMatchesRegularExpression('/<aside class="lk-floating[^>]+hidden\s+data-lk-floating="[^"]+" data-after="9" data-closed-for="3">/', $page);
        $this->assertStringContainsString('lk-floating__close', $page);
        $this->assertFalse(app(SectionReadiness::class)->willRender('floating_strip', app(SectionRegistry::class)->normalizeSettings('floating_strip', []), [], []));
    }

    public function test_running_messages_are_read_out_once_on_a_page_and_above_the_header(): void
    {
        $blocks = [['type' => 'message', 'settings' => ['text' => 'Original products', 'link' => '/products']], ['type' => 'message', 'settings' => ['text' => '', 'link' => '']]];
        $settings = app(SectionRegistry::class)->normalizeSettings('ticker', []);
        $this->mock(StorefrontThemeRenderer::class, fn (MockInterface $renderer) => $renderer->shouldReceive('sectionsFor')->with('header')
            ->andReturn([['id' => 7, 'type' => 'ticker', 'settings' => $settings, 'blocks' => $blocks]]));

        foreach ([view('theme-sections.header')->render(), view('theme-sections.partials.ticker', ['s' => $settings, 'messages' => $blocks])->render()] as $drawn) {
            $this->assertSame(16, substr_count($drawn, 'Original products'));
            $this->assertSame(1, preg_match_all('/<a href="\/products"\s*>/', $drawn), 'one of them is reached with the keyboard');
            $this->assertSame(1, substr_count($drawn, '<ul aria-hidden="true">') + substr_count($drawn, '<ul  aria-hidden="true" >'));
        }
        $this->assertSame('', trim(view('theme-sections.partials.ticker', ['s' => $settings, 'messages' => [$blocks[1]]])->render()));
    }

    public function test_the_app_is_told_where_the_products_are_and_which_moment_it_counts_to(): void
    {
        $hint = fn (string $type, array $settings): array => app(ThemeSourceMap::class)->for($type, app(SectionRegistry::class)->normalizeSettings($type, $settings), []);

        $this->assertSame('/api/v1/products/new-arrival', $hint('editorial_collection', ['source' => 'new_arrival'])['endpoint']);
        $this->assertSame('5,9', $hint('compare_products', ['product_ids' => '5,9'])['params']['ids']);
        $this->assertSame('/api/v1/brands', $hint('brand_directory', [])['endpoint']);
        $this->assertSame(Carbon::parse('2030-01-05 18:00')->toIso8601String(), $hint('campaign_takeover', ['title' => 'Season', 'ends_on' => '2030-01-05 18:00'])['ends_at']);
        $this->assertSame(['kind' => 'inline'], $hint('campaign_takeover', ['title' => 'Season']));
    }

    /** @param  array<int|string, string|int>  $names */
    private function brands(array $names): void
    {
        foreach ($names as $name => $status) {
            DB::table('brands')->insert(['name' => is_string($name) ? $name : $status, 'status' => is_string($name) ? $status : 1]);
        }
    }

    /** @param  array<int, array{type: string, settings: array<string, mixed>}>  $blocks */
    private function drawn(string $type, array $settings, array $blocks = []): string
    {
        return view("theme-sections.types.{$type}", [
            's' => app(SectionRegistry::class)->normalizeSettings($type, $settings),
            '__ready' => app(SectionReadiness::class),
            '__section' => ['uuid' => 'one'],
            'rawBlocks' => $blocks,
            'loop' => (object) ['index' => 0, 'first' => true],
        ])->render();
    }
}
