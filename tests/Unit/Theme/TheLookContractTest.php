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

        $sentToTheApp = ExperienceContract::forTheApp((new ExperienceResolver())->resolve(own: ['engine' => 'signature'], channel: ThemeVersion::CHANNEL_APP));

        $this->assertSame(json_decode((string) json_encode(ExperienceContract::document()), true), array_diff_key($document, ['example' => true]));
        $this->assertEquals($sentToTheApp, $document['example']);
        $this->assertSame(['off', 'subtle', 'elegant', 'enhanced'], ExperienceContract::groups()['motion']['level']['options']);
    }

    public function test_every_default_and_every_preset_is_inside_the_contract(): void
    {
        $this->assertSame([], ExperienceContract::refused(ExperienceContract::defaults()));
        $this->assertSame(['signature_glass', 'pure_ivory', 'forest', 'soft_beauty', 'celebration'], array_keys(ExperiencePresets::all()));
        $this->assertSame('elegant', ExperienceContract::defaults()['motion']['level']);

        foreach (ExperiencePresets::all() as $name => $preset) {
            $this->assertSame([], ExperienceContract::refused($preset['values']), $name);
        }
    }

    /** @return array<string, array{string}> */
    public static function presets(): array
    {
        return array_combine($names = ['signature_glass', 'pure_ivory', 'forest', 'soft_beauty', 'celebration'], array_map(static fn (string $name): array => [$name], $names));
    }

    #[DataProvider('presets')]
    public function test_a_preset_is_readable_in_light_and_in_dark_and_through_its_glass(string $preset): void
    {
        $look = (new ExperienceResolver())->resolve(own: ['engine' => 'signature', 'preset' => $preset]);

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
        $look = (new ExperienceResolver())->resolve(own: ['engine' => 'signature'] + self::HOSTILE);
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

    public function test_a_version_without_the_engine_or_with_the_classic_one_has_no_look(): void
    {
        $resolver = new ExperienceResolver();
        $settings = ['colors' => ['primary' => '#0f766e'], 'layout' => ['border_radius' => 12]];

        $this->assertNull($resolver->resolve(own: []));
        $this->assertNull($resolver->resolve(own: ['engine' => 'classic'], shared: ['engine' => 'signature']), 'a market may stay on Classic under a global brand that moved');
        $this->assertNull($resolver->resolve(own: ['engine' => 'something_newer']));
        $this->assertSame($settings, $resolver->layOver(settings: $settings, experience: null));
    }

    public function test_only_what_differs_is_stored_so_a_market_keeps_following_the_brand(): void
    {
        $resolver = new ExperienceResolver();
        $shared = ['engine' => 'signature', 'preset' => 'signature_glass', 'light' => ['accent' => '#A07040'], 'glass' => ['blur' => 20]];
        $stored = $resolver->store(input: ['light' => ['accent' => '#a07040', 'highlight' => '#112233'], 'glass' => ['blur' => 20]], shared: $shared);

        $this->assertSame(['light' => ['highlight' => '#112233']], $stored);

        $followed = $resolver->resolve(own: $stored, shared: array_replace_recursive($shared, ['glass' => ['blur' => 8]]));
        $this->assertSame([8, '#A07040', '#112233'], [$followed['glass']['blur'], $followed['light']['accent'], $followed['light']['highlight']]);
    }

    public function test_a_market_with_a_preset_of_its_own_does_not_wear_the_colours_chosen_for_the_brands(): void
    {
        $look = (new ExperienceResolver())->resolve(own: ['preset' => 'forest'], shared: ['engine' => 'signature', 'preset' => 'signature_glass', 'light' => ['primary' => '#101010']]);

        $this->assertSame('forest', $look['preset']);
        $this->assertNotSame('#101010', $look['light']['primary']);
    }

    public function test_the_app_may_differ_and_the_website_does_not_notice(): void
    {
        $resolver = new ExperienceResolver();
        $own = $resolver->store(input: ['engine' => 'signature', 'glass' => ['blur' => 10], 'app' => ['glass' => ['blur' => 4], 'motion' => ['level' => 'subtle']]]);

        $web = $resolver->resolve(own: $own);
        $app = $resolver->resolve(own: $own, channel: ThemeVersion::CHANNEL_APP);

        $this->assertSame([10, 'elegant'], [$web['glass']['blur'], $web['motion']['level']]);
        $this->assertSame([4, 'subtle'], [$app['glass']['blur'], $app['motion']['level']]);
        $this->assertSame($resolver->resolve(own: ['engine' => 'signature', 'glass' => ['blur' => 10]])['light'], $app['light']);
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

    public function test_what_the_browser_receives_is_what_the_sources_say(): void
    {
        foreach (['js/signature.js', 'js/studio.js', 'css/studio.css'] as $file) {
            $this->assertFileEquals(resource_path('assets/lavkoo/' . basename($file)), public_path("assets/lavkoo/{$file}"), "run: scripts/build-look.sh ({$file})");
        }
    }
}
