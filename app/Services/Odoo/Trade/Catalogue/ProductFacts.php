<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Models\Product;
use App\Services\Odoo\Contracts\LinkBook;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Trade\RemoteValue;

/** The same facts of an article from both sides, in one shape, so that they can be compared. A fact that cannot be compared is left out and never guessed. */
final readonly class ProductFacts
{
    /** An Odoo that weighs in pounds is told and heard no weight. */
    public const UNIT_OF_WEIGHT = 'kg';

    private const GRAMS_IN_A_KILO = '1000';

    /** Odoo keeps weights with two decimals as it comes, so ten grams is the least it can say. */
    private const GRAMS_ODOO_CAN_SAY = 10;

    public function __construct(private LinkBook $links, private OdooTemplates $templates)
    {
    }

    /** @return array<string, string|null> */
    public function ofTheShop(OdooScope $scope, Product $product): array
    {
        $category = self::categoryOf($product);
        $remote = $category === null ? null : $this->links->remoteOf(scope: $scope, local: new LocalRef(type: 'category', id: (string) $category), model: 'product.category');
        $facts = ['name' => trim((string) $product->getRawOriginal('name'))];
        if ($remote !== null) {
            $facts['category'] = (string) $remote->id;
        }
        $grams = (int) $product->weight_grams;
        if ($grams % self::GRAMS_ODOO_CAN_SAY === 0) {
            $facts['weight'] = $grams === 0 ? null : self::kilos($grams);
        }
        $facts['customs_code'] = trim((string) $product->hs_code) ?: null;

        return $facts;
    }

    /** @return array<string, string|null> */
    public function ofOdoo(OdooScope $scope, RemoteRecord $template): array
    {
        $facts = [];
        if (RemoteValue::came(record: $template, field: 'name')) {
            $facts['name'] = RemoteValue::text(record: $template, field: 'name');
        }
        if (RemoteValue::came(record: $template, field: 'categ_id')) {
            $facts['category'] = ($category = RemoteValue::id(record: $template, field: 'categ_id')) === null ? null : (string) $category;
        }
        if (RemoteValue::text(record: $template, field: 'weight_uom_name') === self::UNIT_OF_WEIGHT && ($kilos = $this->templates->weightOf(scope: $scope, template: $template)) !== null) {
            $facts['weight'] = self::weight($kilos);
        }
        if (RemoteValue::came(record: $template, field: 'hs_code')) {
            $facts['customs_code'] = RemoteValue::text(record: $template, field: 'hs_code');
        }

        return $facts;
    }

    /** @param array<string, string|null> $facts @return array<string, mixed> as Odoo is written to */
    public static function asOdooWritesThem(array $facts): array
    {
        $values = [];
        foreach ($facts as $fact => $value) {
            $values[['name' => 'name', 'category' => 'categ_id', 'weight' => 'weight', 'customs_code' => 'hs_code'][$fact]] = match ($fact) {
                'category' => (int) $value,
                default => $value ?? false,
            };
        }

        return $values;
    }

    /** Nought is how Odoo says that there is none. */
    public static function weight(?string $kilos): ?string
    {
        return $kilos !== null && bccomp($kilos, '0', 6) === 1 ? self::plain($kilos) : null;
    }

    /** Whole grams, or null for a weight the shop has no figure for. */
    public static function grams(string $kilos): ?int
    {
        $grams = bcmul($kilos, self::GRAMS_IN_A_KILO, 6);

        return bccomp($grams, bcadd($grams, '0', 0), 6) === 0 ? (int) $grams : null;
    }

    public static function categoryOf(Product $product): ?int
    {
        foreach (['sub_sub_category_id', 'sub_category_id', 'category_id'] as $level) {
            if ((int) $product->{$level} > 0) {
                return (int) $product->{$level};
            }
        }

        return null;
    }

    private static function kilos(int $grams): string
    {
        return self::plain(bcdiv((string) $grams, self::GRAMS_IN_A_KILO, 3));
    }

    private static function plain(string $amount): string
    {
        return str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount;
    }
}
