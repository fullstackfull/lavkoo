<?php

namespace App\Services\Theme\Experience;

/**
 * The looks a theme can wear. All of them are one engine: each is a set of values of {@see ExperienceContract} and holds only what it changes from its defaults,
 * which are LAVKOO Signature Glass. A surface receives the resolved values, so an app that has never heard of a name here draws it all the same.
 *
 * Choosing one writes its name on a draft. It publishes nothing.
 */
final class ExperiencePresets
{
    public const CLASSIC = 'classic';

    /** @return array<string, array{label: string, hint: string, values: array<string, array<string, mixed>>}> */
    public static function all(): array
    {
        return [
            'signature_glass' => [
                'label' => 'lavkoo_signature_glass',
                'hint' => 'clear_illuminated_glass_over_warm_ivory_and_deep_green',
                'values' => [],
            ],
            'pure_ivory' => [
                'label' => 'lavkoo_pure_ivory',
                'hint' => 'quiet_ivory_surfaces_wide_margins_and_almost_no_glass',
                'values' => [
                    'light' => ['background' => '#FBF9F2', 'surface' => '#FFFFFF', 'surface_alt' => '#F7F4EA', 'border' => '#E6E1D2'],
                    'typography' => ['heading_weight' => '500', 'line_height' => 175],
                    'layout' => ['container_width' => 1200, 'section_spacing' => 104, 'section_spacing_mobile' => 56, 'grid_gap' => 28, 'image_ratio' => 'portrait'],
                    'shape' => ['shadow' => 8, 'gradient' => 0, 'radius_card' => 6, 'radius_button' => 6, 'radius_input' => 6],
                    'glass' => ['opacity' => 90, 'blur' => 8, 'reflection' => 20, 'border_opacity' => 35, 'shadow' => 10, 'radius' => 10, 'hero' => 'solid', 'max_live_layers' => 2],
                    'motion' => ['level' => 'subtle', 'easing' => 'standard'],
                    'components' => ['header' => 'centered', 'hero' => 'editorial', 'product_card' => 'minimal', 'category' => 'pills', 'banner' => 'edge', 'footer' => 'light', 'button' => 'outline', 'badge' => 'soft', 'mobile_nav' => 'docked', 'gallery' => 'dots', 'loading' => 'pulse'],
                ],
            ],
            'forest' => [
                'label' => 'lavkoo_forest',
                'hint' => 'deep_green_scenes_with_ivory_type',
                'values' => [
                    'appearance' => ['color_mode' => 'dark'],
                    'typography' => ['heading_weight' => '800'],
                    'layout' => ['container_width' => 1360, 'section_spacing' => 88, 'hero_height_mobile' => 68, 'image_ratio' => 'tall'],
                    'shape' => ['radius_card' => 16, 'shadow' => 55, 'gradient' => 70],
                    'glass' => ['opacity' => 58, 'blur' => 16, 'reflection' => 45, 'radius' => 20],
                    'motion' => ['distance' => 32, 'duration' => 520, 'easing' => 'emphasized'],
                    'components' => ['hero' => 'immersive', 'product_card' => 'framed', 'category' => 'circles', 'banner' => 'edge'],
                ],
            ],
            'soft_beauty' => [
                'label' => 'lavkoo_soft_beauty',
                'hint' => 'sage_and_dusty_rose_with_rounder_shapes',
                'values' => [
                    'light' => [
                        'primary' => '#1E5B4C', 'on_primary' => '#FFFDF7', 'accent' => '#D9A3AD', 'on_accent' => '#0B2E22', 'background' => '#FAF5F1', 'surface' => '#FFFDFB',
                        'surface_alt' => '#F1E4E2', 'border' => '#E8D9D6', 'glass_tint' => '#FBEFF0',
                    ],
                    'layout' => ['container_width' => 1240, 'grid_gap' => 24, 'columns_mobile' => 2, 'image_ratio' => 'portrait'],
                    'shape' => ['radius_card' => 32, 'shadow' => 30],
                    'glass' => ['radius' => 36, 'blur' => 18],
                    'components' => ['category' => 'circles', 'badge' => 'soft', 'button' => 'gradient', 'footer' => 'light', 'gallery' => 'dots'],
                ],
            ],
            'celebration' => [
                'label' => 'lavkoo_celebration',
                'hint' => 'champagne_light_for_ramadan_eid_national_and_shopping_days',
                'values' => [
                    'light' => ['background' => '#FBF5EA', 'surface_alt' => '#F1E3CD', 'border' => '#E4D2B6', 'glass_tint' => '#FFF6E6'],
                    'typography' => ['scale' => 104, 'heading_weight' => '800'],
                    'layout' => ['section_spacing' => 60, 'hero_height_mobile' => 60, 'columns_desktop' => 5],
                    'shape' => ['gradient' => 80, 'radius_card' => 20],
                    'glass' => ['reflection' => 90, 'border_opacity' => 80],
                    'motion' => ['level' => 'enhanced', 'celebration' => true],
                    'components' => ['hero' => 'immersive', 'button' => 'gradient', 'badge' => 'corner', 'product_card' => 'framed'],
                ],
            ],
            self::CLASSIC => [
                'label' => 'lavkoo_classic',
                'hint' => 'the_earlier_flat_storefront_white_pages_square_corners_and_no_glass',
                'values' => [
                    'appearance' => ['allow_toggle' => false],
                    'light' => ['background' => '#FFFFFF', 'surface' => '#FFFFFF', 'surface_alt' => '#F5F6F5', 'border' => '#E3E6E4', 'text' => '#1B2A23', 'muted_text' => '#5A675F', 'glass_tint' => '#FFFFFF'],
                    'typography' => ['line_height' => 160, 'heading_weight' => '700'],
                    'layout' => ['container_width' => 1200, 'section_spacing' => 40, 'section_spacing_mobile' => 24, 'grid_gap' => 16, 'columns_desktop' => 5, 'hero_height_mobile' => 40],
                    'shape' => ['radius_card' => 8, 'radius_button' => 6, 'radius_input' => 6, 'shadow' => 14, 'gradient' => 0],
                    'glass' => ['enabled' => false, 'header' => 'solid', 'mobile_nav' => 'solid', 'hero' => 'solid', 'buy_bar' => 'solid', 'radius' => 8, 'shadow' => 15],
                    'motion' => ['level' => 'off'],
                    'components' => ['header' => 'bar', 'hero' => 'editorial', 'product_card' => 'framed', 'category' => 'circles', 'banner' => 'edge', 'footer' => 'compact', 'mobile_nav' => 'docked', 'loading' => 'pulse'],
                ],
            ],
        ];
    }

    public static function exists(mixed $preset): bool
    {
        return is_string($preset) && isset(self::all()[$preset]);
    }

    /** @return array<string, array<string, mixed>> */
    public static function valuesOf(string $preset): array
    {
        return self::all()[$preset]['values'] ?? [];
    }

    /** The look a stored choice names. A version from when Classic was an engine of its own says so by the engine. */
    public static function namedBy(array $experience): ?string
    {
        if (($experience['engine'] ?? null) === self::CLASSIC) {
            return self::CLASSIC;
        }

        return self::exists($experience['preset'] ?? null) ? $experience['preset'] : null;
    }
}
