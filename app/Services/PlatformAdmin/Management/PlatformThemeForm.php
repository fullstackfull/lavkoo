<?php

namespace App\Services\PlatformAdmin\Management;

use App\Services\Theme\Components\SettingVersions;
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

    /** The pictures a field may hold beside its own, which are shown in its place on a phone and in the app. */
    private const OTHER_PICTURES = [SettingVersions::MOBILE => 'version_for_phones', SettingVersions::APP => 'version_for_the_app'];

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
        $fields = [];

        foreach ($offered as $key => $field) {
            $fields[] = self::described(key: $key, field: $field, settings: $settings) + ['guide' => $guides[$key] ?? null];

            foreach (self::otherPicturesOf(key: $key, field: $field) as $name => $label) {
                if (!empty($settings[$name])) {
                    $fields[] = ['label' => translate($field['label'] ?? $key) . ' (' . translate($label) . ')']
                        + self::described(key: $name, field: $field, settings: $settings) + ['guide' => $guides[$name] ?? null];
                }
            }
        }

        return [
            'fields' => $fields,
            'only_on_the_web' => count($schema) - count($offered),
        ];
    }

    /**
     * The settings a form may name, each with its field: a field's own key, one more for each language a text can be written in, and
     * one for each other picture it may hold.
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

            $settable += array_fill_keys(array_keys(self::otherPicturesOf(key: $key, field: $field)), $field);
        }

        return $settable;
    }

    /** Whether what was stored is what was sent, so that a link or a choice the registry let go of is said and not lost in silence. */
    public static function wasKept(mixed $sent, mixed $stored): bool
    {
        if (!is_scalar($sent ?? '') || !is_scalar($stored ?? '')) {
            return $sent === $stored;
        }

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
     * @return array<string, string> the words that name each, by the setting it is stored under
     */
    private static function otherPicturesOf(string $key, array $field): array
    {
        if ($field['type'] !== 'image') {
            return [];
        }

        $others = [];

        foreach (array_intersect_key(self::OTHER_PICTURES, array_flip(SettingVersions::of($field))) as $version => $label) {
            $others["{$key}_{$version}"] = $label;
        }

        return $others;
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
