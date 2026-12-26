<?php

namespace App\Services\Theme;

use Illuminate\Support\Collection;

/** What the merchant set for the menu of the website, for the header that draws it. */
class MainMenu
{
    private const COMPONENT = 'main_menu';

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
}
