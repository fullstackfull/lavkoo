<?php

namespace App\Services\Theme\Experience;

use App\Models\ThemeVersion;

/**
 * Turns the few choices a version stores into the complete look a surface draws. There is one look, LAVKOO Signature Glass, and every version is drawn in it.
 *
 * Three layers, each over the one before: the contract's defaults, the shared identity a market inherits, and what this version says itself. A version may
 * also keep a set of its own for the customer app (`experience.app`), laid over last and only for that surface.
 */
final class ExperienceResolver
{
    /**
     * @param  array<string, mixed>  $own     `settings.experience` of the version
     * @param  array<string, mixed>  $shared  the same of the default storefront's published theme, or nothing
     * @return array<string, mixed>
     */
    public function resolve(array $own, array $shared = [], string $channel = ThemeVersion::CHANNEL_WEB): array
    {
        return [
            'schema_version' => ExperienceContract::SCHEMA_VERSION,
            'engine' => ExperienceContract::ENGINE,
            'preset' => ExperienceContract::PRESET,
        ] + array_replace_recursive(ExperienceContract::defaults(), $this->choicesOf($shared, $channel), $this->choicesOf($own, $channel));
    }

    /** @return array<string, mixed> */
    public static function lookIn(array $settings): array
    {
        return is_array($settings['experience'] ?? null) ? $settings['experience'] : [];
    }

    /**
     * The settings with the look laid over them: the four groups every reader already knows carry the new palette, so an app from before this contract is drawn
     * in the right colours, and the whole of it is under `experience` for the readers that know it.
     *
     * @param  array<string, mixed>  $settings  resolved settings without the look
     * @param  array<string, mixed>  $experience
     * @return array<string, mixed>
     */
    public function layOver(array $settings, array $experience): array
    {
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
     * What a version may store, from what a form sent: only the values that differ from what it would show without them.
     *
     * @param  array<string, mixed>  $input
     * @param  array<string, mixed>  $shared
     * @return array<string, mixed>
     */
    public function store(array $input, array $shared = []): array
    {
        $stored = $this->differences(ExperienceContract::clean($input), $this->resolve(own: [], shared: $shared));
        $ofTheApp = $this->differences(
            ExperienceContract::clean($input['app'] ?? null),
            $this->resolve(own: $stored, shared: $shared, channel: ThemeVersion::CHANNEL_APP),
        );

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
        return array_filter(ExperienceContract::clean($input) + ['app' => ExperienceContract::clean($input['app'] ?? null)]);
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
