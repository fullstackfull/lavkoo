<?php

namespace Lavkoo\Validation\Readers;

use App\Services\Platform\PolicyRegistry;
use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Tree;

/** The settings of the shop, the rules of the platform, and the switches of an installation. */
final class Settings
{
    private const CODE = ['app', 'Modules', 'resources/views', 'resources/themes', 'routes'];

    /** How a row of business_settings is named in the code: by its reader, or by whoever writes it. */
    private const NAMED = '/getWebConfig\(\s*(?:name:\s*)?[\'"]([\w-]+)[\'"]'
        . '|getBusinessSettingValue\(\s*(?:\w+:\s*)?[\'"]([\w-]+)[\'"]'
        . '|get_business_settings\(\s*[\'"]([\w-]+)[\'"]'
        . '|updateOrInsert\(\s*(?:type:\s*|params:\s*)?\[?[\'"]type[\'"]\s*=>\s*[\'"]([\w-]+)[\'"]'
        . '|updateOrInsert\(\s*type:\s*[\'"]([\w-]+)[\'"]'
        . '|BusinessSetting::(?:query\(\)->)?where\(\s*\[?[\'"]type[\'"]\s*(?:=>|,)\s*[\'"]([\w-]+)[\'"]'
        . '|businessSettingRepo->\w+\(\s*(?:\w+:\s*)?\[?\s*[\'"]type[\'"]\s*=>\s*[\'"]([\w-]+)[\'"]/';

    public function __construct(private readonly Tree $tree)
    {
    }

    /** @return list<array<string, mixed>> */
    public function features(): array
    {
        return array_merge($this->ofTheShop(), $this->rules(), $this->switches());
    }

    /** @return list<array<string, mixed>> */
    private function ofTheShop(): array
    {
        $named = [];
        foreach (self::CODE as $folder) {
            foreach ($this->tree->files($folder, '.php') as $file) {
                preg_match_all(self::NAMED, str_ends_with($file, '.blade.php') ? $this->tree->read($file) : $this->tree->code($file), $found, PREG_SET_ORDER);
                foreach ($found as $use) {
                    $named[end($use)][$file] = true;
                }
            }
        }
        ksort($named);

        return array_map(static fn (string $key): array => Feature::of(
            kind: 'setting',
            surface: 'admin',
            key: $key,
            name: Feature::words($key),
            source: (string) array_key_first($named[$key]),
            facts: ['read_in' => count($named[$key]), 'role' => 'employee', 'market' => Feature::PLATFORM],
        ), array_map('strval', array_keys($named)));
    }

    /** @return list<array<string, mixed>> */
    private function rules(): array
    {
        $features = [];
        foreach (PolicyRegistry::GROUPS as $group => $about) {
            foreach ($about['policies'] as $key => $policy) {
                $features[] = Feature::of(
                    kind: 'policy',
                    surface: 'admin',
                    key: $key,
                    name: Feature::words($about['title']) . ': ' . Feature::words($policy['label'] ?? $key),
                    source: 'app/Services/Platform/PolicyRegistry.php',
                    facts: [
                        'group' => $group, 'type' => $policy['type'], 'role' => 'employee', 'market' => Feature::PLATFORM,
                        'bounds' => isset($policy['min'], $policy['max']) ? $policy['min'] . '..' . $policy['max'] : '',
                    ],
                );
            }
        }

        return $features;
    }

    /** @return list<array<string, mixed>> */
    private function switches(): array
    {
        $features = [];
        foreach ($this->tree->files('config', '.php') as $file) {
            preg_match_all('/env\(\s*[\'"]([A-Z][A-Z0-9_]+)[\'"]/', $this->tree->code($file), $found);
            foreach (array_unique($found[1]) as $name) {
                if (!preg_match('/^(GCC_|FULFILLMENT_|ODOO_|OPERATIONAL_|SALES_CHANNEL|AMAZON_|NOON_|TRENDYOL_|ADDRESS_|MARKETING_|DIGITAL_FILES|MYFATOORAH_|PAYMERA_|DEEP_?LINK)/', $name)) {
                    continue;
                }
                $features[$name] ??= Feature::of(
                    kind: 'switch',
                    surface: 'platform',
                    key: $name,
                    name: Feature::words(strtolower($name)),
                    source: $file,
                    facts: ['role' => 'whoever runs the server', 'market' => Feature::PLATFORM],
                );
            }
        }
        ksort($features);

        return array_values($features);
    }
}
