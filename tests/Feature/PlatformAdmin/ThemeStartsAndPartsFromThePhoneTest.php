<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\Banner;
use App\Models\Theme;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\PlatformAdmin\Management\PlatformThemeDrafts;
use App\Services\PlatformAdmin\Management\PlatformThemeStarts;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\Starters\StarterDefinitions;
use App\Services\Theme\Starters\StarterThemeLibrary;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\ThemeCopyToMarket;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DoesDailyManagement;

/**
 * The first draft of a market that has no theme, and a ready-made section put into a draft, from the phone (F-037).
 *
 * Kuwait has a theme and Qatar has none. What a draft is made of is the panel's own library and its own copier; what is held here is that the draft is all
 * there is: no theme comes into use, no banner of another market is written, and no banner made for the draft is shown to anybody.
 */
class ThemeStartsAndPartsFromThePhoneTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;

    private const WITHOUT_A_THEME = 'QA';

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildDailyManagementWorld();
        $this->token = $this->operator(countries: [self::MANAGED_MARKET, self::WITHOUT_A_THEME])['token'];
    }

    public function test_a_market_without_a_theme_is_offered_the_ready_made_ones_and_the_themes_of_the_operators_other_markets(): void
    {
        $offered = $this->read(token: $this->token, path: 'theme-starts', query: ['market' => self::WITHOUT_A_THEME])->assertOk()->json('data');

        $this->assertFalse($offered['has_its_own']);
        $this->assertSame(array_keys(app(StarterThemeLibrary::class)->all()), array_column($offered['starters'], 'key'));
        foreach ($offered['starters'] as $starter) {
            $this->assertFileExists(public_path('assets/lavkoo/starters/' . basename($starter['picture'])));
            $this->assertGreaterThan(3, $starter['sections']);
            $this->assertNotSame('', $starter['about']);
        }
        $this->assertSame([[self::MANAGED_MARKET, 'Kuwait look']], array_map(static fn (array $theme): array => [$theme['market'], $theme['name']], $offered['themes']));

        $ofOneMarket = $this->operator(countries: [self::WITHOUT_A_THEME])['token'];
        $this->assertSame([], $this->read(token: $ofOneMarket, path: 'theme-starts', query: ['market' => self::WITHOUT_A_THEME])->json('data.themes'), 'the theme of a market this operator does not see is not told of');
        $this->assertTrue($this->read(token: $this->token, path: 'theme-starts')->json('data.has_its_own'));
    }

    /** @return array<string, array{0: array<string, string>}> */
    public static function sources(): array
    {
        return ['a ready-made theme' => [['starter' => 'beauty_house']], 'the theme of another market' => [['from_market' => self::MANAGED_MARKET]]];
    }

    /** @param array<string, string> $source */
    #[DataProvider('sources')]
    public function test_the_market_is_given_a_draft_and_its_customers_see_what_they_saw(array $source): void
    {
        $live = $this->everythingLive();

        $done = $this->begin($source)->assertOk()->json('data');

        $theme = app(StorefrontThemeResolver::class)->themeOf(storefront: self::WITHOUT_A_THEME);
        $this->assertSame([self::WITHOUT_A_THEME, false], [$theme->storefront_country, (bool) $theme->is_active]);
        $this->assertSame([[$done['draft_id'], ThemeVersion::STATUS_DRAFT]], ThemeVersion::query()->where('theme_id', $theme->id)->get()->map(static fn (ThemeVersion $version): array => [$version->id, $version->status])->all());
        $this->assertSame($live, $this->everythingLive());

        $page = $this->read(token: $this->token, path: 'theme-draft', query: ['market' => self::WITHOUT_A_THEME])->assertOk()->json('data');
        $this->assertSame([$done['draft_id'], $done['stamp']], [$page['draft_id'], $page['stamp']], 'the draft that was started is the one that is opened');
        $this->assertNotSame([], $page['sections']);

        $this->begin($source)->assertConflict()->assertJsonPath('errors.0.reason', PlatformThemeStarts::HAS_ITS_OWN);
        $this->assertSame(2, Theme::query()->count());
    }

    /** A main banner a card of the theme draws would be shown at the top of the other market's site the moment it was copied, draft or not. */
    #[DataProvider('bannerModes')]
    public function test_a_banner_the_copied_theme_draws_is_shown_to_nobody_in_the_new_market(string $mode): void
    {
        config(['gcc.storefronts.themes.copy.banners' => $mode]);
        $this->giveBanner(id: 90, markets: [self::MANAGED_MARKET], published: true);
        DB::table('theme_blocks')->update(['settings' => json_encode(['title' => 'Glow', 'banner_id' => 90])]);
        $source = (array) DB::table('banners')->find(90);

        $done = $this->begin(['from_market' => self::MANAGED_MARKET])->assertOk()->json('data');

        $drawn = ThemeBlock::query()->whereIn('theme_section_id', ThemeSection::query()->where('theme_version_id', $done['draft_id'])->select('id'))->firstOrFail()->settings['banner_id'];
        $this->assertNotSame(90, (int) $drawn);
        $this->assertSame('Theme Banner', DB::table('banners')->where('id', $drawn)->value('banner_type'), 'a type with no place of its own on the site');
        $this->assertSame([[self::WITHOUT_A_THEME], [self::MANAGED_MARKET]], array_map(static fn (int $id): array => StorefrontVisibility::storefrontsOf(entityType: StorefrontVisibility::BANNER, entityId: $id), [(int) $drawn, 90]));
        $this->assertSame($source, (array) DB::table('banners')->find(90));
        $shown = StorefrontVisibility::offeredIn(query: Banner::query()->withoutGlobalScopes()->where('published', 1), entityType: StorefrontVisibility::BANNER, country: self::WITHOUT_A_THEME)->pluck('banner_type')->all();
        $this->assertSame(['Theme Banner'], $shown);
    }

    /** @return array<string, array{0: string}> */
    public static function bannerModes(): array
    {
        return ['copied' => [ThemeCopyToMarket::BANNERS_DUPLICATE], 'shared, as a setting may have it' => [ThemeCopyToMarket::BANNERS_SHARE]];
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function startsThatAreNone(): array
    {
        return [
            'nothing' => [[]],
            'a ready-made theme nobody has' => [['starter' => '../beauty_house']],
            'the market itself' => [['from_market' => self::WITHOUT_A_THEME]],
            'a market this operator does not see' => [['from_market' => 'SA']],
        ];
    }

    /** @param array<string, mixed> $source */
    #[DataProvider('startsThatAreNone')]
    public function test_a_start_that_is_none_makes_nothing(array $source): void
    {
        $this->begin($source)->assertStatus(422);

        $this->assertSame(1, Theme::query()->count());
    }

    public function test_the_library_is_the_studios_with_the_picture_each_section_comes_with(): void
    {
        $parts = $this->read(token: $this->token, path: 'theme-parts', query: ['market' => self::MANAGED_MARKET, 'page' => 'home'])->assertOk()->json('data');

        $this->assertSame([], array_diff(array_column($parts, 'key'), array_keys(StarterDefinitions::parts())));
        $story = array_column($parts, null, 'key')['story'];
        $this->assertSame(['Editorial banner', 1], [$story['name'], $story['cards']]);
        $this->assertFileExists(public_path(ltrim($story['picture'], '/')));
        $this->read(token: $this->token, path: 'theme-parts', query: ['market' => self::MANAGED_MARKET, 'page' => 'nowhere'])->assertStatus(422);
    }

    /** Added where it was asked for, opened like any other section, and gone again with one step back. */
    public function test_a_section_of_the_library_is_added_to_the_draft_alone_and_taken_back(): void
    {
        $live = $this->everythingLive();
        $before = $this->sectionsOfTheDraft();

        $done = $this->add(['after' => $before[0]])->assertOk()->json('data');

        $this->assertSame([$before[0], $done['section_id'], ...array_slice($before, 1)], $this->sectionsOfTheDraft());
        $this->assertSame([$this->stamp(), ['undo' => 1, 'redo' => 0]], [$done['stamp'], $done['steps']]);
        $this->assertSame($live, $this->everythingLive());

        $card = $this->read(token: $this->token, path: 'theme-sections/' . $done['section_id'])->assertOk()->json('data.cards.0');
        $this->send(token: $this->token, path: "theme-sections/{$done['section_id']}/words", body: ['stamp' => $this->stamp(), 'card' => $card['id'], 'fields' => ['title' => 'Our words']])->assertOk();
        foreach (['undo', 'undo'] as $direction) {
            $this->send(token: $this->token, path: 'theme-draft/step', body: ['stamp' => $this->stamp(), 'direction' => $direction])->assertOk();
        }
        $this->assertCount(count($before), $this->sectionsOfTheDraft());
    }

    public function test_a_section_that_is_not_in_the_library_does_not_fit_or_comes_too_late_is_not_added(): void
    {
        $stamp = $this->stamp();

        $this->add(['part' => 'beauty_house:home'])->assertNotFound()->assertJsonPath('errors.0.code', 'theme_part_not_found');
        $this->add(['page' => 'nowhere'])->assertStatus(422);
        $this->add(['page' => 'header'])->assertConflict()->assertJsonPath('errors.0.reason', PlatformThemeDrafts::DOES_NOT_FIT);
        $this->add(['stamp' => 'read-long-ago'])->assertConflict()->assertJsonPath('errors.0.code', 'theme_draft_changed');
        $this->add(['after' => 999999])->assertNotFound();

        $this->assertSame($stamp, $this->stamp());
        $this->assertSame(0, $this->read(token: $this->token, path: 'theme-draft')->json('data.steps.undo'), 'a refusal leaves no step behind');
    }

    /** @param array<string, mixed> $source */
    private function begin(array $source): TestResponse
    {
        return $this->send(token: $this->token, path: 'theme-starts', body: $source, market: self::WITHOUT_A_THEME);
    }

    /** @param array<string, mixed> $asked */
    private function add(array $asked): TestResponse
    {
        return $this->send(token: $this->token, path: 'theme-parts', body: $asked + ['stamp' => $this->stamp(), 'page' => 'home', 'part' => 'story']);
    }

    /** What is in use anywhere: the themes that are, everything published of them, and every banner that is on. */
    private function everythingLive(): string
    {
        $published = DB::table('theme_versions')->where('status', '!=', ThemeVersion::STATUS_DRAFT)->get();
        $sections = DB::table('theme_sections')->whereIn('theme_version_id', $published->pluck('id'))->orderBy('id')->get();

        return json_encode([
            DB::table('themes')->where('is_active', true)->get(),
            $published,
            $sections,
            DB::table('theme_blocks')->whereIn('theme_section_id', $sections->pluck('id'))->orderBy('id')->get(),
            DB::table('banners')->orderBy('id')->get(),
        ], JSON_THROW_ON_ERROR);
    }
}
