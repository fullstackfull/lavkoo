<?php

namespace App\Services\Theme\Studio;

use App\Models\ThemeSavedPart;
use App\Models\ThemeSection;
use App\Models\ThemeVersion;
use App\Services\AuditLogger;
use App\Services\Storefront\StorefrontChoice;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\ShopScreens;
use App\Services\Theme\StorefrontThemeResolver;
use App\Services\Theme\ThemeBuilderService;
use App\Services\Theme\ThemePortabilityService;
use App\Services\Theme\ThemeStorefrontSelection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sections taken from one page and put on another: copied and pasted, or kept by name to be used again.
 *
 * What is taken is the same shape a theme is exported in, and what is put back goes through the same reading of it, so a pasted section can hold nothing the
 * builder could not have written. Putting always writes new sections to a draft; nothing that was there is changed by it.
 */
final class ThemeParts
{
    public const MOST_SECTIONS = 60;

    /** What belongs to the section it was taken from and not to a copy of it. */
    private const OF_THE_ORIGINAL = ['uuid' => true, 'sort_order' => true, 'starts_at' => true, 'ends_at' => true];

    public function __construct(
        private readonly ThemePortabilityService $portability,
        private readonly ThemeBuilderService $builder,
        private readonly SectionRegistry $registry,
        private readonly StorefrontThemeResolver $themes,
        private readonly ThemeStorefrontSelection $reach,
        private readonly AuditLogger $audit,
    ) {
    }

    /** Whether this installation has the table kept parts live in. */
    public function canKeep(): bool
    {
        return Schema::hasTable('theme_saved_parts');
    }

    /**
     * @param  array<int, int>  $sectionIds  none for the whole page
     * @return array{market: string, sections: array<int, array<string, mixed>>}
     */
    public function take(ThemeVersion $version, string $page, array $sectionIds = []): array
    {
        $sections = ThemeSection::query()->with('blocks')->where('theme_version_id', $version->id)->where('page', $page)->where('type', '!=', ShopScreens::THE_PAGE)
            ->when($sectionIds !== [], static fn ($query) => $query->whereIn('id', $sectionIds))
            ->orderBy('sort_order')->limit(self::MOST_SECTIONS)->get();

        return [
            'market' => $this->themes->storefrontOf(theme: $version->theme),
            'sections' => array_map(static fn (array $section): array => array_diff_key($section, self::OF_THE_ORIGINAL), $this->portability->portable($sections)),
        ];
    }

    /** @return array<int, array{id: int, kind: string, name: string, page: ?string, market: ?string, types: array<int, string>}> the ones of the markets this employee reaches; each names its market where a page tells one */
    public function kept(): array
    {
        if (!$this->canKeep()) {
            return [];
        }

        return ThemeSavedPart::query()->latest('id')->limit(200)->get()
            ->filter(fn (ThemeSavedPart $part): bool => $this->mayUse($part))
            ->map(static fn (ThemeSavedPart $part): array => [
                'id' => $part->id, 'kind' => $part->kind, 'name' => $part->name, 'page' => $part->page,
                'market' => collect([$part->storefront_country])->first(StorefrontChoice::isTold(...)),
                'types' => array_values(array_column($part->sections, 'type')),
            ])->values()->all();
    }

    public function mayUse(ThemeSavedPart $part): bool
    {
        return $part->storefront_country === null || $this->reach->mayReach($part->storefront_country);
    }

    /** @param  array{market: string, sections: array<int, array<string, mixed>>}  $taken */
    public function keep(string $kind, string $name, string $page, array $taken, ?int $adminId): ThemeSavedPart
    {
        $part = ThemeSavedPart::query()->create([
            'kind' => $kind, 'name' => $name, 'page' => $page, 'storefront_country' => $taken['market'], 'sections' => $taken['sections'], 'created_by' => $adminId,
        ]);
        $this->audit->record(action: 'theme.part_kept', subject: $part, after: ['kind' => $kind, 'name' => $name, 'sections' => count($taken['sections'])]);

        return $part;
    }

    public function forget(ThemeSavedPart $part): void
    {
        $this->audit->record(action: 'theme.part_removed', subject: $part, before: ['kind' => $part->kind, 'name' => $part->name]);
        $part->delete();
    }

    /**
     * Puts sections on a page of a draft: after one of its sections, or at the end.
     *
     * @param  array<int, mixed>  $sections
     * @return array{placed: array<int, int>, left_out: array<int, string>}
     */
    public function put(ThemeVersion $version, string $page, array $sections, ?string $market = null, ?int $after = null, bool $isReplacing = false): array
    {
        $ofAnotherMarket = $market !== $this->themes->storefrontOf(theme: $version->theme);
        $sections = array_filter(array_slice($sections, 0, self::MOST_SECTIONS), is_array(...));
        [$fitting, $others] = collect($sections)->partition(fn (array $section): bool => $this->fits(type: $section['type'] ?? null, page: $page))->all();

        $placed = DB::transaction(function () use ($version, $page, $fitting, $after, $isReplacing, $ofAnotherMarket): array {
            $this->builder->keepThePageItselfOn(version: $version, page: $page);
            $there = ThemeSection::query()->where('theme_version_id', $version->id)->where('page', $page)->orderBy('sort_order')->pluck('id')->all();
            $placed = $this->portability->place(version: $version, sections: $fitting->map(fn (array $section): array => $this->ownCopyOf(section: $section, page: $page, ofAnotherMarket: $ofAnotherMarket))->values()->all());

            if ($placed !== []) {
                ThemeSection::query()->whereIn('id', $placed)->update($this->builder->pageReference($version, $page) + ['updated_at' => now()]);
            }
            if ($isReplacing && $placed !== []) {
                ThemeSection::query()->with('blocks')->findMany($there)->each(fn (ThemeSection $section) => $this->builder->deleteSection($section));
                $there = [];
            }
            $place = array_search($after, $there, true);
            $position = $place === false ? count($there) : $place + 1;
            array_splice($there, $position, 0, $placed);
            $this->builder->reorderSections($version, $page, $there);

            return $placed;
        });

        return ['placed' => $placed, 'left_out' => array_values(array_unique(array_filter($others->pluck('type')->all(), is_string(...))))];
    }

    /** Whether a section of this type can stand on a page. */
    public function fits(mixed $type, string $page): bool
    {
        if (ShopScreens::has(slug: $page)) {
            return is_string($type) && ShopScreens::takes(slug: $page, type: $type);
        }

        $pages = is_string($type) && $this->registry->has($type) ? $this->registry->types()[$type]['pages'] : [];

        return in_array($page, $pages, true) || (in_array('home', $pages, true) && !in_array($page, ['header', 'footer'], true));
    }

    /** A banner row belongs to the market it was made for, so a card taken to another market keeps its picture and words and lets go of the row. */
    private function ownCopyOf(array $section, string $page, bool $ofAnotherMarket): array
    {
        $section = ['page' => $page] + array_diff_key($section, self::OF_THE_ORIGINAL);
        if (!$ofAnotherMarket || !is_array($section['blocks'] ?? null)) {
            return $section;
        }

        return ['blocks' => array_map(static fn (mixed $block): mixed => is_array($block) && isset($block['settings']['banner_id']) ? array_replace_recursive($block, ['settings' => ['banner_id' => null]]) : $block, $section['blocks'])] + $section;
    }
}
