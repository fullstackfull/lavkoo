<?php

namespace Tests\Feature\Storefront;

use App\Models\Theme;
use App\Services\Theme\StorefrontThemeRenderer;
use App\Services\Theme\ThemeManager;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsThemePreviewWorld;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * F-12: THE REAL PAGE HEAD OF THE STOREFRONT SHELL, rendered, and the tokens that come out of it.
 *
 * `StorefrontThemeDesignTokensTest` compares the CSS variables with the app's tokens, and it is the right class for that comparison --
 * but it renders the PARTIAL with settings it resolves itself, and that left the layout out of every measurement in this repository.
 * Its own card said so, with the mutation to prove it: a layout whose `@if` guard is always false passes all sixteen of its cases, and
 * on a real server not one variable would reach a single page. Nothing else covered it either: the only test that renders a storefront
 * page renders it through `tests/Support/views/storefront/layouts/front-end/app.blade.php`, a stand-in for the shell written so a
 * page's own markup can be drawn without the shell's database, and the design tokens are not in it. So the two lines that decide
 * whether a merchant's colours are ever seen were pinned by a string match on the layout's source and by nothing else.
 *
 * What is rendered here is those two lines THEMSELVES, cut out of the real layout by locating them in the real file and handed to
 * Blade:
 *
 *     @php($__themeSettings = app(StorefrontThemeRenderer::class)->publishedGlobalSettings(app(ThemeManager::class)))
 *     @if($__themeSettings)
 *         @include('partials.theme-global-tokens', ['themeSettings' => $__themeSettings])
 *     @endif
 *
 * They need the service and the partial and nothing of the shell, so they render here exactly as they render in the head of a page --
 * which is why this is a rendering and not another string match. A guard that cannot be true, an include that is removed, a settings
 * call that is changed and a partial that stops writing a variable are each red here, and the class says which.
 *
 * The draft-preview branch of `publishedGlobalSettings` is the second thing this closes. Its web side was read for the primary colour
 * only, through a direct call of the service, and a draft's variables were never compared with the preview payload the app is given.
 * Here the same head is rendered with a live preview token on the request and its variables are compared, token by token, with the
 * tokens of `GET /api/v1/theme/home?preview=<token>`: one draft, two surfaces, the same values.
 *
 * `getHexToRGBColorCode`'s own output is asserted here as well (`--web-primary-rgb`, `--bs-base-rgb`), which no test did: the card
 * recorded that the two RGB variables were compared with the helper applied to the app's colour, so the helper was on both sides of
 * the comparison and a helper that answered nonsense would have been compared with itself.
 */
class StorefrontThemeTokensReachThePageHeadTest extends TestCase
{
    use BuildsThemePreviewWorld;
    use BuildsThemeWorld;
    use RestoresLanguageFiles;

    /** The layout whose head writes the tokens: the shell of the default theme, which is the one theme_root_path() names. */
    private const LAYOUT = 'themes/default/layouts/front-end/app.blade.php';

    /** Where the head's token block begins in that layout, and the directive that closes it. */
    private const HEAD_OPENS = '@php($__themeSettings';

    private const HEAD_CLOSES = '@endif';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildThemeWorld();
        $this->switchStorefrontThemesOn();
        $this->openEveryStorefront();
        $this->givePreviewWorld();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        $this->dropThemeWorld();

        parent::tearDown();
    }

    /**
     * The token block of the real layout's head, rendered.
     *
     * @return array<string, string> the CSS variables it wrote, by name
     */
    private function cssVariablesOfTheRealPageHead(): array
    {
        preg_match_all('/(--[\w-]+):\s*([^;]+);/', $this->renderedHead(), $found);

        return array_combine($found[1], array_map('trim', $found[2]));
    }

    private function renderedHead(): string
    {
        $layout = (string) file_get_contents(resource_path(self::LAYOUT));
        $opens = strpos($layout, self::HEAD_OPENS);

        $this->assertIsInt($opens, self::LAYOUT . ' no longer holds ' . self::HEAD_OPENS . ': the head was refactored, so re-aim this class at where the tokens are written now.');

        $closes = strpos($layout, self::HEAD_CLOSES, $opens);
        $this->assertIsInt($closes, self::LAYOUT . ' opens the token block and never closes it');

        $head = substr($layout, $opens, $closes - $opens + strlen(self::HEAD_CLOSES));
        $this->assertStringContainsString('@include(', $head, 'the head between ' . self::HEAD_OPENS . ' and its ' . self::HEAD_CLOSES . ' includes no partial');

        return Blade::render($head);
    }

    /** @return array<string, array<string, mixed>> the tokens the app is given for this storefront, with a preview token when there is one */
    private function tokensTheAppIsGiven(?string $previewToken = null, ?string $storefront = null): array
    {
        return $this->appHome(token: $previewToken, storefront: $storefront)->assertOk()->json('tokens');
    }

    /** @return array<string, array{0: string, 1: string}> each storefront of this world and the primary colour of its published theme */
    public static function everyStorefrontAndItsPublishedColour(): array
    {
        return [
            'the default storefront' => ['SA', self::SAUDI_PUBLISHED_PRIMARY],
            'the Emirati storefront' => ['AE', self::EMIRATI_PUBLISHED_PRIMARY],
        ];
    }

    // ---- the head of a page of a storefront whose theme is published --------------------------------------------------------------------

    #[DataProvider('everyStorefrontAndItsPublishedColour')]
    public function test_the_real_page_head_writes_the_colours_of_the_published_theme_of_the_storefront_it_serves(string $storefront, string $primary): void
    {
        $this->serveRequestFromStorefront(country: $storefront);

        $variables = $this->cssVariablesOfTheRealPageHead();

        $this->assertSame($primary, $variables['--web-primary'] ?? null, 'the head of a page of this storefront writes its own published colour');
        $this->assertSame($primary, $variables['--base'] ?? null);
        $this->assertSame($primary . '10', $variables['--web-primary-10'] ?? null);
        $this->assertSame($primary . '20', $variables['--web-primary-20'] ?? null);
        $this->assertSame($primary . '40', $variables['--web-primary-40'] ?? null);
    }

    public function test_the_real_page_head_writes_every_variable_the_resolved_settings_give_it(): void
    {
        $this->serveRequestFromStorefront(country: 'SA');
        $settings = app(StorefrontThemeRenderer::class)->publishedGlobalSettings(manager: app(ThemeManager::class));

        $variables = $this->cssVariablesOfTheRealPageHead();

        $this->assertSame($settings['colors']['primary'], $variables['--web-primary'] ?? null);
        $this->assertSame($settings['colors']['secondary'], $variables['--web-secondary'] ?? null);
        $this->assertSame($settings['colors']['secondary'], $variables['--base-2'] ?? null);
        $this->assertSame((int) $settings['typography']['base_font_size'] . 'px', $variables['--theme-base-font-size'] ?? null);
        $this->assertSame((int) $settings['layout']['border_radius'] . 'px', $variables['--theme-border-radius'] ?? null);
    }

    /**
     * AND THE HEAD WRITES NO VARIABLE THAT NOTHING COMPARES.
     *
     * The comparison with the app is a comparison of the nine variables `StorefrontThemeDesignTokensTest::WEB_VARIABLES` declares, so a
     * tenth variable added to the partial would be written to every page of the storefront and compared with nothing. Reading the set
     * is what makes the comparison complete in the other direction: a new variable fails here and has to be given its token and its
     * value in the declaration, which is where the comparison with the app picks it up.
     *
     * The two RGB variables are in this set and not in that declaration, because they are a form of the primary colour rather than a
     * token of their own; they have their own case below.
     */
    public function test_the_real_page_head_writes_exactly_the_variables_the_comparison_with_the_app_knows(): void
    {
        $this->serveRequestFromStorefront(country: 'SA');

        $written = array_keys($this->cssVariablesOfTheRealPageHead());
        sort($written);

        $this->assertSame(
            ['--base', '--base-2', '--bs-base-rgb', '--theme-base-font-size', '--theme-border-radius', '--web-primary', '--web-primary-10', '--web-primary-20', '--web-primary-40', '--web-primary-rgb', '--web-secondary'],
            $written,
            'the page head writes a CSS variable this class does not know. If it carries a design token, add it to'
                . ' StorefrontThemeDesignTokensTest::WEB_VARIABLES so the comparison with the app covers it, and then add it here.',
        );
    }

    /**
     * The RGB variables are the colour of the head in decimal, asserted as the digits rather than by applying the helper to both sides.
     *
     * `getHexToRGBColorCode` was on both sides of the comparison that existed, so a helper that answered nothing at all would have
     * matched itself. `#112233` is 17, 34, 51 and that is written out here.
     */
    public function test_the_rgb_variables_of_the_real_page_head_are_the_colour_in_decimal(): void
    {
        $this->serveRequestFromStorefront(country: 'SA');

        $variables = $this->cssVariablesOfTheRealPageHead();

        $this->assertSame('17, 34, 51', $variables['--web-primary-rgb'] ?? null, self::SAUDI_PUBLISHED_PRIMARY . ' is 17, 34, 51');
        $this->assertSame('17, 34, 51', $variables['--bs-base-rgb'] ?? null);
    }

    /**
     * And the head writes NOTHING while no theme is published, which is what the guard is for: a storefront keeps the colours of its
     * business settings until a merchant publishes, and the variables of this block override them site-wide.
     */
    public function test_the_real_page_head_writes_no_variable_while_no_theme_is_published(): void
    {
        Theme::query()->update(['is_active' => false]);
        $this->forgetWhatTheThemeResolverLearnt();
        Cache::flush();
        $this->serveRequestFromStorefront(country: 'SA');

        $head = $this->renderedHead();

        $this->assertSame('', trim($head), 'a storefront with no published theme has no token block in its head at all');
        $this->assertSame([], $this->cssVariablesOfTheRealPageHead());
    }

    // ---- the head of a page a draft is being previewed on (F-07.1) ----------------------------------------------------------------------

    public function test_the_real_page_head_writes_the_colours_of_the_draft_while_its_preview_token_is_live(): void
    {
        $this->serveRequestFromStorefront(country: 'SA');
        $this->givePreviewTokenToTheRequest(token: $this->previewTokenOf(version: $this->saudiDraft));

        $variables = $this->cssVariablesOfTheRealPageHead();

        $this->assertSame(self::SAUDI_DRAFT_PRIMARY, $variables['--web-primary'] ?? null, 'the head of a previewed page writes the draft colour');
        $this->assertNotSame(self::SAUDI_PUBLISHED_PRIMARY, $variables['--web-primary'] ?? null);
    }

    /**
     * ONE DRAFT, TWO SURFACES, THE SAME VALUES: the variables the previewed page head writes are the tokens the app is given for the
     * same preview, which is the comparison the card recorded as missing.
     */
    public function test_the_variables_of_a_previewed_page_head_are_the_tokens_the_app_is_given_for_that_preview(): void
    {
        $token = $this->previewTokenOf(version: $this->saudiDraft);

        $this->serveRequestFromStorefront(country: 'SA');
        $this->givePreviewTokenToTheRequest(token: $token);
        $variables = $this->cssVariablesOfTheRealPageHead();

        // The app is asked AFTER the head is rendered, and the order is not a detail: a test request replaces the request the container
        // holds, and the head reads its preview token off that request (`request()?->query('theme_preview')`), so a request made first
        // leaves the head reading the app's own request and writing the PUBLISHED colours. The app's preview travels under a different
        // key (`preview`) and is given to it by appHome(), so neither surface is reading the other's.
        $tokens = $this->tokensTheAppIsGiven(previewToken: $token, storefront: 'SA');

        $this->assertSame($tokens['colors']['primary'], $variables['--web-primary'] ?? null, 'the page head and the app disagree about the draft colour');
        $this->assertSame($tokens['colors']['secondary'], $variables['--web-secondary'] ?? null);
        $this->assertSame((int) $tokens['typography']['base_font_size'] . 'px', $variables['--theme-base-font-size'] ?? null);
        $this->assertSame((int) $tokens['layout']['border_radius'] . 'px', $variables['--theme-border-radius'] ?? null);
        $this->assertSame(self::SAUDI_DRAFT_PRIMARY, $tokens['colors']['primary'], 'the app was given the draft, so the comparison is about a draft');
    }

    /** The preview token on the request, as the website reads it: the renderer looks it up on the current request. */
    private function givePreviewTokenToTheRequest(string $token): void
    {
        request()->merge([StorefrontThemeRenderer::PREVIEW_TOKEN_KEY => $token]);
    }
}
