<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\Fulfillment\ProviderCode;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\FieldMapDefinitions;
use App\Services\Fulfillment\FieldMapStore;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\ProviderSettingsForm;
use App\Services\Fulfillment\Support\FieldMap;
use App\Services\Fulfillment\Support\ProviderAccount;
use Illuminate\Http\Request;

/** How the goods of a further M5AZN account come into the shop: its switches, and where each of our words stands in its answers. */
final class WaysOfTaking
{
    private const SWITCHES = ['product_sync_enabled', 'import_enabled', 'publish_on_import', 'update_content_on_sync', 'inventory_sync_enabled'];

    private const WORDS = ['catalog_product_type', 'catalog_category_id', 'price_policy'];

    private const NUMBERS = ['default_category_id', 'min_margin_percent', 'product_sync_interval_minutes', 'inventory_sync_interval_minutes'];

    public function __construct(
        private readonly ProviderSettingsForm $form,
        private readonly FieldMapStore $fieldMaps,
        private readonly FieldMapDefinitions $definitions,
        private readonly ProviderRegistry $registry,
    ) {
    }

    public function save(Request $request, int $account): void
    {
        $request->validate(array_intersect_key($this->form->rules(ProviderCode::M5azn), array_flip([...self::SWITCHES, ...self::WORDS, ...self::NUMBERS])));
        $settings = [];
        foreach (self::SWITCHES as $switch) {
            $settings[$switch] = $request->boolean($switch);
        }
        foreach (self::WORDS as $word) {
            $settings[$word] = $request->string($word)->trim()->toString();
        }
        foreach (self::NUMBERS as $number) {
            $settings[$number] = $request->filled($number) ? $request->integer($number) : null;
        }

        CarrierAccountBook::of(ProviderCode::M5azn->value)->save(id: $account, settings: $settings);
    }

    /** @return array<string, array<string, mixed>> capability => what its map must say, and what it says */
    public function maps(ProviderAccount $account): array
    {
        $kept = $this->fieldMaps->forAccount($account);

        return collect($this->definitions->for(ProviderCode::M5azn))
            ->map(static fn (array $definition, string $capability): array => $definition + ['stored' => $kept->get(ProviderCode::M5azn, $capability)])
            ->all();
    }

    public function hasMap(string $capability): bool
    {
        return $this->definitions->has(ProviderCode::M5azn, $capability);
    }

    /** @return array<string, mixed> a few real records, asked for now and kept nowhere */
    public function sample(ProviderAccount $account, string $capability): array
    {
        return $this->registry->adapter(ProviderCode::M5azn, $account)->sample($capability);
    }

    /** @param array<string, string|null> $paths */
    public function saveMap(ProviderAccount $account, string $capability, array $paths, ?string $itemsPath): void
    {
        $fields = $this->definitions->for(ProviderCode::M5azn)[$capability]['fields'];

        $this->fieldMaps->forAccount($account)->save(ProviderCode::M5azn, $capability, array_intersect_key($paths, array_flip($fields)), $itemsPath);
    }

    /** @return list<string> what a fresh sample does not bear out; none verifies the map */
    public function verifyMap(ProviderAccount $account, string $capability): array
    {
        $definition = $this->definitions->for(ProviderCode::M5azn)[$capability];
        $sample = $this->sample($account, $capability);
        $records = $sample['ok'] ? FieldMap::extractItems(['data' => $sample['items']], 'data') ?? [] : [];

        return $this->fieldMaps->forAccount($account)->verify(ProviderCode::M5azn, $capability, $records, $definition['required']);
    }
}
