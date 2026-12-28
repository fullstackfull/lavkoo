<?php

namespace App\Services\SellerCenter;

use App\Services\Address\AddressCountry;
use App\Services\Marketplace\DoorsOfTheShop;
use App\Services\Storefront\StorefrontChoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Locale;

/**
 * The record of what was done in a shop, told as a diary: day by day, in words, and a thing done ten times in a row told once.
 */
class Diary
{
    /** The parts of the record one may ask for, and the first letters of the actions each holds. */
    public const PARTS = [
        'the_whole_diary' => '',
        'products' => 'product.',
        'orders' => 'order.',
        'returns' => 'returns.',
        'inventory' => 'inventory.',
        'automation' => 'seller.automation',
        'team' => 'seller.staff',
        'entries_into_the_account' => 'auth.',
    ];

    /** What the shop calls a thing whose name in the record is longer or a code. */
    private const SHORTER = [
        'seller_automation_rule' => 'rule', 'hide_listing' => 'automation_action_hide_listing', 'publish_listing' => 'automation_action_publish_listing',
        'set_discount' => 'automation_action_set_discount', 'brand_ids' => 'brands', 'category_ids' => 'categories', 'product_ids' => 'products',
    ];

    /** What the record keeps for a machine: which row it was, whose, and who wrote it. The line itself says all three. */
    private const KEPT_FOR_A_MACHINE = ['id', 'seller_id', 'added_by', 'document_id', 'updated_at', 'created_at'];

    private const SWITCHES = ['status', 'is_active'];

    private const ICONS = [
        'auth' => 'key', 'product' => 'catalog', 'inventory' => 'layers', 'order' => 'orders', 'returns' => 'undo', 'payout' => 'bank', 'settlement' => 'bank',
        'fulfilment' => 'package', 'shipping' => 'truck', 'procurement' => 'cart', 'sales_channel' => 'plug', 'catalog' => 'barcode', 'marketplace' => 'shield',
        'commerce' => 'megaphone', 'promotion' => 'marketing', 'coupon' => 'marketing', 'seller' => 'store', 'seller_market_scope' => 'globe',
    ];

    /**
     * @param  array<int, array<string, mixed>>  $entries  newest first, as the trail gives them
     * @return array<string, list<array{what: string, code: ?string, icon: string, who: string, as: string, times: int, at: Carbon, since: Carbon, about: ?string, changes: list<array{field: string, was: string, is: ?string}>}>>
     */
    public function days(array $entries): array
    {
        $days = [];

        foreach ($entries as $entry) {
            $at = Carbon::parse($entry['created_at']);
            $day = $at->toDateString();
            $changes = $this->changesOf($entry);
            $last = array_key_last($days[$day] ?? []);
            $same = $last === null ? null : $days[$day][$last];

            if ($same !== null && $changes === [] && $same['changes'] === [] && $same['key'] === $this->keyOf($entry)) {
                $days[$day][$last]['times']++;
                $days[$day][$last]['since'] = $at;

                continue;
            }

            $days[$day][] = [
                'key' => $this->keyOf($entry),
                ...$this->told((string) $entry['action']),
                'who' => (string) ($entry['actor_name'] ?: translate($entry['actor_type'] ?? 'system')),
                'as' => translate($entry['actor_type'] ?? 'system'),
                'times' => 1,
                'at' => $at,
                'since' => $at,
                'about' => $entry['subject_type'] && !$this->isTheShopItself($entry) ? $this->nameOf($entry['subject_type']) . ' ' . $entry['subject_id'] : null,
                'changes' => $changes,
            ];
        }

        return $days;
    }

    /**
     * What was done, in words. An action no word was written for is told by its code beside a plain sentence and never as if the code were one.
     *
     * @return array{what: string, code: ?string, icon: string}
     */
    public function told(string $action): array
    {
        $key = 'did_' . str_replace('.', '_', $action);
        $words = translateIfKnown($key);
        $icon = self::ICONS[Str::before($action, '.')] ?? 'history';

        return $words === $key
            ? ['what' => translate('something_was_changed'), 'code' => $action, 'icon' => $icon]
            : ['what' => $words, 'code' => null, 'icon' => $icon];
    }

    /** The diary is of one shop, so a line about the whole shop need not name it. */
    private function isTheShopItself(array $entry): bool
    {
        return Str::lower(class_basename($entry['subject_type'])) === 'seller';
    }

    /** @param array<string, mixed> $entry */
    private function keyOf(array $entry): string
    {
        return implode('|', [$entry['action'], $entry['actor_type'], $entry['actor_name'], $entry['subject_type'], $entry['subject_id']]);
    }

    /**
     * @param  array<string, mixed>  $entry
     * @return list<array{field: string, was: string, is: ?string}> what it is now is null where the whole thing is gone
     */
    private function changesOf(array $entry): array
    {
        $before = is_array($entry['before'] ?? null) ? $entry['before'] : [];
        $after = is_array($entry['after'] ?? null) ? $entry['after'] : [];
        $changes = [];
        $isGone = $after === [] && $before !== [];
        $fields = $isGone ? array_intersect(array_keys($before), ['name', 'title', 'reference', 'code', 'status']) : array_keys($before + $after);

        foreach (array_diff($fields, self::KEPT_FOR_A_MACHINE) as $field) {
            [$was, $is] = [$this->saidOf((string) $field, $before[$field] ?? null), $this->saidOf((string) $field, $after[$field] ?? null)];
            if ($was !== $is) {
                $changes[] = ['field' => $this->nameOf((string) $field), 'was' => $was, 'is' => $isGone ? null : $is];
            }
        }

        return $changes;
    }

    private function nameOf(string $name): string
    {
        $name = Str::snake(class_basename($name));
        $name = self::SHORTER[$name] ?? $name;
        $known = translateIfKnown($name);

        return $known === $name ? str_replace('_', ' ', $name) : $known;
    }

    /** A value read with its field: a switch stands on or off, and nobody is meant by the customer nought. */
    private function saidOf(string $field, mixed $value): string
    {
        return match (true) {
            in_array($field, self::SWITCHES, true) && in_array($value, [0, 1, '0', '1'], true) => translate($value ? 'switched_on' : 'switched_off'),
            $field === 'storefront_country' && (string) $value !== '' => StorefrontChoice::nameOf(country: (string) $value),
            $field === 'country' => $this->countryOf((string) $value),
            $field === 'markets' && is_array($value) => implode(translate('list_comma'), array_map(fn (int|string $country): string => $this->countryOf((string) $country), array_is_list($value) ? $value : array_keys($value))),
            $field === 'permissions' && is_array($value) => implode(translate('list_comma'), array_map(static fn (mixed $right): string => DoorsOfTheShop::right(key: (string) $right), $value)),
            $field === 'customer_id' && (int) $value === 0 => '',
            default => $this->valueOf($value),
        };
    }

    private function valueOf(mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' || $value === [] => '',
            is_bool($value) => translate($value ? 'yes' : 'no'),
            is_array($value) => Str::limit($this->listOf($value), 120),
            is_string($value) && preg_match('/^[a-z][a-z_]+$/', $value) === 1 => $this->nameOf($value),
            is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}.*)?$/', $value) === 1 => $this->dayOf(Carbon::parse($value)),
            is_string($value) && preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $value) === 1 => dateForItsReaders(Carbon::parse($value), 'g:i A'),
            is_string($value) && preg_match('/^-?\d+\.\d*0$/', $value) === 1 => rtrim(rtrim($value, '0'), '.'),
            default => Str::limit((string) $value, 80),
        };
    }

    private function countryOf(string $country): string
    {
        $code = AddressCountry::anyCountryIsoCode($country);

        return $code === null ? $country : Locale::getDisplayRegion("-{$code}", app()->getLocale());
    }

    /** The first and the last minute of a day are the day itself. */
    private function dayOf(Carbon $at): string
    {
        return dateForItsReaders($at, in_array($at->format('H:i'), ['00:00', '23:59'], true) ? 'j M Y' : 'j M Y, g:i A');
    }

    /** @param array<int|string, mixed> $values */
    private function listOf(array $values): string
    {
        $told = [];
        foreach ($values as $name => $value) {
            $said = $this->valueOf($value);
            if ($said !== '') {
                $told[] = is_int($name) ? $said : $this->nameOf($name) . ': ' . $said;
            }
        }

        return implode(translate('list_comma'), $told);
    }
}
