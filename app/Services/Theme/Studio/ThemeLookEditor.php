<?php

namespace App\Services\Theme\Studio;

use App\Models\ThemeVersion;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\Experience\ExperienceContrast;
use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\Experience\ExperienceResolver;
use App\Services\Theme\Experience\ExperienceStyles;
use App\Services\Theme\StorefrontThemeResolver;

/** The look of a draft as Theme Studio edits it: what it says itself, what it stands on, and what the two come to on each surface. */
final class ThemeLookEditor
{
    public function __construct(
        private readonly ExperienceResolver $resolver,
        private readonly ExperienceContrast $contrast,
        private readonly StorefrontThemeResolver $themes,
    ) {
    }

    /** @return array<string, mixed> */
    public function read(ThemeVersion $version): array
    {
        return $this->describe($version, $this->chosenBy($version));
    }

    /** Stores a look on a draft, and only what differs from what the draft would show without it. */
    public function save(ThemeVersion $version, array $look): array
    {
        $stored = $this->resolver->store(input: $look, shared: $this->sharedBeneath($version));
        $settings = is_array($version->settings) ? $version->settings : [];
        unset($settings['experience']);

        $version->settings = $stored === [] ? $settings : $settings + ['experience' => $stored];
        $version->save();

        return $this->describe($version, $stored);
    }

    /** @return array<string, mixed> */
    public function schema(): array
    {
        return [
            'groups' => ExperienceContract::groups(),
            'web_only' => ExperienceContract::WEB_ONLY,
            'presets' => array_map(static fn (array $preset): array => [
                'label' => translate($preset['label']),
                'hint' => translate($preset['hint']),
                'colors' => array_intersect_key(
                    array_replace_recursive(ExperienceContract::defaults(), $preset['values']),
                    ['light' => true, 'dark' => true, 'appearance' => true],
                ),
            ], ExperiencePresets::all()),
        ];
    }

    /** @return array<string, mixed> */
    private function describe(ThemeVersion $version, array $own): array
    {
        $shared = $this->sharedBeneath($version);
        $web = $this->resolver->resolve(own: $own, shared: $shared);
        $app = $this->resolver->resolve(own: $own, shared: $shared, channel: ThemeVersion::CHANNEL_APP);
        $bare = array_intersect_key($own, ['engine' => true, 'preset' => true]);

        return [
            'own' => $own === [] ? (object) [] : $own,
            'engine' => $web === null ? ExperienceContract::ENGINE_CLASSIC : ExperienceContract::ENGINE_SIGNATURE,
            'shared' => $shared !== [],
            'inherits' => $shared !== [] && !ExperiencePresets::exists($own['preset'] ?? null),
            'web' => $web,
            'app' => $app === null ? null : ExperienceContract::forTheApp($app),
            'beneath' => $this->resolver->resolve(own: $bare, shared: $shared),
            'css' => $web === null ? null : ExperienceStyles::css($web),
            'attributes' => $web === null ? null : ExperienceStyles::attributes($web),
            'contrast' => $web === null ? [] : $this->contrast->failures($web),
            'clear_glass' => $web === null ? [] : $this->contrast->glassIsTooClearIn($web),
        ];
    }

    /** @return array<string, mixed> */
    private function chosenBy(ThemeVersion $version): array
    {
        return is_array($version->settings['experience'] ?? null) ? $version->settings['experience'] : [];
    }

    /** @return array<string, mixed> */
    private function sharedBeneath(ThemeVersion $version): array
    {
        $shared = $this->themes->sharedIdentityBeneath(version: $version)['experience'] ?? [];

        return is_array($shared) ? $shared : [];
    }
}
