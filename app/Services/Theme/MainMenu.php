<?php

namespace App\Services\Theme;

use App\Models\Category;
use App\Services\Theme\Components\SharedFields;
use Illuminate\Support\Collection;

/** What the merchant set for the menu of the website, for the header that draws it. */
class MainMenu
{
    private const COMPONENT = 'main_menu';

    /** How many pictures stand by one department. */
    private const MOST_PICTURES = 3;

    /** The first that is shown: a second would contradict it. */
    private readonly ?array $section;

    public function __construct(StorefrontThemeRenderer $renderer)
    {
        $this->section = Collection::make($renderer->sectionsFor('header') ?? [])
            ->first(static fn (array $section): bool => $section['type'] === self::COMPONENT && ($section['settings']['visible'] ?? true) !== false);
    }

    /** The settings of the departments beside their pictures in the menu of a phone, or null where they are a list. */
    public function picturedDepartments(): ?array
    {
        $settings = $this->section['settings'] ?? [];

        return ($settings['phone_departments'] ?? null) === 'side_and_pictures' ? $settings : null;
    }

    /** The links in the bar of the menu, in their season. */
    public function linksInTheBar(): array
    {
        return $this->links(place: 'in_the_bar');
    }

    /** The links before the departments, in their season. */
    public function linksOverTheDepartments(): array
    {
        return $this->links(place: 'over_the_departments');
    }

    /** The pictures that stand by one department: those set for it, and those set for a department it holds. */
    public function picturesBy(Category $department): array
    {
        $held = $department->childes->keyBy('id')->put($department->id, $department);
        $pictures = [];
        foreach ($this->blocks(type: 'menu_tile') as $picture) {
            $shown = $held->get((int) $picture['category_id']);
            if ($shown && $picture['image']) {
                $pictures[] = [
                    'title' => $picture['title'] ?: $shown->name,
                    'link' => $picture['link'] ?: route('category-products', ['slug' => $shown->wordInItsAddress()]),
                ] + $picture;
            }
        }

        return array_slice(array: $pictures, offset: 0, length: self::MOST_PICTURES);
    }

    private function links(string $place): array
    {
        return array_values(array_filter(
            $this->blocks(type: 'menu_link'),
            static fn (array $link): bool => $link['place'] === $place && $link['text'] && $link['link'] && SharedFields::isInSeason($link),
        ));
    }

    /** @return list<array<string, mixed>> the settings of the things of one type in the menu */
    private function blocks(string $type): array
    {
        $blocks = array_filter($this->section['blocks'] ?? [], static fn (array $block): bool => $block['type'] === $type);

        return array_values(array_column($blocks, 'settings'));
    }
}
