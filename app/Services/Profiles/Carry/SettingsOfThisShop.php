<?php

namespace App\Services\Profiles\Carry;

use App\Models\Profile\ProfileName;
use App\Models\Profile\ProfileSettingSheet;
use App\Models\Profile\ProfileType;
use App\Services\Profiles\ProfileNames;
use App\Services\Profiles\ProfileSettingRegistry;
use App\Services\Profiles\ProfileSheets;
use Illuminate\Support\Collection;

/**
 * What the shop says about its profiles, written so that another shop can read it: by the keys of the types and never by a number of this database. Nobody stands in it:
 * no page of a person, no account, no address, and what people earn has a part of its own.
 *
 * A place is `store`, `store:<country>`, `type:<key>`, `kind:<key>` (whether the type is shown, and where) or `words:<key>` (what it is called).
 */
class SettingsOfThisShop
{
    public function __construct(private readonly ProfileSheets $sheets, private readonly ProfileNames $names)
    {
    }

    /** @return array<string, array<string, mixed>> place => key => value */
    public function read(): array
    {
        $types = $this->types();
        $held = ['store' => []];
        foreach (ProfileSettingSheet::query()->whereIn('scope', ['store', 'type'])->orderBy('id')->get() as $sheet) {
            $place = match (true) {
                $sheet->scope === 'store' => rtrim("store:$sheet->storefront_country", ':'),
                default => ($type = $types->get($sheet->scope_id)) === null ? null : "type:$type->key",
            };
            $place === null || $held[$place] = array_diff_key($sheet->live, ProfileSettingRegistry::ofTheCommission());
        }
        // What the shop never changed is said too: another version of the shop may ship something else.
        $held['store'] += array_filter(array_map(static fn (array $rule): mixed => $rule['default'], self::ofTheShop()), static fn (mixed $value): bool => $value !== null);

        foreach ($types as $type) {
            $held["kind:$type->key"] = ['is_active' => $type->is_active, 'sort' => $type->sort];
        }
        foreach (ProfileName::query()->orderBy('id')->get() as $name) {
            $types->has($name->type_id) && $held['words:' . $types[$name->type_id]->key]["$name->storefront_country|$name->place|$name->form|$name->locale"] = $name->value;
        }

        return array_filter($held);
    }

    /**
     * Writes these and leaves everything they do not name. A value of null gives the place back to the step above.
     *
     * @param array<string, array<string, mixed>> $values
     */
    public function write(array $values, string $action, ?int $by): void
    {
        $types = $this->types()->keyBy('key');
        foreach ($values as $place => $said) {
            [$kind, $name] = explode(':', $place, 2) + [1 => ''];
            $type = $types->get($name);
            match ($kind) {
                'store' => $this->sheets->writeBeside(scope: 'store', scopeId: 0, country: $name, values: $said, by: $by, action: $action),
                'type' => $type && $this->sheets->writeBeside(scope: 'type', scopeId: $type->id, country: '', values: $said, by: $by, action: $action),
                'kind' => $type?->fill($said)->save(),
                'words' => $type && $this->callIt($type, $said),
            };
        }
    }

    /** @param array<string, string|null> $words */
    private function callIt(ProfileType $type, array $words): void
    {
        foreach ($words as $at => $word) {
            [$country, $place, $form, $locale] = explode('|', $at);
            $this->names->write(type: $type, place: $place, form: $form, locale: $locale, value: $word, country: $country);
        }
    }

    /** @return array<string, array<string, mixed>> the settings of the whole shop, without what people earn */
    private static function ofTheShop(): array
    {
        return array_diff_key(ProfileSettingRegistry::at('store'), ProfileSettingRegistry::ofTheCommission());
    }

    /** @return Collection<int, ProfileType> */
    private function types(): Collection
    {
        return ProfileType::query()->orderBy('sort')->orderBy('id')->get()->keyBy('id');
    }
}
