<?php

namespace App\Services\Theme\Starters;

use App\Models\Theme;
use App\Models\ThemeSavedPart;
use App\Models\ThemeVersion;
use App\Services\AuditLogger;
use App\Services\Theme\Experience\ExperiencePresets;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\ThemePortabilityService;
use Illuminate\Support\Facades\DB;

/**
 * The ready-made themes a storefront can start from, one for each look.
 *
 * Installing one writes a theme of its own, inactive, with one draft: no theme that exists is touched, nothing is published, and a storefront that already has
 * that starter is given back the one it has.
 */
final class StarterThemeLibrary
{
    /** A theme keeps the name it was added under, whatever language the panel is read in, so every look is named in one. */
    private const NAMED_IN = 'en';

    public function __construct(
        private readonly ThemePortabilityService $portability,
        private readonly StorefrontThemeResolver $themes,
        private readonly AuditLogger $audit,
        private readonly StarterContent $content,
    ) {
    }

    /** @return array<string, array{name: string, label: string, hint: string, pages: array<string, array{ar: string, en: string}>}> */
    public function all(): array
    {
        $ready = [];
        foreach (StarterDefinitions::SHOPS as $shop) {
            $ready[$shop] = StarterDefinitions::theme($shop);
        }

        foreach ($ready += ExperiencePresets::all() as $starter => $about) {
            $slugs = array_keys(StarterDefinitions::theme($starter)['pages']);
            $ready[$starter] = [
                'name' => trans(key: "new-messages.{$about['label']}", locale: self::NAMED_IN),
                'label' => $about['label'],
                'hint' => $about['hint'],
                'pages' => array_combine($slugs, array_map(static fn (string $slug): array => StarterDefinitions::pageOf($starter, $slug)['title'], $slugs)),
            ];
        }

        return $ready;
    }

    public function has(mixed $starter): bool
    {
        return ExperiencePresets::exists($starter) || in_array($starter, StarterDefinitions::SHOPS, true);
    }

    /** @return array<string, mixed> the starter in the shape of an exported file */
    public function payload(string $starter): array
    {
        $about = $this->all()[$starter];
        $written = StarterDefinitions::theme($starter);

        return [
            'format_version' => ThemePortabilityService::FORMAT_VERSION,
            'theme' => ['name' => $about['name']],
            'settings' => ['experience' => ['preset' => $written['look']]],
            'pages' => array_map(fn (string $slug, array $title): array => ['slug' => $slug, 'title' => $this->content->inTheShopsLanguage($title)], array_keys($about['pages']), $about['pages']),
            'sections' => array_merge(
                $this->pageOf(starter: $starter, page: 'home'),
                $this->pageOf(starter: $starter, page: 'header'),
                ...array_map(fn (string $slug): array => $this->pageOf(starter: $starter, page: $slug), array_keys($about['pages'] + $written['screens'])),
            ),
        ];
    }

    /** @return array<int, array<string, mixed>> the sections of one page of a starter, bound to this shop */
    public function pageOf(string $starter, string $page): array
    {
        $written = StarterDefinitions::theme($starter);
        if (in_array($page, ['home', 'header'], true)) {
            return $this->content->sections(written: $written[$page], page: $page);
        }
        if (isset($written['screens'][$page])) {
            return $this->content->sections(written: $written['screens'][$page], page: $page);
        }
        $own = StarterDefinitions::pageOf($starter, $page);

        return $this->content->sections(written: $own['sections'], page: $page, wears: $own['wears']);
    }

    /**
     * The ready-made sections and the pages of the ready-made themes, for the library of the studio.
     *
     * @return array<int, array{ready: string, kind: string, name: string, types: array<int, string>}>
     */
    public function shelf(string $locale): array
    {
        $shelf = array_map(fn (string $part, array $about): array => [
            'ready' => $part, 'kind' => ThemeSavedPart::SECTION, 'name' => $this->content->said($about['title'], $locale), 'types' => [$about['section'][0]],
        ], array_keys(StarterDefinitions::parts()), StarterDefinitions::parts());

        foreach ($this->all() as $starter => $about) {
            foreach (['home' => ['ar' => 'الصفحة الرئيسية', 'en' => 'Home page']] + $about['pages'] as $page => $title) {
                $shelf[] = [
                    'ready' => "{$starter}:{$page}", 'kind' => ThemeSavedPart::PAGE, 'name' => $this->content->said($title, $locale) . ' (' . $about['name'] . ')',
                    'types' => array_values(array_unique(array_column($this->pageOf(starter: $starter, page: $page), 'type'))),
                ];
            }
        }

        return $shelf;
    }

    /** @return array<int, array<string, mixed>>|null the sections behind one name of the shelf, bound to this shop */
    public function fromShelf(string $ready): ?array
    {
        [$starter, $page] = explode(':', $ready, 2) + [1 => null];

        return match (true) {
            $page === null => isset(StarterDefinitions::parts()[$starter]) ? $this->content->sections(written: ['@' . $starter => []], page: 'home') : null,
            $this->has($starter) && ($page === 'home' || isset(StarterDefinitions::theme($starter)['pages'][$page])) => $this->pageOf(starter: $starter, page: $page),
            default => null,
        };
    }

    /**
     * What installing a starter would write, without writing it.
     *
     * @return array{installed: ?int, pages: array<string, int>, left_out: array<int, string>} the sections of each page, and the kinds of category that are missing for more
     */
    public function plan(string $starter, string $storefront): array
    {
        $this->content->takeLeftOut();

        return [
            'installed' => $this->installedIn($starter, $storefront)?->id,
            'pages' => array_count_values(array_column($this->payload($starter)['sections'], 'page')),
            'left_out' => $this->content->takeLeftOut(),
        ];
    }

    /** The theme this storefront was given from a starter before, if it still has it. */
    public function installedIn(string $starter, string $storefront): ?Theme
    {
        return Theme::query()->where('slug', $this->slug($starter, $storefront))->first();
    }

    /** @return array<string, int> the ready-made themes a storefront has already, by the id of the theme */
    public function installedOnes(string $storefront): array
    {
        $starters = array_keys($this->all());

        return array_filter(array_map(fn (string $starter): ?int => $this->installedIn($starter, $storefront)?->id, array_combine($starters, $starters)));
    }

    /** @return array{theme: ?Theme, version: ?ThemeVersion, created: bool, left_out: array<int, string>} */
    public function install(string $starter, string $storefront, ?int $adminId = null): array
    {
        $installed = $this->installedIn($starter, $storefront);
        if ($installed !== null) {
            return ['theme' => $installed, 'version' => null, 'created' => false, 'left_out' => []];
        }

        $this->content->takeLeftOut();
        $payload = $this->payload($starter);

        return DB::transaction(function () use ($starter, $storefront, $adminId, $payload): array {
            ['theme' => $theme, 'version' => $version] = $this->portability->import(payload: $payload, adminId: $adminId, storefront: $storefront);
            $theme->update(['slug' => $this->slug($starter, $storefront)]);
            $this->audit->record(action: 'theme.starter_installed', subject: $theme, after: ['starter' => $starter], context: $this->themes->auditContextOf(theme: $theme) ?: null);

            return ['theme' => $theme, 'version' => $version, 'created' => true, 'left_out' => $this->content->takeLeftOut()];
        });
    }

    private function slug(string $starter, string $storefront): string
    {
        return strtolower('starter-' . str_replace('_', '-', $starter) . '-' . $storefront);
    }
}
