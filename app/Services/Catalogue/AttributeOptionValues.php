<?php

namespace App\Services\Catalogue;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The option values an operator recorded for an attribute, for a product form to offer instead of free text (B-18).
 *
 * The values of an attribute live inside each product's `choice_options` JSON and are typed by hand, so one size is spelled three ways
 * across three products. This reads the list recorded once per attribute, and the forms offer it beside the field they already have.
 *
 * **A market's own values come first and values with no market follow**, so a shop whose values are the same everywhere records one row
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
        $key = $attribute . '|' . ($market ?? '-');

        if (array_key_exists($key, $this->answers)) {
            return $this->answers[$key];
        }

        $rows = DB::table(self::TABLE)
            ->where('attribute_id', $attribute)
            ->where('is_active', true)
            ->where(function ($query) use ($market): void {
                $query->whereNull('market');

                if ($market !== null) {
                    $query->orWhere('market', $market);
                }
            })
            // The market's own row before the market-less one, so a value recorded for both is listed in the market's own spelling.
            ->orderByRaw('case when market is null then 1 else 0 end')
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

    /** Forgets what was read, for a console run or a test that records a value mid-process. */
    public function forget(): void
    {
        $this->answers = [];
        $this->usable = null;
    }

    private function normalisedMarket(?string $market): ?string
    {
        $market = strtoupper(trim((string) $market));

        return $market === '' ? null : $market;
    }
}
