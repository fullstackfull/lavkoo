<?php

namespace App\Services\Theme\Experience;

/**
 * Writes a resolved look as the custom properties and attributes the storefront's style sheet reads.
 *
 * Every value that reaches the page is a number, a colour or a word this class or the contract names, so a theme can change how a page looks and can never
 * add a rule, a selector or a script to it.
 */
final class ExperienceStyles
{
    private const FONTS = ['tajawal' => '"Tajawal", "Tajawal stand-in"', 'montserrat' => '"Montserrat", "Montserrat stand-in"', 'system' => 'system-ui'];

    private const IMAGE_RATIOS = ['square' => '1 / 1', 'portrait' => '4 / 5', 'tall' => '3 / 4'];

    private const INTENSITIES = ['gentle' => '.5', 'strong' => '1.8'];

    /** The parts of a page that can be a pane of glass, in the order they keep it when a page would hold more live panes than the theme allows. */
    private const PANES = ['header', 'mobile_nav', 'buy_bar', 'hero', 'drawer', 'chips'];

    /** The style sheet of a look: its two palettes, its measures, and what each level of movement a visitor may ask for amounts to. */
    public static function css(array $experience): string
    {
        $mode = $experience['appearance']['color_mode'] === 'dark' ? 'dark' : 'light';
        $light = self::palette($experience['light'], GardenPalette::DAY, $experience['glass'], $experience['shape']['shadow']) + ['color-scheme' => 'light'];
        $dark = self::palette($experience['dark'], GardenPalette::NIGHT, $experience['glass'], $experience['shape']['shadow']) + ['color-scheme' => 'dark'];

        $rules = [
            self::rule(':root', self::measures($experience) + self::evening($experience['light']) + ($mode === 'dark' ? $dark : $light)),
            self::rule('html[data-lk-mode=light]', $light),
            self::rule('html[data-lk-mode=dark]', $dark),
            self::rule('body.lk [data-lk-scheme=light]', $light),
            self::rule('body.lk [data-lk-scheme=dark]', $dark),
            self::rule('body.lk [data-lk-scheme=brand]', self::palette(self::brand((new GardenPalette($experience['light'], GardenPalette::DAY))->worn()), GardenPalette::NIGHT, $experience['glass'], $experience['shape']['shadow']) + ['color-scheme' => 'dark']),
            '@media(max-width:991.98px){' . self::rule(':root', ['--lk-columns' => $experience['layout']['columns_tablet']]) . '}',
            '@media(max-width:767.98px){' . self::rule(':root', [
                '--lk-columns' => $experience['layout']['columns_mobile'],
                '--lk-section' => $experience['layout']['section_spacing_mobile'] . 'px',
                '--lk-hero-most' => $experience['layout']['hero_height_mobile'] . 'svh',
            ]) . '}',
        ];

        foreach (ExperienceContract::MOTION_LEVELS as $level) {
            $rules[] = self::rule("html[data-lk-motion={$level}]", self::movement(['level' => $level] + $experience['motion']));
        }

        if ($experience['motion']['page'] && $experience['motion']['level'] !== 'off') {
            $rules[] = '@media(prefers-reduced-motion:no-preference){@view-transition{navigation:auto}}';
        }

        return implode('', $rules);
    }

    /**
     * What the page's body says about the look: which arrangement each part takes, which parts are glass and which movements are on.
     *
     * @return array<string, string>
     */
    public static function attributes(array $experience): array
    {
        $attributes = [];

        foreach ($experience['components'] as $component => $variant) {
            $attributes['data-lk-' . str_replace('_', '-', $component)] = $variant;
        }

        return $attributes + [
            'data-lk-glass' => implode(' ', self::panes($experience['glass'], $experience['shape']['shadow'])),
            'data-lk-glass-fallback' => $experience['glass']['fallback'],
            'data-lk-live-panes' => (string) $experience['glass']['max_live_layers'],
            'data-lk-moves' => implode(' ', array_keys(array_filter($experience['motion'], static fn (mixed $value): bool => $value === true))),
            'data-lk-reduced' => $experience['motion']['reduced_motion'],
        ];
    }

    /**
     * What one section does differently from the look, as the attributes of its element. Nothing for a section that follows the theme.
     *
     * @param  array<string, mixed>  $settings  the section's own, already normalised
     * @return array<string, string>
     */
    public static function sectionAttributes(array $settings): array
    {
        $chosen = static fn (string $key, string $asBefore = 'theme'): ?string => in_array($settings[$key] ?? $asBefore, [$asBefore, 'theme', ''], true) ? null : (string) $settings[$key];
        $boxed = $chosen('frame') !== null;
        $moves = array_filter([$chosen('section_motion'), $chosen('section_motion_tablet'), $chosen('section_motion_mobile')], static fn (?string $motion): bool => $motion !== null && $motion !== 'none') !== [];

        return array_filter([
            'data-lk-enter' => $chosen('section_motion') ?? ($moves ? 'none' : null),
            'data-lk-enter-tablet' => $chosen('section_motion_tablet'),
            'data-lk-enter-mobile' => $chosen('section_motion_mobile'),
            'data-lk-way' => $moves ? $chosen('motion_direction', 'up') : null,
            'data-lk-when' => $moves ? $chosen('motion_trigger', 'seen') : null,
            'data-lk-again' => $moves ? $chosen('motion_repeat', 'once') : null,
            'data-lk-together' => $moves && ($settings['motion_stagger'] ?? true) === false ? 'yes' : null,
            'data-lk-pane' => $chosen('section_glass'),
            'data-lk-ratio' => $chosen('image_ratio'),
            'data-lk-scheme' => $chosen('section_scheme'),
            'data-lk-frame' => $chosen('frame'),
            'data-lk-border' => $boxed ? $chosen('frame_border', 'none') : null,
            'data-lk-shadow' => $boxed ? $chosen('frame_shadow', 'none') : null,
            'data-lk-own-hero' => $chosen('hero_style'),
        ]);
    }

    /**
     * The measures of what one section does differently, for its own rule: how long and how far it moves and how round its box is.
     *
     * @param  array<string, mixed>  $settings  the section's own, already normalised
     */
    public static function sectionMeasures(array $settings): string
    {
        $measures = array_filter([
            '--lk-r-frame' => isset($settings['frame_radius']) ? (int) $settings['frame_radius'] . 'px' : null,
            '--lk-in-time' => isset($settings['motion_duration']) ? (int) $settings['motion_duration'] . 'ms' : null,
            '--lk-in-delay' => empty($settings['motion_delay']) ? null : (int) $settings['motion_delay'] . 'ms',
            '--lk-in-power' => self::INTENSITIES[$settings['motion_intensity'] ?? ''] ?? null,
            '--lk-in-ease' => isset(ExperienceContract::EASINGS[$settings['motion_easing'] ?? '']) ? 'cubic-bezier(' . implode(',', ExperienceContract::EASINGS[$settings['motion_easing']]) . ')' : null,
        ], static fn (?string $value): bool => $value !== null);

        return implode('', array_map(static fn (string $name, string $value): string => "{$name}:{$value};", array_keys($measures), $measures));
    }

    /**
     * How one picture fills its frame: the card's own choice, then its section's. Empty where neither chose, so the style sheet decides as before.
     *
     * @param  array<string, mixed>  $card
     * @param  array<string, mixed>  $section
     */
    public static function picture(array $card, array $section, string $drawnAs = 'object'): string
    {
        $fits = array_intersect([$card['image_fit'] ?? null, $section['image_fit'] ?? null], ['cover', 'contain']);
        $fit = reset($fits) ?: 'cover';
        $point = ($card['focal_point'] ?? null) ?: ($section['focal_point'] ?? null);
        [$size, $position] = $drawnAs === 'background' ? ['background-size', 'background-position'] : ['object-fit', 'object-position'];
        $style = $fit === 'contain' ? "{$size}:contain;" : '';

        if (is_string($point) && preg_match('/^(\d{1,3}),(\d{1,3})$/D', $point, $at) === 1) {
            return $style . "{$position}:{$at[1]}% {$at[2]}%;";
        }

        return $fit === 'contain' ? "{$style}{$position}:center;" : $style;
    }

    /** The class that turns the pictures of a section round for one direction of reading, or nothing. */
    public static function turned(array $section): string
    {
        return match ($section['mirror'] ?? null) {
            'in_left_to_right' => 'lk-turned-ltr',
            'in_right_to_left' => 'lk-turned-rtl',
            default => '',
        };
    }

    /** @return array<int, string> */
    private static function panes(array $glass): array
    {
        return array_values(array_filter(self::PANES, static fn (string $pane): bool => $glass['enabled'] && $glass[$pane] !== 'solid'));
    }

    /** The light palette turned round: a section that stands on the brand's own colour. */
    private static function brand(array $colors): array
    {
        $contrast = new ExperienceContrast();
        $on = static fn (int $share): string => self::mix(over: $colors['primary'], color: $colors['on_primary'], share: $share);
        // A pane is raised above the ground of the brand as far as its own words are still read on it.
        $raised = static function (int $share) use ($contrast, $colors, $on): string {
            while ($share > 0 && $contrast->ratio($colors['on_primary'], $on($share)) < ExperienceContrast::TEXT) {
                $share--;
            }

            return $on($share);
        };
        $grounds = [$colors['primary'], $raised(9), $raised(15)];
        $readable = static fn (string $colour, int $from = 0): string => self::readableOn($grounds, colour: $colour, ink: $colors['on_primary'], from: $from);

        return [
            'primary' => $colors['on_primary'], 'on_primary' => $colors['primary'],
            'background' => $colors['primary'], 'surface' => $grounds[1], 'surface_alt' => $grounds[2], 'text' => $colors['on_primary'], 'muted_text' => $readable($colors['primary'], from: 78),
            'border' => $on(26), 'glass_tint' => $raised(12),
            'success' => $readable($colors['success']), 'warning' => $readable($colors['warning']), 'error' => $readable($colors['error']),
        ] + $colors;
    }

    /**
     * A colour brought towards the ink of the brand's ground until it is read on it and on what is raised above it; the ink itself where nothing less is read.
     *
     * @param  list<string>  $grounds
     */
    private static function readableOn(array $grounds, string $colour, string $ink, int $from): string
    {
        $contrast = new ExperienceContrast();

        for ($share = $from; $share < 100; $share += 2) {
            $brought = self::mix(over: $colour, color: $ink, share: $share);
            if (min(array_map(static fn (string $ground): float => $contrast->ratio($brought, $ground), $grounds)) >= ExperienceContrast::TEXT) {
                return $brought;
            }
        }

        return $ink;
    }

    /** One colour laid over another, `share` percent of it. */
    public static function mix(string $over, string $color, int $share): string
    {
        [$below, $above] = array_map(static fn (string $hex): array => array_map(hexdec(...), str_split(ltrim($hex, '#'), 2)), [$over, $color]);

        return sprintf('#%02X%02X%02X', ...array_map(static fn (int $one, int $other): int => (int) round($one + ($other - $one) * $share / 100), $below, $above));
    }

    /** @return array<string, string> */
    private static function palette(array $asked, string $light, array $glass, int $shadow): array
    {
        $garden = new GardenPalette($asked, $light, depth: $shadow);
        $colors = $garden->worn();
        $variables = [];

        foreach ($garden->lights() as $name => $value) {
            $variables["--lk-{$name}"] = $value;
        }

        foreach ($colors as $role => $color) {
            $variables['--lk-' . str_replace('_', '-', $role)] = $color;
        }

        $primary = self::channels($colors['primary']);

        return $variables + [
            '--lk-glass' => 'rgba(' . self::channels($colors['glass_tint']) . ',' . self::share($glass['opacity']) . ')',
            '--lk-glass-share' => self::share($glass['opacity']),
            // The names the storefront already draws itself with, so a part this look says nothing about still belongs to it.
            '--base' => $colors['primary'], '--bs-base-rgb' => $primary, '--web-primary' => $colors['primary'], '--web-primary-rgb' => $primary, '--primary-clr-rgb' => $primary,
            '--bs-primary-rgb' => $primary,
            '--web-primary-10' => $colors['primary'] . '10', '--web-primary-20' => $colors['primary'] . '20', '--web-primary-40' => $colors['primary'] . '40',
            '--base-2' => $colors['accent'], '--web-secondary' => $colors['accent'],
        ];
    }

    /** @return array<string, string> */
    private static function evening(array $asked): array
    {
        $evening = (new GardenPalette($asked, GardenPalette::DAY))->evening();

        return array_combine(array_map(static fn (string $name): string => "--lk-{$name}", array_keys($evening)), $evening);
    }

    /** @return array<string, int|string> */
    private static function measures(array $experience): array
    {
        ['typography' => $type, 'layout' => $layout, 'shape' => $shape, 'glass' => $glass] = $experience;

        return [
            '--lk-font-ar' => self::FONTS[$type['family_ar']],
            '--lk-font-en' => self::FONTS[$type['family_en']],
            '--lk-scale' => self::share($type['scale']),
            '--lk-heading-weight' => $type['heading_weight'],
            '--lk-body-weight' => $type['body_weight'],
            '--lk-line' => self::share($type['line_height']),
            '--lk-container' => $layout['container_width'] . 'px',
            '--lk-section' => $layout['section_spacing'] . 'px',
            '--lk-gap' => $layout['grid_gap'] . 'px',
            '--lk-columns' => $layout['columns_desktop'],
            '--lk-ratio' => self::IMAGE_RATIOS[$layout['image_ratio']],
            '--lk-r-card' => $shape['radius_card'] . 'px',
            '--lk-r-button' => $shape['radius_button'] . 'px',
            '--lk-r-input' => $shape['radius_input'] . 'px',
            '--lk-line-width' => $shape['border_width'] . 'px',
            '--lk-depth' => self::share($shape['shadow']),
            '--lk-icon' => $shape['icon_size'] . 'px',
            '--lk-gradient' => $shape['gradient'] . '%',
            '--lk-blur' => $glass['blur'] . 'px',
            '--lk-tint' => self::share($glass['tint_strength']),
            '--lk-shine' => self::share($glass['reflection']),
            '--lk-edge' => self::share($glass['border_opacity']),
            '--lk-r-glass' => $glass['radius'] . 'px',
            '--lk-glass-depth' => self::share($glass['shadow']),
        ] + self::movement($experience['motion']);
    }

    /** @return array<string, string> */
    private static function movement(array $motion): array
    {
        $measured = ExperienceMotion::measured($motion);

        return [
            '--lk-time' => $measured['duration'] . 'ms',
            '--lk-delay' => $measured['delay'] . 'ms',
            '--lk-stagger' => $measured['stagger'] . 'ms',
            '--lk-distance' => $measured['distance'] . 'px',
            '--lk-ease' => 'cubic-bezier(' . implode(',', ExperienceContract::EASINGS[$motion['easing']]) . ')',
        ];
    }

    private static function rule(string $selector, array $declarations): string
    {
        return $selector . '{' . implode(';', array_map(static fn (string $name, int|string $value): string => "{$name}:{$value}", array_keys($declarations), $declarations)) . '}';
    }

    private static function share(int $percent): string
    {
        return rtrim(rtrim(number_format($percent / 100, 2, '.', ''), '0'), '.');
    }

    /** The three numbers of a colour, as rgb() takes them. */
    public static function channels(string $hex): string
    {
        return implode(',', array_map(hexdec(...), str_split(ltrim($hex, '#'), 2)));
    }
}
