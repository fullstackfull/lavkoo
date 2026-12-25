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
    private const FONTS = ['tajawal' => '"Tajawal"', 'montserrat' => '"Montserrat"', 'system' => 'system-ui'];

    private const IMAGE_RATIOS = ['square' => '1 / 1', 'portrait' => '4 / 5', 'tall' => '3 / 4'];

    /** The parts of a page that can be a pane of glass, in the order they keep it when a page would hold more live panes than the theme allows. */
    private const PANES = ['header', 'mobile_nav', 'buy_bar', 'hero', 'drawer', 'chips'];

    /** The style sheet of a look: its two palettes, its measures, and what each level of movement a visitor may ask for amounts to. */
    public static function css(array $experience): string
    {
        $mode = $experience['appearance']['color_mode'] === 'dark' ? 'dark' : 'light';
        $light = self::palette($experience['light'], $experience['glass']) + ['color-scheme' => 'light'];
        $dark = self::palette($experience['dark'], $experience['glass']) + ['color-scheme' => 'dark'];

        $rules = [
            self::rule(':root', self::measures($experience) + ($mode === 'dark' ? $dark : $light)),
            self::rule('html[data-lk-mode=light]', $light),
            self::rule('html[data-lk-mode=dark]', $dark),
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
            'data-lk-glass' => implode(' ', self::panes($experience['glass'])),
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
        $chosen = static fn (string $key): ?string => ($settings[$key] ?? 'theme') === 'theme' ? null : $settings[$key];

        return array_filter(['data-lk-enter' => $chosen('section_motion'), 'data-lk-pane' => $chosen('section_glass'), 'data-lk-ratio' => $chosen('image_ratio')]);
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

    /** @return array<int, string> */
    private static function panes(array $glass): array
    {
        return array_values(array_filter(self::PANES, static fn (string $pane): bool => $glass['enabled'] && $glass[$pane] !== 'solid'));
    }

    /** @return array<string, string> */
    private static function palette(array $colors, array $glass): array
    {
        $variables = [];

        foreach ($colors as $role => $color) {
            $variables['--lk-' . str_replace('_', '-', $role)] = $color;
        }

        $primary = self::channels($colors['primary']);

        return $variables + [
            '--lk-glass' => 'rgba(' . self::channels($colors['glass_tint']) . ',' . self::share($glass['opacity']) . ')',
            '--lk-glass-share' => self::share($glass['opacity']),
            // The names the storefront already draws itself with, so a part this look says nothing about still belongs to it.
            '--base' => $colors['primary'], '--bs-base-rgb' => $primary, '--web-primary' => $colors['primary'], '--web-primary-rgb' => $primary,
            '--web-primary-10' => $colors['primary'] . '10', '--web-primary-20' => $colors['primary'] . '20', '--web-primary-40' => $colors['primary'] . '40',
            '--base-2' => $colors['accent'], '--web-secondary' => $colors['accent'],
        ];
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

    private static function channels(string $hex): string
    {
        return implode(',', array_map(hexdec(...), str_split(ltrim($hex, '#'), 2)));
    }
}
