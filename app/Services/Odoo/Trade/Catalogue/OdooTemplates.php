<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Trade\RemoteValue;

/** The articles of Odoo as the three releases keep them: which fields there are, and what a template and its variants say. */
final readonly class OdooTemplates
{
    public const TEMPLATE = 'product.template';

    public const VARIANT = 'product.product';

    private const EVEN_ARCHIVED = ['active', 'in', [true, false]];

    public function __construct(private ReadsOdoo $odoo)
    {
    }

    /** @return list<string> */
    public function fields(OdooScope $scope): array
    {
        return [
            'name', 'active', 'sale_ok', 'type', 'categ_id', 'uom_id', 'weight', 'weight_uom_name', 'company_id', 'currency_id', 'description',
            ...array_filter(['detailed_type', 'is_storable', 'hs_code'], fn (string $field): bool => $this->odoo->has(scope: $scope, model: self::TEMPLATE, fields: [$field])),
        ];
    }

    /** What the shop's kind of goods is called there. @return array<string, mixed> */
    public function kind(OdooScope $scope, bool $isDigital): array
    {
        $follows = $this->odoo->has(scope: $scope, model: 'stock.quant');

        return match (true) {
            $this->odoo->has(scope: $scope, model: self::TEMPLATE, fields: ['detailed_type']) => ['detailed_type' => $isDigital ? 'service' : ($follows ? 'product' : 'consu')],
            $isDigital => ['type' => 'service'],
            $follows && $this->odoo->has(scope: $scope, model: self::TEMPLATE, fields: ['is_storable']) => ['type' => 'consu', 'is_storable' => true],
            default => ['type' => 'consu'],
        };
    }

    /** Whether Odoo counts pieces of it. */
    public function isStocked(RemoteRecord $template): bool
    {
        return RemoteValue::yes(record: $template, field: 'is_storable') || in_array('product', [$template->values['detailed_type'] ?? '', $template->values['type'] ?? ''], true);
    }

    /** @return list<RemoteRecord> */
    public function variants(OdooScope $scope, int $template): array
    {
        return iterator_to_array($this->odoo->all(scope: $scope, model: self::VARIANT, where: [['product_tmpl_id', '=', $template], self::EVEN_ARCHIVED], fields: [
            'display_name', 'default_code', 'barcode', 'active', 'product_template_attribute_value_ids', 'product_tmpl_id',
        ]), false);
    }

    /** The values of attributes each variant stands for. @param list<RemoteRecord> $variants @return array<int, array<int, int>> variant => attribute => value */
    public function valuesOf(OdooScope $scope, array $variants): array
    {
        $ids = array_values(array_unique(array_merge([], ...array_map(static fn (RemoteRecord $variant): array => RemoteValue::ids(record: $variant, field: 'product_template_attribute_value_ids'), $variants))));
        $meaning = [];
        if ($ids !== []) {
            foreach ($this->odoo->all(scope: $scope, model: 'product.template.attribute.value', where: [['id', 'in', $ids]], fields: ['attribute_id', 'product_attribute_value_id']) as $value) {
                $meaning[$value->ref->id] = [RemoteValue::id(record: $value, field: 'attribute_id'), RemoteValue::id(record: $value, field: 'product_attribute_value_id')];
            }
        }
        $read = [];
        foreach ($variants as $variant) {
            $read[$variant->ref->id] = [];
            foreach (RemoteValue::ids(record: $variant, field: 'product_template_attribute_value_ids') as $id) {
                if (isset($meaning[$id][0], $meaning[$id][1])) {
                    $read[$variant->ref->id][$meaning[$id][0]] = $meaning[$id][1];
                }
            }
        }

        return $read;
    }

    /** A set of parts that Odoo delivers as one article and takes from the stock of the parts. */
    public function isAKit(OdooScope $scope, int $template): bool
    {
        return $this->odoo->has(scope: $scope, model: 'mrp.bom', fields: ['type', 'product_tmpl_id'])
            && $this->odoo->count(scope: $scope, model: 'mrp.bom', where: [['product_tmpl_id', '=', $template], ['type', '=', 'phantom']]) > 0;
    }
}
