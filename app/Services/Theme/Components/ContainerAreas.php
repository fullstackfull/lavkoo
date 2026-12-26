<?php

namespace App\Services\Theme\Components;

use App\Models\ThemeSection;
use Illuminate\Support\Collection;

/**
 * The areas of a container and what stands in each.
 *
 * A section holds one flat, ordered list of blocks and nothing deeper. In a container a block of the kind `area` opens an area, and the blocks after it stand in
 * it until the next one. So adding, ordering, hiding, copying, versions, undo and the exchange files work on it as on any other section, and there is one level
 * and never a second.
 */
final class ContainerAreas
{
    public const SECTION = 'container';

    public const AREA = 'area';

    public const MOST = 4;

    private const FILLED_BY = ['title', 'content', 'image'];

    /**
     * What a visitor may see of a section: a hidden area takes what stands in it along.
     *
     * @return Collection<int, \App\Models\ThemeBlock>
     */
    public static function visibleBlocks(ThemeSection $section): Collection
    {
        $isShown = true;

        return $section->blocks->filter(static function ($block) use ($section, &$isShown): bool {
            if ($section->type === self::SECTION && $block->type === self::AREA) {
                $isShown = (bool) $block->is_visible;
            }

            return $isShown && $block->is_visible;
        });
    }

    /**
     * The areas that have something in them. Blocks before the first area, and those after a fifth, stand in the nearest one.
     *
     * @param  array<int, array{type: string, settings: array<string, mixed>}>  $blocks
     * @return list<array{settings: array<string, mixed>, blocks: list<array<string, mixed>>}>
     */
    public static function of(array $blocks): array
    {
        $areas = [];

        foreach ($blocks as $block) {
            if ($block['type'] !== self::AREA) {
                $areas = $areas ?: [['settings' => [], 'blocks' => []]];
                self::isFilled($block) && $areas[array_key_last($areas)]['blocks'][] = $block;
            } elseif (count($areas) < self::MOST) {
                $areas[] = ['settings' => $block['settings'], 'blocks' => []];
            }
        }

        return array_values(array_filter($areas, static fn (array $area): bool => $area['blocks'] !== []));
    }

    /**
     * Every area as one card of a row of columns, for an app that has no container: its first picture, its first title, its words one under the other and its
     * first button, on its own colour.
     *
     * @param  array<int, array{id?: int, type: string, settings: array<string, mixed>}>  $blocks
     * @return list<array{id: int, type: string, settings: array<string, mixed>}>
     */
    public static function asColumns(array $blocks): array
    {
        return array_map(static function (array $area): array {
            $of = static fn (string $type): Collection => collect($area['blocks'])->where('type', $type)->pluck('settings');
            $picture = $of('picture')->first() ?? [];
            $titles = $of('text')->pluck('title')->filter()->values();
            $title = $titles->first() ?: ($picture['title'] ?? '');
            $button = $of('button')->first(static fn (array $one): bool => !empty($one['link'])) ?? [];
            $lines = collect($area['blocks'])->flatMap(static fn (array $block): array => match ($block['type']) {
                'text' => [$block['settings']['title'] === $title ? '' : $block['settings']['title'], $block['settings']['content']],
                'usp' => ['• ' . implode(': ', array_filter([$block['settings']['title'], $block['settings']['subtitle']]))],
                default => [],
            });

            return ['id' => $area['blocks'][0]['id'] ?? 0, 'type' => 'column', 'settings' => [
                ...$picture,
                'title' => $title,
                'body' => $lines->filter()->implode("\n"),
                'link' => ($button['link'] ?? '') ?: ($picture['link'] ?? ''),
                'button_text' => $button['title'] ?? '',
                'background' => $area['settings']['background'] ?? null,
            ]];
        }, self::of($blocks));
    }

    /** Whether one more area can be opened in a section. */
    public static function hasRoomIn(ThemeSection $section): bool
    {
        return $section->blocks()->where('type', self::AREA)->count() < self::MOST;
    }

    private static function isFilled(array $block): bool
    {
        return array_filter(array_intersect_key($block['settings'], array_flip(self::FILLED_BY))) !== [];
    }
}
