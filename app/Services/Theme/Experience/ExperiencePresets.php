<?php

namespace App\Services\Theme\Experience;

/**
 * The looks a theme can start from. Each is a set of values of one engine and holds only what it changes from {@see ExperienceContract::defaults()}.
 *
 * Choosing one writes its name on a draft. It publishes nothing.
 */
final class ExperiencePresets
{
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
                'label' => 'pure_ivory',
                'hint' => 'quiet_ivory_surfaces_with_almost_no_glass',
                'values' => [
                    'light' => ['background' => '#FBF9F2', 'surface' => '#FFFFFF', 'surface_alt' => '#F7F4EA', 'border' => '#E6E1D2'],
                    'glass' => ['opacity' => 88, 'blur' => 8, 'reflection' => 25, 'border_opacity' => 40, 'shadow' => 15, 'hero' => 'solid', 'max_live_layers' => 2],
                    'shape' => ['shadow' => 12, 'gradient' => 10, 'radius_card' => 18],
                    'motion' => ['level' => 'subtle'],
                    'components' => ['header' => 'bar', 'hero' => 'editorial', 'product_card' => 'minimal', 'footer' => 'light', 'badge' => 'soft'],
                ],
            ],
            'forest' => [
                'label' => 'forest',
                'hint' => 'deep_green_scenes_with_ivory_type',
                'values' => [
                    'appearance' => ['color_mode' => 'dark'],
                    'glass' => ['opacity' => 58, 'blur' => 16, 'reflection' => 45],
                    'components' => ['hero' => 'immersive', 'product_card' => 'framed', 'category' => 'circles'],
                ],
            ],
            'soft_beauty' => [
                'label' => 'soft_beauty',
                'hint' => 'sage_and_dusty_rose_with_rounder_shapes',
                'values' => [
                    'light' => [
                        'primary' => '#1E5B4C', 'on_primary' => '#FFFDF7', 'accent' => '#D9A3AD', 'on_accent' => '#0B2E22', 'background' => '#FAF5F1', 'surface' => '#FFFDFB',
                        'surface_alt' => '#F1E4E2', 'border' => '#E8D9D6', 'glass_tint' => '#FBEFF0',
                    ],
                    'shape' => ['radius_card' => 32, 'shadow' => 30],
                    'components' => ['category' => 'circles', 'badge' => 'soft', 'button' => 'gradient'],
                ],
            ],
            'celebration' => [
                'label' => 'celebration',
                'hint' => 'champagne_light_for_ramadan_eid_national_and_shopping_days',
                'values' => [
                    'light' => ['background' => '#FBF5EA', 'surface_alt' => '#F1E3CD', 'border' => '#E4D2B6', 'glass_tint' => '#FFF6E6'],
                    'glass' => ['reflection' => 90, 'border_opacity' => 80],
                    'motion' => ['celebration' => true],
                    'components' => ['button' => 'gradient', 'badge' => 'corner'],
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
}
