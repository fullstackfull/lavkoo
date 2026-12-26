<?php

namespace Tests\Feature\Storefront;

use App\Models\ThemeBlock;
use App\Models\ThemeSection;
use App\Services\Theme\SectionRegistry;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\BuildsProductCatalog;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/** A card for which nobody has chosen a picture or an address is shown to customers as a calm card: not as the grey "no picture" sign of the panel, and not as a link that leads nowhere. */
class ACardWithoutAPictureOrALinkIsStillFinishedTest extends TestCase
{
    use BuildsProductCatalog;
    use BuildsStorefrontCatalog;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    private const WORDS = 'Words of the card';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCatalogTables();
        $this->runStorefrontCountryMigration();
        $this->buildThemeWorld();
        $this->switchStorefrontThemesOn();
        $this->openEveryStorefront();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function sectionsOfCards(): array
    {
        return array_combine($types = ['promotional_banner', 'banner_mosaic', 'split_banner', 'hero_banner', 'interest_tiles', 'usp_strip'], array_map(fn (string $type): array => [$type], $types));
    }

    #[DataProvider('sectionsOfCards')]
    public function test_a_card_of_words_alone_shows_no_sign_of_the_panel_and_no_dead_link(string $type): void
    {
        $page = $this->homePageWith(type: $type);

        $this->assertStringContainsString(self::WORDS, $page);
        $this->assertStringNotContainsString('image-place-holder', $page);
        $this->assertStringNotContainsString('javascript:', $page);
    }

    public function test_the_picture_that_stands_in_is_shipped_with_the_shop(): void
    {
        $this->assertFileExists(public_path('assets/lavkoo/placeholders/none.svg'));
    }

    /** A boxed card is painted with the paper of the shop, and white words on the dark panel would be white on white. */
    #[TestWith(['boxed', 1])]
    #[TestWith(['plain', 0])]
    #[TestWith(['dark', 0])]
    public function test_only_a_boxed_benefit_is_painted_as_a_card_of_paper(string $style, int $cards): void
    {
        $this->assertSame($cards, substr_count($this->homePageWith(type: 'usp_strip', settings: ['style' => $style]), 'class="ml-usp is-boxed"'));
    }

    private function homePageWith(string $type, array $settings = []): string
    {
        $version = $this->givePublishedVersion(theme: $this->giveTheme(name: 'Saudi', country: null, active: true), revision: 1, spacerHeight: 10);
        $section = ThemeSection::query()->create(['theme_version_id' => $version->id, 'page' => 'home', 'type' => $type, 'sort_order' => 2, 'settings' => $settings]);
        $card = app(SectionRegistry::class)->defaultBlockType(sectionType: $type);
        ThemeBlock::query()->create(['theme_section_id' => $section->id, 'type' => $card, 'sort_order' => 1, 'settings' => ['title' => self::WORDS]]);
        $this->serveRequestFromStorefront(country: 'SA');

        return view('theme-sections.home')->render();
    }
}
