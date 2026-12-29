<?php

namespace Tests\Unit\Theme;

use App\Services\Theme\ComponentCapabilityRegistry;
use App\Services\Theme\Components\CommonFields;
use App\Services\Theme\Components\ComponentLibrary;
use App\Services\Theme\SectionReadiness;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\ShopScreens;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A component is its definition and its view. Whoever adds one learns here what is still missing, in every language, before a merchant sees it.
 */
class EveryComponentIsCompleteTest extends TestCase
{
    private const ZONES = ['home', 'header', 'footer', 'screen'];

    private const HAS_DATA = [
        'number' => ['min', 'max'], 'select' => ['options'], 'source' => ['options'],
    ];

    /** @return array<string, array{0: string}> */
    public static function everyComponent(): array
    {
        $types = array_keys(ComponentLibrary::sections());

        return array_combine($types, array_map(static fn (string $type): array => [$type], $types));
    }

    #[DataProvider('everyComponent')]
    public function test_it_says_everything_the_library_shows(string $type): void
    {
        $definition = ComponentLibrary::sections()[$type];

        $this->assertMatchesRegularExpression('/^[a-z]+(_[a-z]+)*$/', $type);
        $this->assertArrayHasKey($definition['category'], SectionRegistry::CATEGORIES);
        $this->assertContains($definition['performance'], ComponentLibrary::PERFORMANCE);
        $this->assertSame([], array_diff($definition['accessibility'], ComponentLibrary::ACCESSIBILITY));
        $this->assertNotSame([], $definition['pages']);
        $this->assertSame([], array_diff($definition['pages'], self::ZONES));
        $this->assertNotEmpty($definition['hint'] ?? '', 'the library explains it in one sentence');
        $this->assertSame([], array_diff($definition['blocks'] ?? [], array_keys(ComponentLibrary::blocks())), 'it accepts a card nobody defined');
    }

    #[DataProvider('everyComponent')]
    public function test_the_website_can_draw_it(string $type): void
    {
        foreach (ComponentLibrary::sections()[$type]['pages'] as $zone) {
            $this->assertTrue(match ($zone) {
                'home', 'screen' => ComponentLibrary::draws(type: $type),
                default => str_contains((string) file_get_contents(resource_path("views/theme-sections/{$zone}.blade.php")), "'{$type}'"),
            }, "there is no view for it in the {$zone}");
        }
    }

    #[DataProvider('everyComponent')]
    public function test_the_app_draws_it_or_the_studio_says_why_not(string $type): void
    {
        $app = ComponentLibrary::sections()[$type]['app'];

        is_array($app)
            ? $this->assertTrue($app['version'] >= 1 && $app['engine'] >= 1)
            : $this->assertSame($app, app(ComponentCapabilityRegistry::class)->exclusionReason($type));
    }

    #[DataProvider('everyComponent')]
    public function test_what_it_starts_with_is_valid_and_what_is_not_valid_never_stays(string $type): void
    {
        $registry = app(SectionRegistry::class);
        $defaults = $registry->normalizeSettings($type, []);
        $this->assertSame($defaults, $registry->normalizeSettings($type, $defaults), 'its own defaults are not valid settings');

        $hostile = $registry->normalizeSettings($type, array_fill_keys(array_keys($registry->schemaFor($type)), '<script>alert(1)</script>javascript:'));
        foreach ($registry->schemaFor($type) as $key => $field) {
            match ($field['type']) {
                'text', 'textarea' => $this->assertIsString($hostile[$key]),
                'richtext' => $this->assertStringNotContainsString('<script', $hostile[$key]),
                default => $this->assertEquals($field['default'] ?? null, $hostile[$key] === '' ? null : $hostile[$key], "{$key} kept a value it does not allow"),
            };
        }

        app(SectionReadiness::class)->willRender($type, $defaults, [], []);
    }

    #[DataProvider('everyComponent')]
    public function test_every_setting_is_typed_and_bounded(string $type): void
    {
        foreach (app(SectionRegistry::class)->schemaFor($type) as $key => $field) {
            $this->assertBounded(key: $key, field: $field);
        }
        foreach (ComponentLibrary::sections()[$type]['blocks'] ?? [] as $block) {
            foreach (ComponentLibrary::blocks()[$block]['schema'] as $key => $field) {
                $this->assertBounded(key: "{$block}.{$key}", field: $field);
            }
        }
    }

    /** @return array<string, array{0: string}> */
    public static function everyLanguage(): array
    {
        return EveryWordOfTheThemeStudioHasATextTest::everyLanguage();
    }

    #[DataProvider('everyLanguage')]
    public function test_every_word_of_the_library_has_a_text(string $language): void
    {
        $texts = (include base_path("resources/lang/{$language}/messages.php")) + (include base_path("resources/lang/{$language}/new-messages.php"));
        $arabic = in_array($language, ['ae', 'ks', 'sa'], true);

        $this->assertSame([], array_values(array_filter(
            self::everyWord(),
            static fn (string $key): bool => trim((string) ($texts[$key] ?? '')) === '' || ($arabic && preg_match('/\p{Arabic}/u', $texts[$key]) !== 1 && preg_match('/^(TikTok|YouTube|FAQ)$/i', $texts[$key]) !== 1),
        )), "these are not written in {$language}");
    }

    /** @return list<string> */
    private static function everyWord(): array
    {
        $words = [...array_values(SectionRegistry::CATEGORIES)];

        foreach (ComponentLibrary::ACCESSIBILITY as $note) {
            $words[] = "component_{$note}";
        }
        foreach (ComponentLibrary::PERFORMANCE as $level) {
            $words[] = "component_{$level}";
        }

        $registry = app(SectionRegistry::class);
        foreach (ComponentLibrary::sections() as $type => $definition) {
            $words = [...$words, $definition['label'], $definition['hint'], ...array_values($definition['block_labels'] ?? []), ...(is_string($definition['app']) ? [$definition['app']] : []), ...array_values($definition['website_only'] ?? []), ...self::wordsOf($registry->schemaFor($type))];
        }
        foreach (ComponentLibrary::blocks() as $definition) {
            $words = [...$words, $definition['label'], ...array_values($definition['website_only'] ?? []), ...self::wordsOf($definition['schema'])];
        }

        return array_values(array_unique($words));
    }

    public function test_a_setting_the_app_does_not_follow_says_so_where_it_is_set(): void
    {
        $registry = app(SectionRegistry::class);
        $told = 0;
        foreach (ComponentLibrary::sections() as $type => $definition) {
            $reasons = $definition['website_only'] ?? [];
            // The page itself is offered other settings on every screen, so it is asked for on each of them.
            $offered = $type === ShopScreens::THE_PAGE
                ? array_merge(...array_map(static fn (string $page): array => $registry->editableSchemaFor(type: $type, page: $page), ShopScreens::slugs()))
                : $registry->editableSchemaFor(type: $type);
            $this->assertSame([], array_diff_key($reasons, $offered), "{$type} explains a setting nobody is offered");
            $this->assertEquals($reasons, array_filter(array_map(static fn (array $field): ?string => $field['website_only'] ?? null, $offered)), $type);
            $this->assertTrue($reasons === [] || is_array($definition['app']), "{$type} is not sent to the app at all");
            $told += count($reasons);
        }
        $this->assertGreaterThan(15, $told);
    }

    public function test_a_component_of_a_single_part_offers_no_order_of_arrival_and_empty_space_no_movement(): void
    {
        $registry = app(SectionRegistry::class);
        foreach (['custom_html', 'divider', 'newsletter', 'section_heading', 'spacer'] as $type) {
            $this->assertArrayNotHasKey(key: 'motion_stagger', array: $registry->editableSchemaFor(type: $type), message: $type);
        }
        $this->assertSame([], array_filter($registry->editableSchemaFor(type: 'spacer'), static fn (array $field): bool => $field['group'] === CommonFields::MOTION));
    }

    /** What a kind has no heading or no picture for is not asked, and is kept where it was set before. */
    public function test_only_what_a_component_has_is_asked_about_it(): void
    {
        $registry = app(SectionRegistry::class);
        $asks = static fn (string $setting): array => array_values(array_filter(array_keys($registry->types()), static fn (string $type): bool => isset($registry->editableSchemaFor(type: $type)[$setting])));

        $this->assertSame([], array_intersect(['usp_strip', 'promotional_banner', 'rich_text', 'custom_html', 'button_group', 'divider', 'spacer'], $asks('heading_style')));
        $this->assertSame([], array_intersect(['hero_banner', 'countdown', 'faq', 'newsletter', 'usp_strip', 'divider', 'bundle'], $asks('image_ratio')));
        $this->assertSame([], array_diff(['newsletter', 'product_slider', 'faq', 'section_heading'], $asks('heading_style')));
        $this->assertSame([], array_diff(['product_slider', 'promotional_banner', 'category_grid', 'blog_posts', 'vendor_slider', 'image_gallery', 'routine'], $asks('image_ratio')));
        foreach (['usp_strip', 'hero_banner', 'spacer'] as $type) {
            $kept = $registry->normalizeSettings($type, ['heading_style' => 'compact', 'image_ratio' => 'tall']);
            $this->assertSame(['compact', 'tall'], [$kept['heading_style'], $kept['image_ratio']], $type);
        }
    }

    public function test_a_number_somebody_sets_is_brought_inside_its_bounds_and_one_that_was_there_before_is_left(): void
    {
        $registry = app(SectionRegistry::class);
        $schema = $registry->schemaFor('spacer');

        $this->assertSame(400, $registry->withinBounds(schema: $schema, settings: ['height' => 9000])['height']);
        $this->assertSame(0, $registry->withinBounds(schema: $schema, settings: ['height' => -5])['height']);
        $this->assertSame(400, $registry->withinBounds(schema: $schema, settings: ['height' => 40, 'height_mobile' => 9000])['height_mobile']);
        $this->assertSame(900, $registry->withinBounds(schema: $schema, settings: ['height' => 900], before: ['height' => 900])['height']);
        $this->assertSame(900, $registry->normalizeSettings('spacer', ['height' => 900])['height'], 'what a published page stores is drawn as it was');
    }

    /** @return list<string> */
    private static function wordsOf(array $schema): array
    {
        $words = [];
        foreach ($schema as $field) {
            $words = [...$words, $field['label'], ...(isset($field['hint']) ? [$field['hint']] : []), ...array_map(static fn (string $option): string => str_contains($option, ' ') ? str_replace(' ', '_', $option) : ($field['type'] === 'markets' ? "market_{$option}" : "look_option_{$option}"), $field['options'] ?? [])];
        }

        return $words;
    }

    private function assertBounded(string $key, array $field): void
    {
        $this->assertContains($field['type'], SectionRegistry::FIELD_TYPES, $key);
        $this->assertNotEmpty($field['label'], $key);

        foreach (self::HAS_DATA[$field['type']] ?? [] as $needs) {
            $this->assertArrayHasKey($needs, $field, "{$key} has no {$needs}");
        }
        if ($field['type'] === 'number' && $field['default'] !== null) {
            $this->assertTrue($field['default'] >= $field['min'] && $field['default'] <= $field['max'], "{$key} starts outside its own bounds");
        }
        if (isset($field['options']) && $field['type'] !== 'markets') {
            $this->assertContains($field['default'], $field['options'], "{$key} starts with an option it does not offer");
        }
    }
}
