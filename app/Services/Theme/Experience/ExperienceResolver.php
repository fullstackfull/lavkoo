<?php

namespace App\Services\Theme\Experience;

use App\Models\ThemeVersion;

/**
 * Turns the few choices a version stores into the complete look a surface draws.
 *
 * Four layers, each over the one before: the contract's defaults, the preset, the shared identity a market inherits, and what this version says itself. A
 * version may also keep a set of its own for the customer app (`experience.app`), laid over last and only for that surface.
 *
 * A version that says nothing about an engine, or says `classic`, resolves to null, and everything that reads its settings reads what it read before.
 */
final class ExperienceResolver
{
    /** The settings of the older form that a look decides instead of it. */
    public const DECIDED_BY_THE_LOOK = [
        'colors' => ['primary', 'secondary', 'accent', 'background', 'surface', 'text', 'muted_text', 'border', 'success', 'warning', 'error'],
        'typography' => ['base_font_size', 'line_height'],
        'layout' => ['container_width', 'border_radius'],
    ];

    /**
     * @param  array<string, mixed>  $own     `settings.experience` of the version
     * @param  array<string, mixed>  $shared  the same of the default storefront's published theme, or nothing
     * @return array<string, mixed>|null
     */
    public function resolve(array $own, array $shared = [], string $channel = ThemeVersion::CHANNEL_WEB): ?array
    {
        if (($own['engine'] ?? $shared['engine'] ?? null) !== ExperienceContract::ENGINE_SIGNATURE) {
            return null;
        }

        // A market that picks a preset of its own starts from that preset: the shared colours were chosen for another look.
        $inherits = !ExperiencePresets::exists($own['preset'] ?? null);
        $preset = $inherits ? ($shared['preset'] ?? null) : $own['preset'];
        $preset = ExperiencePresets::exists($preset) ? $preset : ExperienceContract::DEFAULT_PRESET;

        $layers = [ExperienceContract::defaults(), ExperiencePresets::valuesOf($preset)];
        if ($inherits) {
            $layers[] = $this->choicesOf($shared, $channel);
        }
        $layers[] = $this->choicesOf($own, $channel);

        return [
            'schema_version' => ExperienceContract::SCHEMA_VERSION,
            'engine' => ExperienceContract::ENGINE_SIGNATURE,
            'preset' => $preset,
        ] + array_replace_recursive(...$layers);
    }

    /**
     * The look a version stands on: the shared one, unless the version chose colours or measures of its own in the older settings and says nothing of a look. Such
     * a market is live in what it chose, and a look published for another market must not repaint it.
     *
     * @param  array<string, mixed>  $settings  the version's own settings
     * @param  array<string, mixed>  $shared    the settings it inherits
     * @return array<string, mixed>
     */
    public function lookBeneath(array $settings, array $shared): array
    {
        return self::lookIn($settings) === [] && self::choseWithoutALook($settings) ? [] : self::lookIn($shared);
    }

    /** @return array<string, mixed> */
    public static function lookIn(array $settings): array
    {
        return is_array($settings['experience'] ?? null) ? $settings['experience'] : [];
    }

    public static function choseWithoutALook(array $settings): bool
    {
        foreach (self::DECIDED_BY_THE_LOOK as $group => $keys) {
            if (is_array($settings[$group] ?? null) && array_intersect_key($settings[$group], array_flip($keys)) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * The settings with the look laid over them: the four groups every reader already knows carry the new palette, so an app from before this contract is drawn
     * in the right colours, and the whole of it is under `experience` for the readers that know it.
     *
     * @param  array<string, mixed>  $settings  resolved settings without the look
     * @param  array<string, mixed>|null  $experience
     * @return array<string, mixed>
     */
    public function layOver(array $settings, ?array $experience): array
    {
        unset($settings['experience']);

        if ($experience === null) {
            return $settings;
        }

        $palette = $experience[$experience['appearance']['color_mode'] === 'dark' ? 'dark' : 'light'];
        $settings['colors'] = [
            'primary' => $palette['primary'], 'secondary' => $palette['accent'], 'accent' => $palette['highlight'], 'background' => $palette['background'],
            'surface' => $palette['surface'], 'text' => $palette['text'], 'muted_text' => $palette['muted_text'], 'border' => $palette['border'],
            'success' => $palette['success'], 'warning' => $palette['warning'], 'error' => $palette['error'],
        ] + ($settings['colors'] ?? []);
        $settings['typography'] = [
            'base_font_size' => (int) round(16 * $experience['typography']['scale'] / 100), 'line_height' => $experience['typography']['line_height'] / 100,
        ] + ($settings['typography'] ?? []);
        $settings['layout'] = [
            'container_width' => $experience['layout']['container_width'], 'border_radius' => $experience['shape']['radius_card'],
        ] + ($settings['layout'] ?? []);
        $settings['experience'] = $experience;

        return $settings;
    }

    /**
     * What a version may store, from what a form sent: its engine, its preset, and only the values that differ from what it would show without them.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $shared
     * @return array<string, mixed>
     */
    public function store(array $input, array $shared = []): array
    {
        $engine = in_array($input['engine'] ?? null, ExperienceContract::ENGINES, true) ? $input['engine'] : null;
        $stored = array_filter([
            'engine' => $engine,
            'preset' => ExperiencePresets::exists($input['preset'] ?? null) ? $input['preset'] : null,
        ]);

        if (($engine ?? $shared['engine'] ?? null) !== ExperienceContract::ENGINE_SIGNATURE) {
            return $stored;
        }

        $web = $this->resolve(own: $stored, shared: $shared) ?? [];
        $stored += $this->differences(ExperienceContract::clean($input), $web);

        $app = $this->resolve(own: $stored, shared: $shared, channel: ThemeVersion::CHANNEL_APP) ?? [];
        $ofTheApp = $this->differences(ExperienceContract::clean($input['app'] ?? null), $app);

        return $ofTheApp === [] ? $stored : $stored + ['app' => $ofTheApp];
    }

    /**
     * What a file from elsewhere may bring. It is kept as it was said: what it stood on is not known here, so nothing can be left out for being the same.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function accept(array $input): array
    {
        return array_filter([
            'engine' => in_array($input['engine'] ?? null, ExperienceContract::ENGINES, true) ? $input['engine'] : null,
            'preset' => ExperiencePresets::exists($input['preset'] ?? null) ? $input['preset'] : null,
        ] + ExperienceContract::clean($input) + ['app' => ExperienceContract::clean($input['app'] ?? null)]);
    }

    /** @return array<string, array<string, mixed>> */
    private function choicesOf(array $experience, string $channel): array
    {
        $choices = ExperienceContract::clean($experience);

        return $channel === ThemeVersion::CHANNEL_APP
            ? array_replace_recursive($choices, ExperienceContract::clean($experience['app'] ?? null))
            : $choices;
    }

    /** @return array<string, array<string, mixed>> */
    private function differences(array $choices, array $beneath): array
    {
        $different = [];

        foreach ($choices as $group => $fields) {
            $changed = array_filter($fields, static fn (mixed $value, string $key): bool => ($beneath[$group][$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH);
            if ($changed !== []) {
                $different[$group] = $changed;
            }
        }

        return $different;
    }
}
