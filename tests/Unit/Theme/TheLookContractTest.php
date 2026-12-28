<?php

namespace Tests\Unit\Theme;

use App\Http\Middleware\PreviewThemeInLanguage;
use App\Models\BusinessSetting;
use App\Models\ThemeVersion;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\Experience\ExperienceContrast;
use App\Services\Theme\Experience\ExperienceMotion;
use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\Experience\ExperienceResolver;
use App\Services\Theme\Experience\ExperienceStyles;
use App\Services\Theme\Experience\GardenPalette;
use App\Services\Theme\StorefrontThemeRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The look of a theme is typed values and nothing else: every one has a name, a type and a range, the website and the app read the same document, and what is
 * not in it cannot be stored, inherited or drawn.
 */
class TheLookContractTest extends TestCase
{
    private const HOSTILE = [
        'light' => ['primary' => 'red;}body{display:none', 'text' => '#12345', 'glass_tint' => 'url(https://example.test/x)', 'invented' => '#000000'],
        'glass' => ['blur' => 9000, 'opacity' => '50px', 'enabled' => ['yes']],
        'motion' => ['level' => 'extreme', 'speed' => '<script>alert(1)</script>'],
        'components' => ['button' => '" onmouseover="alert(1)'],
        'custom_css' => 'body{display:none}',
    ];

    /** The file the customer app is tested against. Whoever changes the contract writes it again, and the app's own test then says what it has to learn. */
    public function test_the_published_document_is_the_contract(): void
    {
        $document = json_decode((string) file_get_contents(base_path('docs/theme-v2/experience-contract.json')), true);

        $sentToTheApp = ExperienceContract::forTheApp((new ExperienceResolver())->resolve(own: [], channel: ThemeVersion::CHANNEL_APP));

        $this->assertSame(json_decode((string) json_encode(ExperienceContract::document()), true), array_diff_key($document, ['example' => true]));
        $this->assertEquals($sentToTheApp, $document['example']);
        $this->assertSame(['off', 'subtle', 'elegant', 'enhanced'], ExperienceContract::groups()['motion']['level']['options']);
    }

    public function test_the_one_look_is_inside_the_contract_and_readable_in_light_and_in_dark_and_through_its_glass(): void
    {
        $look = (new ExperienceResolver())->resolve(own: []);

        $this->assertSame([], ExperienceContract::refused(ExperienceContract::defaults()));
        $this->assertSame('elegant', $look['motion']['level']);
        $this->assertSame([], (new ExperienceContrast())->failures($look));
        $this->assertSame([], (new ExperienceContrast())->glassIsTooClearIn($look));
    }

    public function test_what_is_not_a_typed_value_is_refused_by_name_and_never_kept(): void
    {
        $this->assertEqualsCanonicalizing(
            ['light.primary', 'light.text', 'light.glass_tint', 'light.invented', 'glass.blur', 'glass.opacity', 'glass.enabled', 'motion.level', 'motion.speed', 'components.button', 'custom_css'],
            ExperienceContract::refused(self::HOSTILE),
        );
        $this->assertSame(['glass' => ['blur' => ExperienceContract::groups()['glass']['blur']['max']]], ExperienceContract::clean(self::HOSTILE), 'a number out of range is brought to its end, the rest is left out');
    }

    /** Whatever a row in the database holds, the style element holds custom properties with plain values. */
    public function test_a_stylesheet_is_written_from_typed_values_only(): void
    {
        $look = (new ExperienceResolver())->resolve(own: self::HOSTILE);
        $css = ExperienceStyles::css($look);

        foreach (['display:none', 'script', 'url(', 'onmouseover', '<', '@import'] as $foreign) {
            $this->assertStringNotContainsString($foreign, $css);
        }
        foreach (ExperienceStyles::attributes($look) as $name => $value) {
            $this->assertMatchesRegularExpression('/^data-lk-[a-z-]+$/', $name);
            $this->assertMatchesRegularExpression('/^[a-z0-9_ -]*$/', $value, $name);
        }
        $this->assertSame([], ExperienceStyles::sectionAttributes(['section_motion' => 'theme', 'image_ratio' => 'theme']));
        $this->assertSame(['data-lk-enter' => 'fade'], ExperienceStyles::sectionAttributes(['section_motion' => 'fade', 'height' => 300]));
    }

    /** @return array<string, array{array<string, mixed>, string}> what a version may say, and the look it is drawn in */
    public static function namesAVersionMayCarry(): array
    {
        return [
            'nothing' => [[], 'signature_glass'],
            'a look nobody knows' => [['preset' => 'something_newer'], 'signature_glass'],
            'an engine nobody knows' => [['engine' => 'something_newer'], 'signature_glass'],
            'one of the looks' => [['engine' => 'signature', 'preset' => 'forest'], 'forest'],
            'Classic from when it was an engine of its own' => [['engine' => 'classic'], 'classic'],
        ];
    }

    #[DataProvider('namesAVersionMayCarry')]
    public function test_every_look_is_drawn_by_the_one_engine_and_a_name_nobody_knows_is_the_default(array $own, string $drawn): void
    {
        $resolver = new ExperienceResolver();
        $chosen = $drawn === 'signature_glass' ? [] : ['preset' => $drawn];

        $this->assertSame(['engine' => 'signature', 'preset' => $drawn], array_intersect_key($resolver->resolve(own: $own), ['engine' => true, 'preset' => true]));
        $this->assertSame($chosen, $resolver->store(input: $own));
        $this->assertSame($chosen, $resolver->accept(input: $own));
    }

    /** @return array<string, array{string}> */
    public static function everyPreset(): array
    {
        return array_map(static fn (string $name): array => [$name], array_combine(array_keys(ExperiencePresets::all()), array_keys(ExperiencePresets::all())));
    }

    #[DataProvider('everyPreset')]
    public function test_every_ready_made_look_is_inside_the_contract_and_readable_in_light_and_in_dark_and_through_its_glass(string $preset): void
    {
        $look = (new ExperienceResolver())->resolve(own: ['preset' => $preset]);

        $this->assertSame([], ExperienceContract::refused(ExperiencePresets::valuesOf($preset)));
        $this->assertSame([], (new ExperienceContrast())->failures($look));
        $this->assertSame([], (new ExperienceContrast())->glassIsTooClearIn($look));
        $this->assertSame([], (new ExperienceContrast())->failures($this->asWorn($look)), 'and as the garden draws it');
        $this->assertSame([], (new ExperienceContrast())->glassIsTooClearIn($this->asWorn($look)));
        $this->assertSame(array_keys((new ExperienceResolver())->resolve(own: [])), array_keys($look), 'an app that knows no name of a look finds every value where it was');
    }

    /** A theme is another theme by how it is put together; the same page in another colour is a palette. */
    public function test_no_two_ready_made_looks_differ_in_colour_alone(): void
    {
        $arrangements = array_map(
            static fn (string $preset): string => (string) json_encode(array_diff_key((new ExperienceResolver())->resolve(own: ['preset' => $preset]), ['preset' => true, 'light' => true, 'dark' => true, 'appearance' => true])),
            array_keys(ExperiencePresets::all()),
        );
        $components = array_map(static fn (string $preset): string => (string) json_encode((new ExperienceResolver())->resolve(own: ['preset' => $preset])['components']), array_keys(ExperiencePresets::all()));

        $this->assertCount(6, array_unique($arrangements));
        $this->assertCount(6, array_unique($components));
    }

    public function test_a_market_with_a_look_of_its_own_leaves_the_choices_made_for_another_one(): void
    {
        $resolver = new ExperienceResolver();
        $shared = ['preset' => 'forest', 'glass' => ['blur' => 9]];

        $this->assertSame(['forest', 9], [$resolver->resolve(own: [], shared: $shared)['preset'], $resolver->resolve(own: [], shared: $shared)['glass']['blur']]);

        $own = $resolver->store(input: ['preset' => 'classic'], shared: $shared);
        $this->assertSame(['preset' => 'classic'], $own);
        $this->assertSame([false, ExperienceContract::defaults()['glass']['blur']], [$resolver->resolve(own: $own, shared: $shared)['glass']['enabled'], $resolver->resolve(own: ['preset' => 'signature_glass'], shared: $shared)['glass']['blur']]);
        $this->assertSame(['preset' => 'signature_glass'], $resolver->store(input: ['preset' => 'signature_glass'], shared: $shared), 'leaving the look of the brand is a choice even where it is for the default one');
    }

    public function test_classic_goes_on_wearing_the_colours_a_version_already_had(): void
    {
        $colours = ['primary' => '#1455AC', 'secondary' => 'red;}', 'accent' => '#F9BD23'];
        $classic = (new ExperienceResolver())->resolve(own: ['preset' => 'classic'], olderColors: $colours);

        $this->assertSame(['#1455AC', '#F9BD23'], [$classic['light']['primary'], $classic['light']['highlight']]);
        $this->assertSame((new ExperienceResolver())->resolve(own: ['preset' => 'classic'])['light']['accent'], $classic['light']['accent'], 'what is not a colour is not worn');
        $this->assertSame((new ExperienceResolver())->resolve(own: []), (new ExperienceResolver())->resolve(own: [], olderColors: $colours));
    }

    public function test_only_what_differs_is_stored_so_a_market_keeps_following_the_brand(): void
    {
        $resolver = new ExperienceResolver();
        $shared = ['light' => ['accent' => '#A07040'], 'glass' => ['blur' => 20]];
        $stored = $resolver->store(input: ['light' => ['accent' => '#a07040', 'highlight' => '#112233'], 'glass' => ['blur' => 20]], shared: $shared);

        $this->assertSame(['light' => ['highlight' => '#112233']], $stored);

        $followed = $resolver->resolve(own: $stored, shared: array_replace_recursive($shared, ['glass' => ['blur' => 8]]));
        $this->assertSame([8, '#A07040', '#112233'], [$followed['glass']['blur'], $followed['light']['accent'], $followed['light']['highlight']]);
    }

    public function test_the_app_may_differ_and_the_website_does_not_notice(): void
    {
        $resolver = new ExperienceResolver();
        $own = $resolver->store(input: ['glass' => ['blur' => 10], 'app' => ['glass' => ['blur' => 4], 'motion' => ['level' => 'subtle']]]);

        $web = $resolver->resolve(own: $own);
        $app = $resolver->resolve(own: $own, channel: ThemeVersion::CHANNEL_APP);

        $this->assertSame([10, 'elegant'], [$web['glass']['blur'], $web['motion']['level']]);
        $this->assertSame([4, 'subtle'], [$app['glass']['blur'], $app['motion']['level']]);
        $this->assertSame($resolver->resolve(own: ['glass' => ['blur' => 10]])['light'], $app['light']);
    }

    public function test_motion_that_is_off_moves_nothing(): void
    {
        $motion = ExperienceContract::defaults()['motion'];

        $this->assertSame(['duration' => 0, 'distance' => 0, 'stagger' => 0, 'delay' => 0], ExperienceMotion::measured(['level' => 'off', 'delay' => 200] + $motion));
        $this->assertLessThan(ExperienceMotion::measured(['level' => 'enhanced'] + $motion)['distance'], ExperienceMotion::measured(['level' => 'subtle'] + $motion)['distance']);
    }

    public function test_a_section_says_only_what_was_chosen_for_it(): void
    {
        $this->assertSame([], ExperienceStyles::sectionAttributes([]));
        $this->assertSame([], ExperienceStyles::sectionAttributes(['section_motion' => 'theme', 'section_glass' => 'theme', 'image_ratio' => 'theme']));
        $this->assertSame(['data-lk-enter' => 'zoom', 'data-lk-ratio' => 'square'], ExperienceStyles::sectionAttributes(['section_motion' => 'zoom', 'image_ratio' => 'square']));
    }

    public function test_the_studio_language_is_worn_by_one_previewed_page_and_by_nobody_else(): void
    {
        Cache::put(CACHE_BUSINESS_SETTINGS_TABLE, collect([(new BusinessSetting())->forceFill(['type' => 'language', 'value' => json_encode([['code' => 'en', 'direction' => 'ltr'], ['code' => 'sa', 'direction' => 'rtl']])])]));
        $seen = [];
        $page = function (bool $previewing) use (&$seen): array {
            $renderer = $this->createMock(StorefrontThemeRenderer::class);
            $renderer->method('isPreviewing')->willReturn($previewing);
            $request = Request::create('/', 'GET', [PreviewThemeInLanguage::QUERY_KEY => 'sa']);
            $request->setLaravelSession(session()->driver());
            $request->session()->put(['local' => 'en', 'direction' => 'ltr']);
            (new PreviewThemeInLanguage($renderer))->handle($request, function (Request $request) use (&$seen): Response {
                $seen[] = $request->session()->get('direction');

                return new Response();
            });

            return $request->session()->only(['local', 'direction']);
        };

        $this->assertSame(['local' => 'en', 'direction' => 'ltr'], $page(false));
        $this->assertSame(['local' => 'en', 'direction' => 'ltr'], $page(true));
        $this->assertSame(['ltr', 'rtl'], $seen);
    }

    /** A control that moves nothing is worse than none, so every name a look is written with has to be read by what draws the pages. */
    public function test_everything_a_look_says_is_read_by_what_draws_the_pages(): void
    {
        $styles = $this->everyBuilt(files: 'css/signature.css', areas: 'css/areas/*.css');
        $script = $this->everyBuilt(files: 'js/signature.js', areas: 'js/areas/*.js');
        $groups = ExperienceContract::groups();
        $isStyled = static fn (string $attribute, string $value, string $how = '='): bool => preg_match("/\\[{$attribute}{$how}\"?{$value}\"?\\]/", $styles) === 1;
        preg_match_all('/(--lk-[a-z0-9-]+):/', ExperienceStyles::css((new ExperienceResolver())->resolve(own: [])), $written);

        // The tint reaches the panes mixed into --lk-glass, and one arrangement of each part is the one drawn without a rule of its own.
        $unread = array_filter(array_diff(array_unique($written[1]), ['--lk-glass-tint']), static fn (string $name): bool => preg_match("/var\\({$name}[,)]/", $styles . $script) !== 1);
        foreach ($groups['components'] as $component => $field) {
            $attribute = 'data-lk-' . str_replace('_', '-', $component);
            $plain = array_filter($field['options'], static fn (string $variant): bool => !$isStyled($attribute, $variant));
            array_push($unread, ...(count($plain) > 1 ? [$attribute] : []));
        }
        foreach (array_keys(array_filter($groups['glass'], static fn (array $field): bool => in_array('glass', $field['options'] ?? [], true))) as $pane) {
            array_push($unread, ...($isStyled('data-lk-glass', $pane, '~=') ? [] : ["glass.{$pane}"]));
        }
        foreach (array_keys(array_filter($groups['motion'], static fn (array $field): bool => $field['type'] === 'boolean')) as $movement) {
            $isScripted = preg_match("/(can|moves\\.has)\\(\"{$movement}\"\\)/", $script) === 1;
            array_push($unread, ...($isScripted || $isStyled('data-lk-moves', $movement, '~=') ? [] : ["motion.{$movement}"]));
        }

        $this->assertSame([], array_values($unread));
    }

    public function test_what_the_browser_receives_is_what_the_sources_say(): void
    {
        foreach (['js/signature.js', 'js/studio.js', 'js/builder.js', 'js/media.js', 'js/workshop.js', 'js/playground.js', 'css/studio.css', 'css/builder.css'] as $file) {
            $this->assertFileEquals(resource_path('assets/lavkoo/' . basename($file)), public_path("assets/lavkoo/{$file}"), "run: scripts/build-look.sh ({$file})");
        }
    }

    /** The look with graded buttons filled "Buy now" with the colour its words are written in, because the rule of the outlined buttons comes with `!important` and names it too. */
    public function test_a_button_that_is_drawn_as_an_outline_is_not_filled_behind_its_words(): void
    {
        preg_match('/^body\.lk\[data-lk-button="gradient"\] :is\((.*?)\) \{ background/m', (string) file_get_contents(resource_path('assets/lavkoo/_parts.scss')), $graded);

        $this->assertSame(['.btn--primary', '.btn-primary', '.ml-btn'], array_map(trim(...), explode(',', $graded[1])));
    }

    /** The closed menu of the departments lay unseen over the page, and a press on "Apply" of a coupon opened a department: an inner list that calls itself visible is so inside a hidden one. */
    public function test_what_stands_inside_the_closed_menu_of_the_departments_is_closed_with_it(): void
    {
        preg_match('/body\.lk \.category-menu-wrap \.mega_menu \{[^}]*?visibility: (\w+)/', (string) file_get_contents(resource_path('assets/lavkoo/_shell.scss')), $list);

        $this->assertSame('inherit', $list[1]);
    }

    /** The look with the colours a page is really drawn in: where a look says nothing of its own, the garden's. */
    private function asWorn(array $look): array
    {
        foreach ([GardenPalette::DAY, GardenPalette::NIGHT] as $light) {
            $look[$light] = (new GardenPalette($look[$light], $light))->worn();
        }

        return $look;
    }

    /** What a browser may receive of the look: the sheet and script of every page, and those of the single families. */
    private function everyBuilt(string $files, string $areas): string
    {
        return implode("\n", array_map('file_get_contents', [public_path("assets/lavkoo/{$files}"), ...glob(public_path("assets/lavkoo/{$areas}"))]));
    }
}
