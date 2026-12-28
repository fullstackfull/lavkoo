<?php

namespace App\Services\Commerce;

use App\Models\ExperienceExperiment;
use App\Models\ExperiencePage;
use App\Models\ThemeSection;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Studio\ThemeStudioWords;
use Illuminate\Support\Collection;

/** The versions of an experiment as they stand beside each other: the section as it is published, and what each version writes over it. */
class ExperimentVersions
{
    /** What a version may write, in the order a person fills it in. */
    public const FIELDS = ['title', 'subtitle', 'button_text', 'image', 'style', 'columns', 'limit'];

    public function __construct(
        private readonly SectionRegistry $registry,
        private readonly ExperimentReach $reach,
    ) {
    }

    /**
     * The published sections something can be tried in, with what they say today. One that has none of the fields is left out: every version of it would be refused.
     *
     * @param Collection<int, ThemeSection> $sections
     * @return array<string, array{uuid: string, type: string, name: string, page: string, fields: list<string>, now: array<string, mixed>, styles: array<string, string>}>
     */
    public function sectionsToTry(Collection $sections): array
    {
        $pages = ThemeStudioWords::pages();
        $titles = ExperiencePage::query()->whereIn('slug', $sections->pluck('page')->unique())->pluck('title', 'slug');
        $styles = ThemeStudioWords::options();

        return $sections->map(function (ThemeSection $section) use ($pages, $titles, $styles): array {
            $schema = $this->registry->schemaFor(type: $section->type);
            $label = $this->registry->types()[$section->type]['label'] ?? $section->type;
            $choices = array_values($schema['style']['options'] ?? []);

            return [
                'uuid' => $section->uuid,
                'type' => $section->type,
                'name' => ThemeStudioWords::describing(definitions: [['label' => $label]])[$label] ?? CommerceWords::of(word: $label),
                'page' => $pages[$section->page] ?? $titles[$section->page] ?? $section->page,
                'fields' => array_values(array_intersect(self::FIELDS, array_keys($schema))),
                'now' => array_intersect_key($section->settings ?? [], array_flip(self::FIELDS)),
                'styles' => array_combine($choices, array_map(static fn (mixed $choice): string => $styles[$choice] ?? CommerceWords::of(word: (string) $choice), $choices)),
            ];
        })->filter(static fn (array $section): bool => $section['fields'] !== [])->keyBy('uuid')->all();
    }

    /**
     * Version A is the section as it is published. Only the visitors of the other versions are counted: the shop marks a section when a version stands in it, and not otherwise.
     *
     * @param array{now: array<string, mixed>}|null $section of sectionsToTry(), null when it stands on no published page any more
     * @return list<array{letter: string, share: int, says: array<string, mixed>, changes: list<string>, visitors: int|null}>
     */
    public function of(ExperienceExperiment $experiment, ?array $section): array
    {
        $now = $section['now'] ?? [];
        $visitors = $this->reach->variantVisitors(experimentKey: $experiment->key);
        $rows = $experiment->variantRows();
        $left = 100 - array_sum(array_map(static fn (array $row): int => (int) ($row['weight'] ?? 0), $rows));

        return [
            ['letter' => 'A', 'share' => max(0, $left), 'says' => $now, 'changes' => [], 'visitors' => null],
            ...array_map(static function (array $row) use ($now, $visitors): array {
                $settings = is_array($row['settings'] ?? null) ? $row['settings'] : [];

                return [
                    'letter' => strtoupper((string) ($row['key'] ?? 'b')),
                    'share' => (int) ($row['weight'] ?? 0),
                    'says' => array_merge($now, $settings),
                    'changes' => array_keys($settings),
                    'visitors' => $visitors[$row['key'] ?? ''] ?? 0,
                ];
            }, $rows),
        ];
    }

    /** What a field of a version is called. */
    public static function wordOf(string $field): string
    {
        return match ($field) {
            'title' => CommerceWords::of(word: 'title'),
            'subtitle' => translate('subtitle'),
            'button_text' => translate('button_text'),
            'image' => translate('picture'),
            'style' => translate('arrangement'),
            'columns' => translate('columns'),
            'limit' => translate('how_many_things_it_shows'),
            default => CommerceWords::of(word: $field),
        };
    }
}
