<?php

namespace App\Services\Catalogue;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The option values an operator recorded for an attribute, for a product form to offer instead of free text (B-18).
 *
 * The values of an attribute live inside each product's `choice_options` JSON and are typed by hand, so one size is spelled three ways
 * across three products. This reads the list recorded once per attribute, and the forms offer it beside the field they already have.
 *
 * **A market's own values come first and the values offered everywhere follow**, so a shop whose values are the same everywhere records one row
 * per value rather than six, and a shop where Kuwait differs records only Kuwait. A value recorded for both is listed once, in the
 * market's own spelling.
 *
 * **It answers an empty list for everything it does not know** -- the switch off, the table absent, no row for the attribute -- and a form
 * then shows exactly the free-text field it shows today. Nothing here writes, and nothing here refuses a value that is not on the list:
 * the list is a suggestion, because a catalogue that cannot take a new value is a catalogue nobody can extend.
 */
#[Singleton]
final class AttributeOptionValues
{
    public const TABLE = 'attribute_option_values';

    /**
     * What `market` holds for a value offered in every market. The empty string and not NULL, because a unique key over a nullable column
     * stops nothing in MySQL or MariaDB: two `(attribute, NULL, 'XL')` rows both insert, and the one-answer-per-market rule would rest on
     * a check in PHP that two requests can both pass. `products.storefront_country` spells "no market" the same way.
     */
    public const EVERY_MARKET = '';

    /** @var array<string, array<string, string>> answered once per process per key: a product form asks for every attribute it shows */
    private array $answers = [];

    private ?bool $usable = null;

    public function isEnabled(): bool
    {
        return $this->usable ??= (bool) config('gcc.catalog.option_values.enabled', false)
            && Schema::hasTable(self::TABLE);
    }

    /**
     * The values recorded for one attribute, as `value => label`, in the order an operator put them in.
     *
     * @return array<string, string> empty whenever nothing is recorded, which leaves the form as it is today
     */
    public function valuesFor(int|string|null $attributeId, ?string $market = null): array
    {
        $attribute = (int) $attributeId;

        if ($attribute < 1 || !$this->isEnabled()) {
            return [];
        }

        $market = $this->normalisedMarket($market);
        $key = $attribute . '|' . ($market === self::EVERY_MARKET ? '-' : $market);

        if (array_key_exists($key, $this->answers)) {
            return $this->answers[$key];
        }

        $rows = DB::table(self::TABLE)
            ->where('attribute_id', $attribute)
            ->where('is_active', true)
            ->where(function ($query) use ($market): void {
                $query->where('market', self::EVERY_MARKET);

                if ($market !== self::EVERY_MARKET) {
                    $query->orWhere('market', $market);
                }
            })
            // The market's own row before the one offered everywhere, so a value recorded for both is listed in the market's own spelling.
            ->orderByRaw('case when market = ? then 1 else 0 end', [self::EVERY_MARKET])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['value', 'label']);

        $values = [];

        foreach ($rows as $row) {
            $value = trim((string) $row->value);

            if ($value === '' || array_key_exists($value, $values)) {
                continue;
            }

            $values[$value] = trim((string) ($row->label ?? '')) ?: $value;
        }

        return $this->answers[$key] = $values;
    }

    /**
     * Every value on record for these attributes, the ones that are switched off as well: for the pages of the attributes, not for a product form.
     *
     * @param list<int> $attributeIds
     * @return Collection<int, Collection<int, object>> by the id of the attribute, each market's own before the ones offered everywhere
     */
    public function recordedFor(array $attributeIds): Collection
    {
        if (!$this->isEnabled()) {
            return collect();
        }

        return DB::table(self::TABLE)->whereIn('attribute_id', $attributeIds)
            ->orderByRaw('case when market = ? then 1 else 0 end', [self::EVERY_MARKET])->orderBy('sort_order')->orderBy('id')
            ->get(['id', 'attribute_id', 'market', 'value', 'label', 'is_active'])
            ->groupBy('attribute_id');
    }

    /** Forgets what was read, for a console run or a test that records a value mid-process. */
    public function forget(): void
    {
        $this->answers = [];
        $this->usable = null;
    }

    /** The market a question is asked for: a two-letter code, or {@see EVERY_MARKET} when it names none. */
    public function normalisedMarket(?string $market): string
    {
        return strtoupper(trim((string) $market));
    }
}
