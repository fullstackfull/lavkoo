<?php

namespace App\Services\PlatformAdmin\Management;

use App\Services\Theme\LocalisedSettings;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\Studio\ThemeStudioWords;

/**
 * The fields of a section or of one of its cards that a phone may change, as the REGISTRY describes them (F-037).
 *
 * The app has no list of components and none of their fields: it draws what this answers. Words, pictures, links and simple choices are offered; what is
 * picked out of a catalogue, formatted text, films and schedules stay in the web editor, and how many of a section's settings that is, is said.
 */
final class PlatformThemeForm
{
    public const TYPES = ['text', 'textarea', 'image', 'link', 'boolean', 'select', 'number', 'color'];

    /**
     * @param array<string, array<string, mixed>> $schema
     * @param array<string, mixed> $settings
     * @param array<string, array<string, mixed>> $guides what fits a picture, by the key of its field
     *
     * @return array{fields: list<array<string, mixed>>, only_on_the_web: int}
     */
    public static function of(array $schema, array $settings, array $guides = []): array
    {
        $offered = self::offered(schema: $schema);

        return [
            'fields' => array_map(static fn (string $key): array => self::described(key: $key, field: $offered[$key], settings: $settings) + ['guide' => $guides[$key] ?? null], array_keys($offered)),
            'only_on_the_web' => count($schema) - count($offered),
        ];
    }

    /**
     * The settings a form may name, each with its field: a field's own key, and one more for each language a text can be written in.
     *
     * @param array<string, array<string, mixed>> $schema
     *
     * @return array<string, array<string, mixed>>
     */
    public static function settable(array $schema): array
    {
        $settable = [];

        foreach (self::offered(schema: $schema) as $key => $field) {
            $settable[$key] = $field;

            foreach (self::localesOf(field: $field) as $locale) {
                $settable["{$key}_{$locale}"] = $field;
            }
        }

        return $settable;
    }

    /** Whether what was stored is what was sent, so that a link or a choice the registry let go of is said and not lost in silence. */
    public static function wasKept(mixed $sent, mixed $stored): bool
    {
        return is_bool($stored) ? filter_var($sent, FILTER_VALIDATE_BOOLEAN) === $stored : trim((string) $stored) === trim((string) $sent);
    }

    /**
     * @param array<string, array<string, mixed>> $schema
     *
     * @return array<string, array<string, mixed>>
     */
    private static function offered(array $schema): array
    {
        return array_filter($schema, static fn (array $field): bool => in_array($field['type'] ?? '', self::TYPES, true));
    }

    /**
     * @param array<string, mixed> $field
     *
     * @return list<string>
     */
    private static function localesOf(array $field): array
    {
        return in_array($field['type'], SectionRegistry::LOCALISED_TYPES, true) && empty($field['plain']) ? LocalisedSettings::activeLocales() : [];
    }

    /**
     * @param array<string, mixed> $field
     * @param array<string, mixed> $settings
     *
     * @return array<string, mixed>
     */
    private static function described(string $key, array $field, array $settings): array
    {
        $choices = array_values($field['options'] ?? []);
        $words = $choices === [] ? [] : ThemeStudioWords::options();

        return [
            'key' => $key,
            'type' => $field['type'],
            'label' => translate($field['label'] ?? $key),
            'hint' => empty($field['hint']) ? null : translate($field['hint']),
            'value' => $settings[$key] ?? null,
            'options' => array_map(static fn (mixed $option): array => ['value' => $option, 'label' => $words[$option] ?? translate((string) $option)], $choices),
            'min' => $field['min'] ?? null,
            'max' => $field['max'] ?? null,
            'step' => $field['step'] ?? null,
            'languages' => array_map(static fn (string $locale): array => [
                'key' => "{$key}_{$locale}",
                'locale' => $locale,
                'value' => $settings["{$key}_{$locale}"] ?? null,
            ], self::localesOf(field: $field)),
        ];
    }
}
