<?php

namespace Lavkoo\Validation\Readers;

use App\Services\Theme\Components\CommonFields;
use App\Services\Theme\Components\ComponentLibrary;
use App\Services\Theme\Experience\ExperienceContract;
use App\Services\Theme\SectionRegistry;
use App\Services\Theme\ShopScreens;
use App\Services\Theme\Starters\StarterDefinitions;
use Lavkoo\Validation\Feature;

/** Everything Theme Studio offers: the components and the cards inside them with each setting, the look, the pages and the ready-made themes. */
final class ThemeStudio
{
    /** @return list<array<string, mixed>> */
    public function features(): array
    {
        $registry = app(SectionRegistry::class);
        $definitions = 'app/Services/Theme/Components/definitions/';
        $features = [];
        foreach (ComponentLibrary::sections() as $type => $section) {
            $features[] = $this->feature('component', $type, Feature::words($type), $definitions . $type . '.php', [
                'category' => $section['category'], 'app' => is_array($section['app'] ?? null) ? 'drawn in the app' : 'website only', 'cards' => $registry->blockTypesFor($type),
            ]);
            array_push($features, ...$this->settings($type, $registry->ownSchemaFor($type), $definitions . $type . '.php'));
        }
        foreach (ComponentLibrary::blocks() as $type => $block) {
            $features[] = $this->feature('component', 'card ' . $type, 'Card: ' . Feature::words($type), $definitions . 'blocks/' . $type . '.php');
            array_push($features, ...$this->settings('card ' . $type, $registry->blockSchemaFor($type), $definitions . 'blocks/' . $type . '.php'));
        }
        array_push($features, ...$this->settings('every section', CommonFields::schema(), 'app/Services/Theme/Components/CommonFields.php'));

        $contract = 'app/Services/Theme/Experience/ExperienceContract.php';
        foreach (ExperienceContract::groups() as $group => $settings) {
            foreach ($settings as $key => $setting) {
                $features[] = $this->feature('look-setting', "$group / $key", 'Look, ' . Feature::words($group) . ': ' . Feature::words($key), $contract, $this->shape($setting));
            }
        }
        foreach (ExperienceContract::document()['components'] as $part => $settings) {
            foreach (is_array($settings) ? $settings : [] as $key => $setting) {
                if (is_array($setting) && isset($setting['type'])) {
                    $features[] = $this->feature('look-setting', "components / $part / $key", 'Look of ' . Feature::words($part) . ': ' . Feature::words($key), $contract, $this->shape($setting));
                }
            }
        }
        foreach (ShopScreens::slugs() as $slug) {
            $features[] = $this->feature('theme-page', $slug, 'Sections around: ' . Feature::words(ShopScreens::titleOf($slug)), 'app/Services/Theme/ShopScreens.php');
        }
        foreach (ExperienceContract::document()['presets'] as $preset) {
            $features[] = $this->feature('starter', 'look ' . $preset, 'Look: ' . Feature::words($preset), 'app/Services/Theme/Experience/ExperiencePresets.php');
        }
        foreach (array_unique([...StarterDefinitions::SHOPS, ...ExperienceContract::document()['presets']]) as $starter) {
            $features[] = $this->feature('starter', 'theme ' . $starter, 'Ready-made theme: ' . Feature::words($starter), 'app/Services/Theme/Starters/StarterDefinitions.php');
        }

        return $features;
    }

    /**
     * @param array<string, array<string, mixed>> $schema
     * @return list<array<string, mixed>>
     */
    private function settings(string $type, array $schema, string $source): array
    {
        $features = [];
        foreach ($schema as $key => $setting) {
            $features[] = $this->feature('component-setting', "$type / $key", Feature::words($type) . ': ' . Feature::words((string) ($setting['label'] ?? $key)), $source, $this->shape($setting));
        }

        return $features;
    }

    /**
     * @param array<string, mixed> $setting
     * @return array<string, mixed>
     */
    private function shape(array $setting): array
    {
        return [
            'type' => $setting['type'] ?? '',
            'options' => array_map('strval', array_is_list($setting['options'] ?? []) ? $setting['options'] ?? [] : array_keys($setting['options'])),
            'bounds' => isset($setting['min'], $setting['max']) ? $setting['min'] . '..' . $setting['max'] : '',
            'per_device' => ($setting['responsive'] ?? false) ? true : null,
        ];
    }

    /**
     * @param array<string, mixed> $facts
     * @return array<string, mixed>
     */
    private function feature(string $kind, string $key, string $name, string $source, array $facts = []): array
    {
        return Feature::of(kind: $kind, surface: 'theme-studio', key: $key, name: $name, source: $source, facts: ['role' => 'employee', 'permission' => 'theme_edit'] + $facts);
    }
}
