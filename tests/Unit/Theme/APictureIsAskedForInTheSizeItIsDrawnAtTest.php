<?php

namespace Tests\Unit\Theme;

use App\Services\Media\MediaSpecification;
use App\Services\Media\MediaSpecifications;
use App\Services\Theme\Components\ComponentLibrary;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Studio\ComponentPicture;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Theme Studio asks for a picture in the size the component draws it at, with the settings it has now. */
class APictureIsAskedForInTheSizeItIsDrawnAtTest extends TestCase
{
    private ComponentPicture $pictures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pictures = app(ComponentPicture::class);
    }

    public function test_a_hero_follows_its_height_and_its_style(): void
    {
        $shape = fn (array $settings, string $screen = ComponentPicture::DESKTOP): float => $this->shape($this->pictures->of(type: 'hero_banner', section: $settings, screen: $screen, blockType: 'slide', block: []));

        $this->assertEqualsWithDelta(1200 / 420, $shape([]), 0.02);
        $this->assertEqualsWithDelta(1200 / 600, $shape(['height' => 600]), 0.02);
        $this->assertEqualsWithDelta(1440 / 600, $shape(['height' => 600, 'width' => 'full']), 0.02);
        $this->assertEqualsWithDelta(600 / 600, $shape(['height' => 600, 'hero_style' => 'split']), 0.02);
        $this->assertEqualsWithDelta(390 / 300, $shape(['height' => 600, 'height_mobile' => 300], ComponentPicture::PHONE), 0.02);
        $this->assertEqualsWithDelta(390 / 200, $shape(['height' => 600, 'height_app' => 200], ComponentPicture::APP), 0.02);
        $this->assertEqualsWithDelta(1 / 0.71, $shape(['height' => 600], ComponentPicture::APP), 0.02);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: ?float}> */
    public static function shapesOfAPromotion(): array
    {
        return [
            'as it starts' => [[], 16 / 9],
            'square' => [['ratio' => 'square'], 1.0],
            'portrait' => [['ratio' => 'portrait'], 3 / 4],
            'its own shape' => [['ratio' => 'auto'], null],
            'a row that is swiped has a height and no ratio' => [['style' => 'swipe', 'ratio' => 'square', 'height' => 190], 380 / 190],
        ];
    }

    #[DataProvider('shapesOfAPromotion')]
    public function test_a_promotion_follows_the_ratio_that_was_chosen(array $settings, ?float $shape): void
    {
        $asked = $this->pictures->of(type: 'promotional_banner', section: $settings, blockType: 'banner', block: []);

        $this->assertSame($shape === null, $asked->freeShape);
        $shape === null ? $this->assertNull($asked->ratio()) : $this->assertEqualsWithDelta($shape, $this->shape($asked), 0.02);
    }

    public function test_a_campaign_a_story_and_a_column_are_asked_for_in_the_shape_each_screen_draws(): void
    {
        $shape = fn (string $type, array $settings, string $screen = ComponentPicture::DESKTOP, ?string $block = null): float
            => $this->shape($this->pictures->of(type: $type, section: $settings, screen: $screen, blockType: $block, block: []));

        $this->assertEqualsWithDelta(1920 / 1080, $shape('campaign_takeover', []), 0.02);
        $this->assertEqualsWithDelta(1080 / 1920, $shape('campaign_takeover', [], ComponentPicture::PHONE), 0.02);
        $this->assertEqualsWithDelta(1080 / 1920, $shape('campaign_takeover', [], ComponentPicture::APP), 0.02);
        $this->assertEqualsWithDelta(600 / 520, $shape('editorial_collection', []), 0.02);
        $this->assertEqualsWithDelta(1200 / 560, $shape('editorial_collection', ['layout' => 'over']), 0.02);
        $this->assertEqualsWithDelta(390 / 440, $shape('editorial_collection', ['layout' => 'over'], ComponentPicture::PHONE), 0.02);
        $this->assertEqualsWithDelta(390 / 400, $shape('editorial_collection', ['layout' => 'wide'], ComponentPicture::PHONE), 0.02);
        $this->assertEqualsWithDelta(3 / 2, $shape('content_columns', ['style' => 'card'], block: 'column'), 0.02);
        $this->assertEqualsWithDelta(1.0, $shape('content_columns', [], block: 'column'), 0.02);
    }

    public function test_more_columns_ask_for_a_smaller_picture(): void
    {
        $width = fn (int $columns): int => $this->pictures->of(type: 'image_gallery', section: ['columns' => $columns], blockType: 'picture', block: [])->leastWidth;

        $this->assertSame(1200, $width(1));
        $this->assertSame(590, $width(2));
        $this->assertSame(285, $width(4));
    }

    public function test_a_gallery_takes_the_shape_of_its_section_or_of_the_look(): void
    {
        $shape = fn (array $settings, array $look = []): float => $this->shape($this->pictures->of(type: 'image_gallery', section: $settings, blockType: 'picture', block: [], look: $look));

        $this->assertEqualsWithDelta(1.0, $shape([]), 0.02);
        $this->assertEqualsWithDelta(4 / 5, $shape(['image_ratio' => 'portrait']), 0.02);
        $this->assertEqualsWithDelta(3 / 4, $shape([], ['image_ratio' => 'tall']), 0.02);
        $this->assertTrue($this->pictures->of(type: 'image_gallery', section: ['style' => 'masonry'], blockType: 'picture', block: [])->freeShape);
    }

    public function test_a_tile_of_the_mosaic_follows_its_own_span(): void
    {
        $asked = fn (string $span, string $screen = ComponentPicture::DESKTOP): MediaSpecification => $this->pictures->of(type: 'banner_mosaic', section: ['height' => 240, 'gap' => 16], screen: $screen, blockType: 'mosaic_tile', block: ['span' => $span]);

        $this->assertEqualsWithDelta(288 / 240, $this->shape($asked('small')), 0.02);
        $this->assertEqualsWithDelta(592 / 240, $this->shape($asked('wide')), 0.02);
        $this->assertEqualsWithDelta(288 / 496, $this->shape($asked('tall')), 0.02);
        $this->assertEqualsWithDelta(1200 / 240, $this->shape($asked('strip')), 0.02);
        $this->assertEqualsWithDelta(187 / 240, $this->shape($asked('small', ComponentPicture::PHONE)), 0.02);
    }

    public function test_the_safe_part_is_told_while_one_picture_serves_the_phone_too(): void
    {
        $safe = fn (array $slide): ?array => $this->pictures->of(type: 'hero_banner', section: ['height' => 420], blockType: 'slide', block: $slide)->safe;

        $this->assertSame([32, 100], $safe([]));
        $this->assertNull($safe(['image_mobile' => '/storage/theme-assets/1/x.webp']));
        $this->assertNull($safe(['image_fit' => 'contain']));
        $this->assertNull($this->pictures->of(type: 'hero_banner', section: ['height' => 420], screen: ComponentPicture::APP, blockType: 'slide', block: [])->safe);
    }

    public function test_the_nearest_word_of_a_definition_wins_and_none_is_needed(): void
    {
        $registry = $this->createStub(SectionRegistry::class);
        $registry->method('types')->willReturn(['new_part' => ['picture' => 'half'], 'silent_part' => [], 'bare_part' => []]);
        $registry->method('blockTypes')->willReturn([
            'plain' => ['schema' => ['image' => ['type' => 'image']]],
            'own' => ['picture' => ['size' => [900, 300], 'least' => [450, 150]], 'schema' => ['image' => ['type' => 'image'], 'icon' => ['type' => 'image', 'picture' => ['size' => [64, 64], 'fit' => 'contain']]]],
        ]);
        $registry->method('schemaFor')->willReturnCallback(static fn (string $type): array => $type === 'bare_part' ? [] : [
            'columns' => ['type' => 'number', 'default' => 2], 'ratio' => ['type' => 'select', 'default' => '21:9'], 'gap' => ['type' => 'number', 'default' => 20],
        ]);
        $pictures = new ComponentPicture(registry: $registry, specifications: app(MediaSpecifications::class));

        $this->assertSame(600, $pictures->of(type: 'new_part', section: [], blockType: 'plain')->leastWidth);
        $this->assertSame('900 × 300', $pictures->of(type: 'new_part', section: [], blockType: 'own')->size());
        $this->assertSame(['64 × 64', 'contain'], [($icon = $pictures->of(type: 'new_part', section: [], field: 'icon', blockType: 'own'))->size(), $icon->fit]);
        $silent = $pictures->of(type: 'silent_part', section: [], blockType: 'plain');
        $this->assertSame(590, $silent->leastWidth);
        $this->assertEqualsWithDelta(21 / 9, $this->shape($silent), 0.02);
        $this->assertSame('1920 × 1080', $pictures->of(type: 'bare_part', section: [], blockType: 'plain')->size());
    }

    public function test_every_picture_field_of_every_component_is_guided_for_every_screen(): void
    {
        $asked = 0;
        foreach (ComponentLibrary::sections() as $type => $definition) {
            foreach ([null, ...($definition['blocks'] ?? [])] as $blockType) {
                foreach ($this->pictures->ofForm(type: $type, section: [], blockType: $blockType, block: $blockType === null ? null : []) as $name => $specification) {
                    $this->assertGreaterThanOrEqual($specification->leastWidth, $specification->width, "{$type} {$blockType} {$name}");
                    $this->assertLessThanOrEqual(1920, $specification->width, "{$type} {$blockType} {$name}");
                    $asked++;
                }
            }
        }

        $this->assertGreaterThan(40, $asked);
    }

    public function test_the_layouts_a_definition_names_are_known(): void
    {
        $cases = [];
        $read = static function (mixed $said) use (&$cases): void {
            foreach (is_array($said) && array_is_list($said) ? $said : [$said] as $case) {
                $cases[] = is_string($case) ? ['as' => $case] : $case;
            }
        };
        foreach ([...ComponentLibrary::sections(), ...ComponentLibrary::blocks()] as $definition) {
            isset($definition['picture']) && $read($definition['picture']);
            array_walk($definition['schema'], static fn (array $field) => isset($field['picture']) && $read($field['picture']));
        }

        $this->assertGreaterThan(10, count($cases));
        foreach ($cases as $case) {
            $this->assertTrue(isset($case['size']) || in_array($case['as'] ?? null, ComponentPicture::LAYOUTS, true), json_encode($case));
        }
    }

    private function shape(MediaSpecification $asked): float
    {
        return $asked->width / $asked->height;
    }
}
