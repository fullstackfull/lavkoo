<?php

namespace Tests\Feature\Theme;

use App\Http\Controllers\Admin\Settings\ThemeBuilderController;
use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\SectionVisibility;
use App\Services\Theme\Studio\ThemeParts;
use App\Services\Theme\ThemeBuilderService;
use App\Services\Theme\ThemeDelivery;
use App\Services\Theme\ThemeManager;
use App\Services\Theme\ViewerContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BecomesAShopOfAnotherCountry;
use Tests\Support\BuildsBusinessPages;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The editor of the shop's pages and the countries it asks about (DEF-PORT-150).
 *
 * Every section offered "Show in these markets" with a tick for each country the platform knows, and every picture an upload for each of them, in a shop that sells in
 * one. A tick for another country hides the section from every visitor there is. While the shop sells in one country neither is offered; what a section or a card says
 * already is kept, obeyed, and shown where it can be taken away; and with several countries everything is offered as before.
 */
class TheEditorAsksAShopOfOneCountryAboutNoMarketTest extends TestCase
{
    use BecomesAShopOfAnotherCountry;
    use BuildsBusinessPages;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const EVERY_MARKET = ['SA', 'AE', 'KW', 'QA', 'BH', 'OM'];

    private ThemeVersion $draft;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildBusinessPageTables();
        $this->buildThemeWorld();
        config(['gcc.storefronts.enabled' => false]);
        $theme = $this->giveTheme(name: 'Signature', country: null, active: true);
        $this->draft = app(ThemeManager::class)->createDraftFrom($this->givePublishedVersion(theme: $theme, revision: 1, spacerHeight: 40));
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('theme_saved_parts');
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function shopsOfOneCountry(): array
    {
        return ['Saudi Arabia' => ['SA'], 'Iraq' => ['IQ'], 'Syria' => ['SY'], 'Kuwait' => ['KW']];
    }

    #[DataProvider('shopsOfOneCountry')]
    public function test_a_shop_of_one_country_is_offered_no_market_for_a_section_and_none_for_a_picture(string $home): void
    {
        $this->becomeAShopOf($home);

        foreach (['banner_strip', 'product_slider', 'spacer'] as $type) {
            $form = $this->formOf($this->section(type: $type));

            $this->assertArrayNotHasKey('markets', $form['schema'], $type);
            $this->assertNotContains('markets', $form['styleKeys'], $type);
        }
        $this->assertSame([], $this->formOf($this->section(type: 'banner_strip'))['schema']['image']['markets']);
        $this->assertSame([], $this->formOfTheCard($this->card())['schema']['image']['markets']);
    }

    public function test_with_several_countries_each_of_them_is_offered_again(): void
    {
        config(['gcc.storefronts.enabled' => true]);

        $form = $this->formOf($this->section(type: 'banner_strip'));

        $this->assertSame(self::EVERY_MARKET, $form['schema']['markets']['options']);
        $this->assertContains('markets', $form['styleKeys']);
        $this->assertSame(self::EVERY_MARKET, array_keys($form['schema']['image']['markets']));
        $this->assertSame('Kuwait (KWD)', $form['schema']['image']['markets']['KW']);
        $this->assertSame(self::EVERY_MARKET, array_keys($this->formOfTheCard($this->card())['schema']['image']['markets']));
    }

    public function test_a_section_kept_for_another_country_is_still_hidden_and_its_tick_can_be_taken_away(): void
    {
        $section = $this->section(type: 'spacer', settings: ['markets' => 'KW']);
        $form = $this->formOf($section);

        $this->assertSame(['SA', 'KW'], $form['schema']['markets']['options'], 'the country that is ticked and the shop\'s own');
        $this->assertSame('KW', $form['settings']['markets']);
        $this->assertSame(SectionVisibility::REASON_MARKET, $this->reasonItIsHidden($section));

        app(ThemeBuilderService::class)->updateSection($section, ['markets' => ''] + $form['settings']);

        $this->assertNull($this->reasonItIsHidden($section->fresh()));
        $this->assertArrayNotHasKey('markets', $this->formOf($section->fresh())['schema']);
    }

    public function test_a_tick_for_the_shops_own_country_alone_stays_stored_without_a_word_about_it(): void
    {
        $section = $this->section(type: 'spacer', settings: ['markets' => 'SA']);
        $form = $this->formOf($section);

        $this->assertArrayNotHasKey('markets', $form['schema']);
        app(ThemeBuilderService::class)->updateSection($section, ['height' => 60] + $form['settings']);

        $this->assertSame(['SA', 60], [$section->fresh()->settings['markets'], $section->fresh()->settings['height']]);
        $this->assertNull($this->reasonItIsHidden($section->fresh()));
    }

    public function test_a_picture_one_country_holds_keeps_its_field_because_the_shop_is_still_shown_it(): void
    {
        $card = $this->card(settings: ['image' => '/storage/shared.webp', 'image_market_SA' => '/storage/own.webp']);
        $form = $this->formOfTheCard($card);

        $this->assertSame(['SA' => 'Saudi Arabia (SAR)'], $form['schema']['image']['markets']);
        $this->assertSame('/storage/own.webp', $form['settings']['image_market_SA']);
        $this->assertSame(url('/storage/own.webp'), $this->pictureShown());

        app(ThemeBuilderService::class)->updateBlock($card, ['image_market_SA' => ''] + $form['settings']);

        $this->assertSame(url('/storage/shared.webp'), $this->pictureShown());
        $this->assertSame([], $this->formOfTheCard($card->fresh())['schema']['image']['markets']);
    }

    public function test_a_kept_part_names_its_country_only_where_a_page_tells_one(): void
    {
        (require database_path('migrations/2027_03_23_100000_create_theme_saved_parts_table.php'))->up();
        $section = $this->section(type: 'spacer');
        foreach (['Of this country' => 'SA', 'From the time it sold in Kuwait' => 'KW'] as $name => $market) {
            app(ThemeParts::class)->keep(kind: 'section', name: $name, page: 'home', taken: ['market' => $market] + app(ThemeParts::class)->take($this->draft, 'home', [$section->id]), adminId: null);
        }
        $told = static fn (): array => array_column(app(ThemeParts::class)->kept(), 'market', 'name');

        $this->assertEquals(['Of this country' => null, 'From the time it sold in Kuwait' => 'KW'], $told());

        config(['gcc.storefronts.enabled' => true]);
        $this->assertEquals(['Of this country' => 'SA', 'From the time it sold in Kuwait' => 'KW'], $told());
    }

    private function section(string $type, array $settings = []): ThemeSection
    {
        return app(ThemeBuilderService::class)->addSection($this->draft, 'home', $type, $settings);
    }

    private function card(array $settings = []): ThemeBlock
    {
        return app(ThemeBuilderService::class)->addBlock(section: $this->section(type: 'hero_banner'), type: 'slide', settings: $settings);
    }

    /** @return array<string, mixed> what the inspector draws its form of a section from */
    private function formOf(ThemeSection $section): array
    {
        return $this->asked('sectionSchema', ['type' => $section->type, 'section_id' => $section->id]);
    }

    /** @return array<string, mixed> */
    private function formOfTheCard(ThemeBlock $card): array
    {
        return $this->asked('blockSchema', ['block_id' => $card->id]);
    }

    /** @return array<string, mixed> */
    private function asked(string $action, array $query): array
    {
        $request = Request::create('/admin/theme/builder', 'GET', $query);
        app()->instance('request', $request);

        return app(ThemeBuilderController::class)->{$action}($request)->getData(true);
    }

    private function reasonItIsHidden(ThemeSection $section): ?string
    {
        return app(SectionVisibility::class)->reasonFor(
            section: ['is_visible' => true, 'settings' => app(SectionRegistry::class)->normalizeSettings($section->type, $section->settings)],
            viewer: new ViewerContext(),
        );
    }

    /** The picture of the one slide, as a customer of the shop is sent it. */
    private function pictureShown(): ?string
    {
        $viewer = new ViewerContext(platform: ViewerContext::PLATFORM_APP, device: ViewerContext::DEVICE_MOBILE, supportedComponents: ['hero_banner', 'spacer'], uiEngineVersion: 3);
        $sections = app(ThemeDelivery::class)->previewPayload($this->draft, 'home', $viewer)['sections'];

        return collect($sections)->firstWhere('type', 'hero_banner')['blocks'][0]['settings']['image'] ?? null;
    }
}
