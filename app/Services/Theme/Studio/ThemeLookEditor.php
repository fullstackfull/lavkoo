<?php

namespace App\Services\Theme\Studio;

use App\Models\ThemeVersion;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\Experience\ExperienceContrast;
use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\Experience\ExperienceResolver;
use App\Services\Theme\Experience\ExperienceStyles;
use App\Services\Theme\StorefrontThemeResolver;
use Illuminate\Support\Facades\DB;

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
        return $this->describe($version, $this->resolver->accept(ExperienceResolver::lookIn($version->settings ?? [])));
    }

    /** Stores a look on a draft, and only what differs from what the draft would show without it. */
    public function save(ThemeVersion $version, array $look): array
    {
        DB::transaction(function () use ($version, $look): void {
            $draft = ThemeVersion::query()->draft()->lockForUpdate()->findOrFail($version->id);
            $settings = is_array($draft->settings) ? $draft->settings : [];
            $stored = $this->resolver->store(input: $look, shared: $this->sharedBeneath($draft), olderColors: ExperienceResolver::olderColorsIn($settings));
            unset($settings['experience']);

            $draft->settings = $stored === [] ? $settings : $settings + ['experience' => $stored];
            $draft->save();
        });
        $version->refresh();

        return $this->read($version);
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
                'look' => array_intersect_key(
                    array_replace_recursive(ExperienceContract::defaults(), $preset['values']),
                    ['light' => true, 'dark' => true, 'appearance' => true, 'shape' => true, 'components' => true, 'glass' => true],
                ),
            ], ExperiencePresets::all()),
        ];
    }

    /** @return array<string, mixed> */
    private function describe(ThemeVersion $version, array $own): array
    {
        $shared = $this->sharedBeneath($version);
        $older = ExperienceResolver::olderColorsIn($version->settings ?? []);
        $web = $this->resolver->resolve(own: $own, shared: $shared, olderColors: $older);
        $preset = array_intersect_key($own, ['preset' => true]);

        return [
            'own' => $own === [] ? (object) [] : $own,
            'inherits' => $shared !== [] && $preset === [],
            'has_shared' => $shared !== [],
            'web' => $web,
            'app' => ExperienceContract::forTheApp($this->resolver->resolve(own: $own, shared: $shared, channel: ThemeVersion::CHANNEL_APP, olderColors: $older)),
            'beneath' => $this->resolver->resolve(own: $preset, shared: $shared, olderColors: $older),
            'css' => ExperienceStyles::css($web),
            'attributes' => ExperienceStyles::attributes($web),
            'contrast' => $this->contrast->failures($web),
            'clear_glass' => $this->contrast->glassIsTooClearIn($web),
        ];
    }

    /** @return array<string, mixed> */
    private function sharedBeneath(ThemeVersion $version): array
    {
        return ExperienceResolver::lookIn($this->themes->sharedIdentityBeneath(version: $version));
    }
}
