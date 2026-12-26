<?php

namespace App\Services\Theme\Experience;

use App\Services\Theme\Components\ComponentLibrary;

/**
 * The vocabulary of a theme's look and movement, shared by the website, the customer app and Theme Studio.
 *
 * A theme version stores its choices under `settings.experience`, and only what differs from the defaults here. Every value has a type and a range here, so nothing
 * a theme carries can be anything but a number, a colour, a switch, one of a list of words or a few short lines of plain text: there is no field a script, a
 * style sheet or markup fits in.
 *
 * The names are a contract with every installed app. A name is never reused for another meaning, and a new one is added with a default that an older reader
 * may ignore. `docs/theme-v2/experience-contract.json` is this class written down, and both repositories test themselves against it.
 */
final class ExperienceContract
{
    public const SCHEMA_VERSION = 2;

    /** The one engine every look is drawn by. An installed app asks for it before it draws. */
    public const ENGINE = 'signature';

    /** What is worn where nothing was chosen. The others are in {@see ExperiencePresets}. */
    public const PRESET = 'signature_glass';

    /** The values of a group that only one surface draws; everything else reaches both. */
    public const WEB_ONLY = [
        'layout' => ['container_width', 'columns_desktop', 'columns_tablet', 'section_spacing'],
        'components' => ['footer', 'search', 'departments'],
        'glass' => ['chips', 'drawer'],
    ];

    public const MOTION_LEVELS = ['off', 'subtle', 'elegant', 'enhanced'];

    public const EASINGS = [
        'standard' => [0.2, 0.0, 0.0, 1.0],
        'gentle' => [0.22, 1.0, 0.36, 1.0],
        'emphasized' => [0.32, 0.72, 0.0, 1.0],
        'crisp' => [0.2, 0.8, 0.2, 1.0],
        'linear' => [0.0, 0.0, 1.0, 1.0],
    ];

    public const COLOR_ROLES = [
        'primary', 'on_primary', 'accent', 'on_accent', 'background', 'surface', 'surface_alt', 'text', 'muted_text', 'border', 'highlight', 'success', 'warning', 'error',
        'glass_tint',
    ];

    private const GLASS_CHOICES = ['inherit', 'glass', 'solid'];

    /**
     * Every group and field, with the default LAVKOO Signature Glass starts from.
     *
     * @return array<string, array<string, array<string, mixed>>>
     */
    public static function groups(): array
    {
        return [
            'appearance' => [
                'color_mode' => self::choice('light', ['light', 'dark', 'system']),
                'allow_toggle' => self::flag(true),
            ],
            'light' => self::palette([
                '#053522', '#F7F4EA', '#C9A77E', '#0B2E22', '#F7F4EA', '#FFFDF7', '#ECE8DA', '#0B2E22', '#4D6358', '#DDD7C5', '#D9A3AD', '#1E5B4C', '#8A5200', '#A8283A', '#FFFDF7',
            ]),
            'dark' => self::palette([
                '#F7F4EA', '#053522', '#C9A77E', '#0B2E22', '#04231A', '#0A3325', '#114032', '#F7F4EA', '#B9C7BC', '#235141', '#D9A3AD', '#8FD0B4', '#F0C070', '#FFB3BC', '#0B2E22',
            ]),
            'typography' => [
                'family_ar' => self::choice('tajawal', ['tajawal', 'system']),
                'family_en' => self::choice('montserrat', ['montserrat', 'system']),
                'scale' => self::number(100, 90, 120, '%'),
                'heading_weight' => self::choice('700', ['500', '700', '800']),
                'body_weight' => self::choice('400', ['400', '500']),
                'line_height' => self::number(165, 140, 200, '%'),
            ],
            'layout' => [
                'container_width' => self::number(1280, 960, 1600, 'px'),
                'section_spacing' => self::number(72, 16, 160, 'px'),
                'section_spacing_mobile' => self::number(40, 8, 96, 'px'),
                'hero_height_mobile' => self::number(52, 30, 80, '%'),
                'grid_gap' => self::number(20, 4, 48, 'px'),
                'columns_desktop' => self::number(4, 2, 6),
                'columns_tablet' => self::number(3, 2, 4),
                'columns_mobile' => self::number(2, 1, 3),
                'image_ratio' => self::choice('square', ['square', 'portrait', 'tall']),
            ],
            'shape' => [
                'radius_card' => self::number(24, 0, 40, 'px'),
                'radius_button' => self::number(999, 0, 999, 'px'),
                'radius_input' => self::number(16, 0, 32, 'px'),
                'border_width' => self::number(1, 0, 3, 'px'),
                'shadow' => self::number(40, 0, 100, '%'),
                'icon_size' => self::number(20, 16, 28, 'px'),
                'gradient' => self::number(50, 0, 100, '%'),
            ],
            'glass' => [
                'enabled' => self::flag(true),
                'blur' => self::number(14, 0, 30, 'px'),
                'opacity' => self::number(64, 20, 100, '%'),
                'tint_strength' => self::number(60, 0, 100, '%'),
                'reflection' => self::number(70, 0, 100, '%'),
                'border_opacity' => self::number(65, 0, 100, '%'),
                'radius' => self::number(28, 0, 48, 'px'),
                'shadow' => self::number(45, 0, 100, '%'),
                'header' => self::choice('glass', self::GLASS_CHOICES),
                'mobile_nav' => self::choice('glass', self::GLASS_CHOICES),
                'hero' => self::choice('glass', self::GLASS_CHOICES),
                'drawer' => self::choice('solid', self::GLASS_CHOICES),
                'buy_bar' => self::choice('glass', self::GLASS_CHOICES),
                'chips' => self::choice('solid', self::GLASS_CHOICES),
                'fallback' => self::choice('solid', ['solid', 'translucent']),
                'max_live_layers' => self::number(3, 1, 4),
            ],
            'motion' => [
                'level' => self::choice('elegant', self::MOTION_LEVELS),
                'speed' => self::number(100, 50, 150, '%'),
                'duration' => self::number(420, 120, 900, 'ms'),
                'delay' => self::number(0, 0, 600, 'ms'),
                'stagger' => self::number(60, 0, 160, 'ms'),
                'distance' => self::number(24, 0, 64, 'px'),
                'easing' => self::choice('gentle', array_keys(self::EASINGS)),
                'reduced_motion' => self::choice('fade', ['none', 'fade']),
                'header' => self::flag(true),
                'page' => self::flag(true),
                'product_image' => self::flag(true),
                'add_to_cart' => self::flag(true),
                'wishlist' => self::flag(true),
                'reveal' => self::flag(true),
                'gallery' => self::flag(true),
                'theme_reveal' => self::flag(true),
                'mobile_nav' => self::flag(true),
                'celebration' => self::flag(false),
                // A button that stops the banners and rows that go on by themselves.
                'pause_button' => self::flag(false),
            ],
            'components' => [
                'header' => self::choice('capsule', ['capsule', 'bar', 'centered']),
                'search' => self::choice('field', ['field', 'own_line', 'round']),
                'departments' => self::choice('shelf', ['shelf', 'pictures', 'columns']),
                'hero' => self::choice('stage', ['stage', 'editorial', 'immersive']),
                'product_card' => self::choice('signature', ['signature', 'minimal', 'framed']),
                'card_pictures' => self::choice('single', ['single', 'swipe']),
                'sold_out' => self::choice('sign', ['sign', 'tell_me']),
                'shades' => self::choice('count', ['count', 'dots', 'pick', 'none']),
                'category' => self::choice('tiles', ['tiles', 'circles', 'pills']),
                'banner' => self::choice('soft', ['soft', 'edge']),
                'footer' => self::choice('brand', ['brand', 'light', 'compact']),
                'button' => self::choice('solid', ['solid', 'gradient', 'outline']),
                'badge' => self::choice('pill', ['pill', 'soft', 'corner']),
                'mobile_nav' => self::choice('floating', ['floating', 'docked']),
                'gallery' => self::choice('thumbnails', ['thumbnails', 'dots']),
                'page_shades' => self::choice('all', ['all', 'sheet']),
                'option_prices' => self::choice('none', ['none', 'inside']),
                'loading' => self::choice('shimmer', ['shimmer', 'pulse', 'none']),
            ],
            // What the field to search in shows while it is empty, one after the other. Without them it says what it always said.
            'search' => [
                'examples' => self::lines(most: 8, longest: 60),
                'examples_en' => self::lines(most: 8, longest: 60),
            ],
        ];
    }

    /**
     * The contract as data, for the file both repositories are tested against.
     *
     * @return array<string, mixed>
     */
    public static function document(): array
    {
        return [
            'schema_version' => self::SCHEMA_VERSION,
            'engine' => self::ENGINE,
            'preset' => self::PRESET,
            'presets' => array_keys(ExperiencePresets::all()),
            'web_only' => self::WEB_ONLY,
            'easings' => self::EASINGS,
            'motion_levels' => ExperienceMotion::LEVELS,
            'groups' => self::groups(),
            'components' => ComponentLibrary::forTheApp(),
        ];
    }

    /** @return array<string, array<string, mixed>> */
    public static function defaults(): array
    {
        return array_map(static fn (array $fields): array => array_map(static fn (array $field): mixed => $field['default'], $fields), self::groups());
    }

    /**
     * The values that exist, inside their ranges. What has no name here is dropped, and what cannot be read as its type is dropped too, so the value beneath it
     * -- the default, or the shared identity's -- shows through instead of a guess.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function clean(mixed $values): array
    {
        $clean = [];

        foreach (self::groups() as $group => $fields) {
            foreach ($fields as $key => $field) {
                $value = is_array($values) && is_array($values[$group] ?? null) ? ($values[$group][$key] ?? null) : null;
                $accepted = $value === null ? null : self::accept(value: $value, field: $field);

                if ($accepted !== null) {
                    $clean[$group][$key] = $accepted;
                }
            }
        }

        return $clean;
    }

    /**
     * What was asked for and could not be accepted, by path: a form that names these is told, where {@see clean()} only leaves them out.
     *
     * @return array<int, string>
     */
    public static function refused(mixed $values): array
    {
        if (!is_array($values)) {
            return $values === null ? [] : ['experience'];
        }

        $groups = self::groups();
        $refused = [];

        foreach ($values as $group => $fields) {
            if (!isset($groups[$group]) || !is_array($fields)) {
                $refused[] = (string) $group;
                continue;
            }
            foreach ($fields as $key => $value) {
                $field = $groups[$group][$key] ?? null;
                if ($field === null || ($value !== null && self::accept(value: $value, field: $field, clamp: false) === null)) {
                    $refused[] = "{$group}.{$key}";
                }
            }
        }

        return $refused;
    }

    /** The resolved look without what only the website draws. */
    public static function forTheApp(array $experience): array
    {
        foreach (self::WEB_ONLY as $group => $keys) {
            $experience[$group] = array_diff_key($experience[$group], array_flip($keys));
        }

        return $experience;
    }

    private static function accept(mixed $value, array $field, bool $clamp = true): int|string|bool|null
    {
        if (!is_scalar($value)) {
            return null;
        }

        return match ($field['type']) {
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE),
            'number' => self::acceptNumber(value: $value, field: $field, clamp: $clamp),
            'select' => in_array((string) $value, $field['options'], true) ? (string) $value : null,
            'color' => preg_match('/^#[0-9A-Fa-f]{6}$/D', (string) $value) === 1 ? strtoupper((string) $value) : null,
            'lines' => is_string($value) ? self::acceptLines(value: $value, field: $field, clamp: $clamp) : null,
            default => null,
        };
    }

    private static function acceptNumber(mixed $value, array $field, bool $clamp): ?int
    {
        if (is_bool($value) || !is_numeric($value)) {
            return null;
        }

        $number = (int) round((float) $value);
        $inside = max($field['min'], min($field['max'], $number));

        return $clamp || $inside === $number ? $inside : null;
    }

    private static function acceptLines(string $value, array $field, bool $clamp): ?string
    {
        if (!mb_check_encoding($value, 'UTF-8') || strip_tags($value) !== $value) {
            return null;
        }
        $lines = array_values(array_unique(array_filter(array_map(static fn (string $line): string => trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $line)), preg_split('/\R/u', $value)))));
        $inside = array_map(static fn (string $line): string => trim(mb_substr($line, 0, $field['longest'])), array_slice($lines, 0, $field['most']));

        return $clamp || $inside === $lines ? implode("\n", $inside) : null;
    }

    /** @param array<int, string> $colors in the order of the roles */
    private static function palette(array $colors): array
    {
        return array_map(static fn (string $color): array => ['type' => 'color', 'default' => $color], array_combine(self::COLOR_ROLES, $colors));
    }

    private static function choice(string $default, array $options): array
    {
        return ['type' => 'select', 'default' => $default, 'options' => $options];
    }

    private static function flag(bool $default): array
    {
        return ['type' => 'boolean', 'default' => $default];
    }

    /** Short lines of plain text, `most` of them and none longer than `longest`. */
    private static function lines(int $most, int $longest): array
    {
        return ['type' => 'lines', 'default' => '', 'most' => $most, 'longest' => $longest];
    }

    private static function number(int $default, int $min, int $max, string $unit = ''): array
    {
        return ['type' => 'number', 'default' => $default, 'min' => $min, 'max' => $max, 'unit' => $unit];
    }
}
