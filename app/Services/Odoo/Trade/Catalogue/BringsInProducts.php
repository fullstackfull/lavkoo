<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Enums\Odoo\OdooDomain;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Color;
use App\Models\Product;
use App\Services\Catalog\ProductCodeScope;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\TradeDoor;
use App\Services\ProductService;
use App\Services\Storefront\StorefrontCatalog;

/**
 * Makes a product of the shop out of an article of Odoo: hidden, without pieces and without a price, until a person has written its page and shows it.
 *
 * `draft` works out everything and writes nothing, so that the preview and the import answer the same.
 */
final readonly class BringsInProducts
{
    private const LONGEST_NAME = 191;

    private const A_BARCODE = '/^[a-zA-Z0-9\-]{1,64}$/';

    public function __construct(
        private TradeDoor $door,
        private OdooTemplates $templates,
        private LinesOfAProduct $words,
        private ProductService $products,
        private ProductCodeScope $codes,
    ) {
    }

    /**
     * @param list<RemoteRecord> $variants
     * @return array{category: int, unit: string, name: string, code: string|null, barcode: string|null, attributes: list<array{key: string|null, name: string, options: list<string>}>, variation: list<array<string, mixed>>, lines: array<int, string>}|string the reason why it cannot be brought in
     */
    public function draft(OdooScope $scope, RemoteRecord $template, array $variants): array|string
    {
        $variants = array_values(array_filter($variants, static fn (RemoteRecord $variant): bool => RemoteValue::yes(record: $variant, field: 'active')));
        $category = $this->categoryFor(scope: $scope, template: $template);
        $unit = $this->door->links->localOf(scope: $scope, remote: new RemoteRef(model: 'uom.uom', id: RemoteValue::id(record: $template, field: 'uom_id') ?? 0), type: 'unit');
        $name = RemoteValue::text(record: $template, field: 'name') ?? '';
        $refusal = match (true) {
            $scope->storefrontCountry === '' && StorefrontCatalog::columnReady() => 'the_scope_names_no_market',
            RemoteValue::text(record: $template, field: 'type') === 'combo' => 'it_is_a_choice_of_several_articles',
            in_array('service', [$template->values['type'] ?? '', $template->values['detailed_type'] ?? ''], true) => 'a_service_is_not_goods',
            $this->templates->isAKit(scope: $scope, template: $template->ref->id) => 'it_is_a_set_of_parts',
            $name === '' || mb_strlen($name) > self::LONGEST_NAME => 'its_name_does_not_fit',
            $variants === [] => 'it_has_no_variant_in_use',
            $category === null => 'its_category_is_not_tied',
            $unit === null => 'its_unit_is_not_tied',
            default => null,
        };
        if ($refusal !== null) {
            return $refusal;
        }
        $choices = $this->choices(scope: $scope, variants: $variants);
        if ($choices === null) {
            return 'a_variant_cannot_be_read';
        }
        $codes = array_filter(array_map(static fn (RemoteRecord $variant): ?string => RemoteValue::text(record: $variant, field: 'default_code'), $variants));
        if (count(array_unique($codes)) !== count($codes) || array_filter($codes, fn (string $code): bool => $this->codes->isCodeTaken(code: $code, country: $scope->storefrontCountry ?: null)) !== []) {
            return 'its_code_is_not_the_only_one';
        }
        $isAlone = $choices['attributes'] === [];
        $barcode = $isAlone ? RemoteValue::text(record: $variants[0], field: 'barcode') : null;

        return [
            'category' => $category,
            'unit' => $unit->id,
            'name' => $name,
            'code' => $isAlone ? ($codes[0] ?? null) : null,
            'barcode' => $barcode !== null && preg_match(self::A_BARCODE, $barcode) === 1 ? $barcode : null,
            'attributes' => $choices['attributes'],
            'variation' => $isAlone ? [] : array_map(static fn (RemoteRecord $variant): array => [
                'type' => $choices['lines'][$variant->ref->id], 'price' => 0, 'sku' => (string) RemoteValue::text(record: $variant, field: 'default_code'), 'qty' => 0,
            ], $variants),
            'lines' => $choices['lines'],
        ];
    }

    /** @param array<string, mixed> $draft */
    public function create(OdooScope $scope, RemoteRecord $template, array $draft): Product
    {
        $country = $scope->storefrontCountry ?: null;
        $row = $this->products->newRowOfASheet(
            cells: ['name' => $draft['name'], 'category_id' => 0, 'unit' => $draft['unit'], 'minimum_order_qty' => 1, 'unit_price' => 0, 'discount_type' => 'flat', 'status' => 0],
            addedBy: 'admin', ownerId: $this->door->number(scope: $scope, domain: OdooDomain::Catalogue, setting: 'products_belong_to') ?? 1, shopId: 0, country: $country,
            code: $draft['code'] ?? $this->products->getUniqueProductSKUCode(country: $country),
        );
        $weight = RemoteValue::text(record: $template, field: 'weight_uom_name') === 'kg' ? RemoteValue::amount(record: $template, field: 'weight') : null;
        $product = new Product();
        $product->forceFill([
            ...$row,
            ...CategoryOfAProduct::columns(Category::withoutGlobalScopes()->findOrFail($draft['category'])),
            ...$this->choicesHere($draft['attributes']),
            'variation' => json_encode($draft['variation']),
            'color_image' => json_encode([]),
            'product_type' => 'physical',
            'barcode' => $draft['barcode'],
            ...($weight === null ? [] : ['weight_grams' => ProductFacts::grams($weight) ?: null]),
            ...(($customsCode = RemoteValue::text(record: $template, field: 'hs_code')) === null ? [] : ['hs_code' => $customsCode]),
            ...($country === null || !StorefrontCatalog::columnReady() ? [] : [StorefrontCatalog::COLUMN => $country]),
        ])->save();
        $this->products->finishTheProductsOfASheet(productIds: [$product->id], taxes: ['']);

        return $product;
    }

    private function categoryFor(OdooScope $scope, RemoteRecord $template): ?int
    {
        $remote = RemoteValue::id(record: $template, field: 'categ_id');
        $local = $remote === null ? null : $this->door->links->localOf(scope: $scope, remote: new RemoteRef(model: 'product.category', id: $remote), type: 'category');
        $id = $local === null ? $this->door->number(scope: $scope, domain: OdooDomain::Catalogue, setting: 'category_for_new') : (int) $local->id;

        return $id !== null && Category::withoutGlobalScopes()->whereKey($id)->exists() ? $id : null;
    }

    /**
     * The choices the variants differ by, and the word of each variant as the shop writes it.
     *
     * @param list<RemoteRecord> $variants
     * @return array{attributes: list<array{key: string|null, name: string, options: list<string>}>, lines: array<int, string>}|null
     */
    private function choices(OdooScope $scope, array $variants): ?array
    {
        $values = $this->templates->valuesOf(scope: $scope, variants: $variants);
        if (count($variants) === 1) {
            return ['attributes' => [], 'lines' => [$variants[0]->ref->id => '']];
        }
        $attributeIds = array_values(array_unique(array_merge([], ...array_map(array_keys(...), array_values($values)))));
        $names = $this->named(scope: $scope, model: 'product.attribute', ids: $attributeIds);
        $texts = $this->named(scope: $scope, model: 'product.attribute.value', ids: array_values(array_unique(array_merge([], ...array_map(array_values(...), array_values($values))))));
        $colours = $this->coloursAmong(scope: $scope, attributeIds: $attributeIds, values: $values);
        // The shop joins the colour first, and the rest in the order of its choices.
        usort($attributeIds, static fn (int $left, int $right): int => [isset($colours[$right]), $left] <=> [isset($colours[$left]), $right]);
        $options = $lines = [];
        foreach ($variants as $variant) {
            $parts = [];
            foreach ($attributeIds as $attribute) {
                $value = $values[$variant->ref->id][$attribute] ?? null;
                $text = $value === null ? null : ($colours[$attribute][$value] ?? $texts[$value] ?? null);
                if ($text === null || !isset($names[$attribute])) {
                    return null;
                }
                $options[$attribute][$value] = $text;
                $parts[$attribute] = $text;
            }
            $lines[$variant->ref->id] = $parts;
        }
        $choices = [];
        foreach ($attributeIds as $attribute) {
            $choices[isset($colours[$attribute]) ? LinesOfAProduct::COLOURS : (string) $attribute] = array_values($options[$attribute]);
        }
        $words = $this->words->wordsOf($choices);
        if ($words === null || $attributeIds === []) {
            return null;
        }
        $wordOf = [];
        foreach ($words as $word => $chosen) {
            $wordOf[json_encode(array_map(strval(...), array_values($chosen)))] = (string) $word;
        }

        return [
            'attributes' => array_map(static fn (int $attribute): array => [
                'key' => isset($colours[$attribute]) ? LinesOfAProduct::COLOURS : null, 'name' => $names[$attribute], 'options' => array_values($options[$attribute]),
            ], $attributeIds),
            'lines' => array_map(static fn (array $parts): string => $wordOf[json_encode(array_values($parts))], $lines),
        ];
    }

    /** An attribute tied to our colours, where every value of it is a colour the shop has. @param array<int, array<int, int>> $values @return array<int, array<int, string>> attribute => value => code */
    private function coloursAmong(OdooScope $scope, array $attributeIds, array $values): array
    {
        foreach ($attributeIds as $attribute) {
            $local = $this->door->links->localOf(scope: $scope, remote: new RemoteRef(model: 'product.attribute', id: $attribute), type: 'attribute');
            if ($local?->id !== LinesOfAProduct::COLOURS) {
                continue;
            }
            $texts = $this->named(scope: $scope, model: 'product.attribute.value', ids: array_values(array_unique(array_filter(array_column($values, $attribute)))));
            $codes = Color::whereIn('name', array_values($texts))->pluck('code', 'name')->all();

            return count(array_intersect_key(array_flip($texts), $codes)) === count($texts) ? [$attribute => array_map(static fn (string $text): string => $codes[$text], $texts)] : [];
        }

        return [];
    }

    /** @param list<int> $ids @return array<int, string> */
    private function named(OdooScope $scope, string $model, array $ids): array
    {
        $names = [];
        if ($ids !== []) {
            foreach ($this->door->odoo->all(scope: $scope, model: $model, where: [['id', 'in', $ids]], fields: ['name']) as $record) {
                $name = RemoteValue::text(record: $record, field: 'name');
                if ($name !== null) {
                    $names[$record->ref->id] = $name;
                }
            }
        }

        return $names;
    }

    /** @param list<array{key: string|null, name: string, options: list<string>}> $attributes @return array<string, string> */
    private function choicesHere(array $attributes): array
    {
        $colours = $ids = $options = [];
        foreach ($attributes as $attribute) {
            if ($attribute['key'] === LinesOfAProduct::COLOURS) {
                $colours = $attribute['options'];
                continue;
            }
            $here = Attribute::withoutGlobalScopes()->where('name', $attribute['name'])->orderBy('id')->first() ?? Attribute::create(['name' => $attribute['name']]);
            $ids[] = (string) $here->id;
            $options[] = ['name' => 'choice_' . $here->id, 'title' => $attribute['name'], 'options' => $attribute['options']];
        }

        return ['colors' => json_encode($colours), 'attributes' => json_encode($ids), 'choice_options' => json_encode($options)];
    }
}
