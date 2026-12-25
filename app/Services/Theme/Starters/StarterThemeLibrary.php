<?php

namespace App\Services\Theme\Starters;

use App\Models\Theme;
use App\Models\ThemeVersion;
use App\Services\AuditLogger;
use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\ThemePortabilityService;

/**
 * The ready-made themes a storefront can start from, one for each look.
 *
 * Installing one writes a theme of its own, inactive, with one draft: no theme that exists is touched, nothing is published, and a storefront that already has
 * that starter is given back the one it has.
 */
final class StarterThemeLibrary
{
    public function __construct(
        private readonly ThemePortabilityService $portability,
        private readonly StorefrontThemeResolver $themes,
        private readonly AuditLogger $audit,
    ) {
    }

    /** @return array<string, array{name: string, label: string, hint: string}> */
    public function all(): array
    {
        return array_map(static fn (array $preset): array => [
            'name' => str($preset['label'])->headline()->replace('Lavkoo', 'LAVKOO')->value(),
            'label' => $preset['label'],
            'hint' => $preset['hint'],
        ], ExperiencePresets::all());
    }

    public function has(mixed $starter): bool
    {
        return ExperiencePresets::exists($starter);
    }

    /** @return array<string, mixed> the starter in the shape of an exported file */
    public function payload(string $starter): array
    {
        $payload = $this->portability->startingPoint();
        $payload['theme']['name'] = $this->all()[$starter]['name'];
        $payload['settings'] = ['experience' => ['preset' => $starter]];

        return $payload;
    }

    /** The theme this storefront was given from a starter before, if it still has it. */
    public function installedIn(string $starter, string $storefront): ?Theme
    {
        return Theme::query()->where('slug', $this->slug($starter, $storefront))->first();
    }

    /** @return array{theme: ?Theme, version: ?ThemeVersion, created: bool} */
    public function install(string $starter, string $storefront, ?int $adminId = null): array
    {
        $installed = $this->installedIn($starter, $storefront);
        if ($installed !== null) {
            return ['theme' => $installed, 'version' => null, 'created' => false];
        }

        $imported = $this->portability->import(payload: $this->payload($starter), adminId: $adminId, storefront: $storefront);
        $theme = $imported['theme'];
        if ($theme === null) {
            return ['theme' => null, 'version' => null, 'created' => false];
        }

        $theme->update(['slug' => $this->slug($starter, $storefront)]);
        $this->audit->record(action: 'theme.starter_installed', subject: $theme, after: ['starter' => $starter], context: $this->themes->auditContextOf(theme: $theme) ?: null);

        return ['theme' => $theme, 'version' => $imported['version'], 'created' => true];
    }

    private function slug(string $starter, string $storefront): string
    {
        return strtolower('starter-' . str_replace('_', '-', $starter) . '-' . $storefront);
    }
}
