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
        return $this->describe($version, ExperienceResolver::lookIn($version->settings ?? []));
    }

    /** Stores a look on a draft, and only what differs from what the draft would show without it. */
    public function save(ThemeVersion $version, array $look): array
    {
        DB::transaction(function () use ($version, $look): void {
            $draft = ThemeVersion::query()->draft()->lockForUpdate()->findOrFail($version->id);
            $settings = is_array($draft->settings) ? $draft->settings : [];
            $stored = $this->resolver->store(input: $look, shared: $this->sharedBeneath($draft, $look));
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
        $brand = ExperienceResolver::lookIn($this->themes->sharedIdentityBeneath(version: $version));
        $shared = $this->sharedBeneath($version, $own);
        $web = $this->resolver->resolve(own: $own, shared: $shared);
        $app = $this->resolver->resolve(own: $own, shared: $shared, channel: ThemeVersion::CHANNEL_APP);
        $bare = array_intersect_key($own, ['engine' => true, 'preset' => true]);

        return [
            'own' => $own === [] ? (object) [] : $own,
            'engine' => $web === null ? ExperienceContract::ENGINE_CLASSIC : ExperienceContract::ENGINE_SIGNATURE,
            'shared' => $brand !== [],
            'to_inherit' => ($brand['engine'] ?? null) === ExperienceContract::ENGINE_SIGNATURE && ExperienceResolver::choseWithoutALook($version->settings ?? [])
                ? ['engine' => ExperienceContract::ENGINE_SIGNATURE]
                : (object) [],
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
    private function sharedBeneath(ThemeVersion $version, array $look): array
    {
        return $this->resolver->lookBeneath(
            settings: ['experience' => $look] + ($version->settings ?? []),
            shared: $this->themes->sharedIdentityBeneath(version: $version),
        );
    }
}
