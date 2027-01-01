<?php

namespace App\Services\Fulfillment\Centre;

use App\Enums\Fulfillment\HowItIsPaid;
use App\Enums\Fulfillment\RuleFact;
use App\Services\Fulfillment\Decision\Rules\ConditionsOfARule;
use App\Services\Localization\LanguageOfAFolder;
use App\Services\Settings\TablesOfTheShop;
use App\Services\Storefront\ProductCountry;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What may be chosen for a fact of a rule, found by its name. It reads tables of the shop only. Customers are named by their number and never searched for:
 * a list of names is not needed to write a rule.
 */
final readonly class ChoicesOfAFact
{
    private const MOST = 25;

    /** @var array<string, array{0: string, 1: string, 2: string}> the table, its number and its name */
    private const TABLES = [
        'seller' => ['shops', 'seller_id', 'name'],
        'brand' => ['brands', 'id', 'name'],
        'category' => ['categories', 'id', 'name'],
        'product' => ['products', 'id', 'name'],
        'warehouse' => ['warehouses', 'id', 'name'],
        'legal_entity' => ['legal_entities', 'id', 'legal_name'],
        'governorate' => ['address_regions', 'id', 'name_ar'],
        'city' => ['address_cities', 'id', 'name_ar'],
        'centre' => ['geo_places', 'id', 'name'],
        'district' => ['geo_places', 'id', 'name'],
        'village' => ['geo_places', 'id', 'name'],
        'influencer_shop' => ['public_profiles', 'id', 'slug'],
        'currency' => ['currencies', 'code', 'name'],
        'cash_currency' => ['currencies', 'code', 'name'],
    ];

    public function __construct(private TablesOfTheShop $tables, private CompaniesOfTheShop $companies)
    {
    }

    /** Nothing can be offered, so what is typed is taken as it is. */
    public static function isTyped(RuleFact $fact): bool
    {
        return in_array($fact, [
            RuleFact::Branch, RuleFact::Supplier, RuleFact::Customer, RuleFact::CustomerGroup, RuleFact::Postcode, RuleFact::Area, RuleFact::Sku, RuleFact::StockKind, RuleFact::GoodsKind,
            RuleFact::DeliveryPolicy, RuleFact::Channel,
        ], true);
    }

    /** What a real parcel cannot say yet ({@see \App\Services\Fulfillment\Decision\Parcels\ParcelsOfGoods}), as the word for it: a rule that asks for it gives the parcel to nobody. */
    public static function whatIsNotKnownYet(RuleFact $fact): ?string
    {
        return match ($fact) {
            RuleFact::Branch, RuleFact::InfluencerShop, RuleFact::Speed, RuleFact::DeliveryPolicy, RuleFact::Area, RuleFact::LongestSide, RuleFact::GoodsKind => 'a_parcel_does_not_say_this_yet',
            RuleFact::CustomerGroup => 'customers_have_no_groups_yet',
            default => null,
        };
    }

    /** @return list<array{id: string, name: string}> */
    public function find(RuleFact $fact, string $asked): array
    {
        if (isset(self::TABLES[$fact->value])) {
            return $this->inTheTable($fact, $asked);
        }
        $asked = mb_strtolower($asked);
        $found = array_filter($this->few($fact), static fn (string $name, string|int $id): bool => $asked === '' || str_contains(mb_strtolower($name . ' ' . $id), $asked), ARRAY_FILTER_USE_BOTH);

        return self::listed(array_slice($found, 0, self::MOST, true));
    }

    /** @param list<string> $ids @return array<string, string> each with its name, or with itself where it has none */
    public function named(RuleFact $fact, array $ids): array
    {
        $known = isset(self::TABLES[$fact->value])
            ? ($this->table($fact)?->whereIn(self::TABLES[$fact->value][1], $ids)->pluck($this->nameColumn($fact), self::TABLES[$fact->value][1])->all() ?? [])
            : $this->few($fact);

        return array_combine($ids, array_map(static fn (string $id): string => (string) ($known[$id] ?? $id), $ids));
    }

    /** @return list<array{id: string, name: string}> */
    private function inTheTable(RuleFact $fact, string $asked): array
    {
        [, $key] = self::TABLES[$fact->value];
        $name = $this->nameColumn($fact);
        $like = '%' . addcslashes($asked, '%_\\') . '%';
        $rows = $this->table($fact)
            ?->when($asked !== '', static fn (Builder $query): Builder => $query->where(static fn (Builder $either): Builder => $either->where($name, 'like', $like)->orWhere($key, $asked)))
            ->orderBy($name)->limit(self::MOST)->pluck($name, $key)->all() ?? [];

        return self::listed($rows);
    }

    private function table(RuleFact $fact): ?Builder
    {
        [$table] = self::TABLES[$fact->value];

        return $this->tables->has($table) ? DB::table($table) : null;
    }

    /** A place has a name for who reads Arabic and one for everybody else. */
    private function nameColumn(RuleFact $fact): string
    {
        $column = self::TABLES[$fact->value][2];

        return $column === 'name_ar' && !LanguageOfAFolder::isArabic(app()->getLocale()) ? 'name_en' : $column;
    }

    /** @return array<string|int, string> the choices of a fact that has only a few */
    private function few(RuleFact $fact): array
    {
        return match ($fact) {
            RuleFact::Market => array_combine(ProductCountry::offered(), array_map(static fn (string $code): string => ProductCountry::label(country: $code), ProductCountry::offered())),
            RuleFact::FromCountry, RuleFact::ToCountry, RuleFact::SuppliedFrom => NameOfACountry::all(),
            RuleFact::IsAbroad, RuleFact::IsMixed => ['1' => translate('yes'), '0' => translate('no')],
            RuleFact::Payment => array_combine(array_column(HowItIsPaid::cases(), 'value'), array_map(static fn (HowItIsPaid $how): string => translate($how->labelKey()), HowItIsPaid::cases())),
            RuleFact::Speed => ['normal' => translate('speed_normal'), 'fast' => translate('speed_fast'), 'scheduled' => translate('speed_scheduled')],
            RuleFact::Weekday => array_combine(range(1, 7), array_map(static fn (int $day): string => now()->isoWeekday($day)->translatedFormat('l'), range(1, 7))),
            RuleFact::HeldBy => [ConditionsOfARule::OF_THE_SHOP => translate('a_place_of_the_shop')] + $this->accounts(),
            default => [],
        };
    }

    /** @return array<string, string> */
    private function accounts(): array
    {
        $names = [];
        foreach ($this->companies->all() as $company) {
            foreach ($company['accounts'] as $account) {
                $names[$account['standing']->account->key()] = $account['standing']->name();
            }
        }

        return $names;
    }

    /** @return list<array{id: string, name: string}> */
    private static function listed(array $names): array
    {
        return array_map(static fn (string|int $id, ?string $name): array => ['id' => (string) $id, 'name' => $name ?: (string) $id], array_keys($names), array_values($names));
    }
}
