<?php

namespace App\Services\Odoo\Trade\Catalogue;

use App\Enums\Odoo\OdooDomain;
use App\Models\Attribute;
use App\Models\Category;
use App\Models\Color;
use App\Models\Odoo\TradeQuestion;
use App\Models\Product;
use App\Services\Odoo\Contracts\OdooWrite;
use App\Services\Odoo\Contracts\TellsOdoo;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Data\ShopEvent;
use App\Services\Odoo\Trade\FieldMerge;
use App\Services\Odoo\Trade\RemoteValue;
use App\Services\Odoo\Trade\Step;
use App\Services\Odoo\Trade\TellsInSteps;
use App\Services\Odoo\Trade\TradeDoor;
use App\Services\Storefront\StorefrontCatalog;
use Generator;

/**
 * Tells Odoo of an article: its category, its attributes, the article, then each variant tied by the values it stands for.
 *
 * An article that may already be there is not made a second time: codes found in Odoo without a link wait for a person. Nothing is ever deleted there, only archived.
 */
final class TellsCatalogue implements TellsOdoo
{
    use TellsInSteps;

    public const PRODUCT_CHANGED = 'product.changed';

    public const PRODUCT_GONE = 'product.gone';

    public const CATEGORY_CHANGED = 'category.changed';

    /** Who took an article out of use, so that only the same side brings it back. */
    public const IN_USE = 'in_use';

    public const ARCHIVED_HERE = 'by_the_shop';

    public const ARCHIVED_THERE = 'by_odoo';

    private const DOMAIN = OdooDomain::Catalogue;

    public function __construct(
        private readonly TradeDoor $door,
        private readonly LinesOfAProduct $lines,
        private readonly OdooTemplates $templates,
        private readonly ProductFacts $facts,
        private readonly Pictures $pictures,
    ) {
    }

    public function domain(): OdooDomain
    {
        return self::DOMAIN;
    }

    public function hears(): array
    {
        return [self::PRODUCT_CHANGED, self::PRODUCT_GONE, self::CATEGORY_CHANGED];
    }

    public function steps(OdooScope $scope, ShopEvent $event): iterable
    {
        if (!$this->door->isOpen(scope: $scope, domain: self::DOMAIN)) {
            return;
        }
        if ($event->name === self::CATEGORY_CHANGED) {
            yield from $this->renameCategory(scope: $scope, id: (int) $event->of->id);

            return;
        }
        $product = Product::withoutGlobalScopes()->find($event->of->id);
        if ($product === null) {
            yield from $this->archive(scope: $scope, of: self::ref($event->of->id));

            return;
        }
        if ($this->isTold(scope: $scope, product: $product)) {
            yield from $this->tell(scope: $scope, product: $product);
        }
    }

    /** Goods of outside sellers are theirs, and goods of another market are of another scope. */
    public function isTold(OdooScope $scope, Product $product): bool
    {
        $country = (string) ($product->{StorefrontCatalog::COLUMN} ?? '');

        return ($product->added_by !== 'seller' || $this->door->isOn(scope: $scope, domain: self::DOMAIN, setting: 'goods_of_sellers'))
            && ($scope->storefrontCountry === '' || $country === '' || $country === $scope->storefrontCountry);
    }

    public static function ref(int|string $productId, string $line = ''): LocalRef
    {
        return new LocalRef(type: 'product', id: (string) $productId, line: $line);
    }

    /** @return Generator<int, OdooWrite> */
    private function tell(OdooScope $scope, Product $product): Generator
    {
        $lines = $this->lines->of($product);
        if ($lines === null) {
            $this->refuse(scope: $scope, product: $product, reason: 'a_variant_cannot_be_read');

            return;
        }
        $template = $this->door->links->remoteOf(scope: $scope, local: self::ref($product->id), model: OdooTemplates::TEMPLATE);
        $isNew = $template === null;
        if ($isNew && $this->mayAlreadyBeThere(scope: $scope, product: $product, lines: $lines)) {
            return;
        }
        $category = yield from $this->category(scope: $scope, id: ProductFacts::categoryOf($product));
        $values = yield from $this->attributes(scope: $scope, lines: $lines);
        if ($values === null) {
            return;
        }
        $template = $isNew
            ? yield from $this->create(scope: $scope, product: $product, lines: $lines, values: $values, category: $category)
            : yield from $this->change(scope: $scope, product: $product, template: $template, lines: $lines, values: $values);
        if ($template === null) {
            return;
        }
        yield from $this->variants(scope: $scope, product: $product, template: $template, lines: $lines, values: $values, isNew: $isNew);
        yield from $this->names(scope: $scope, product: $product, template: $template);
        yield from $this->pictures->tell(scope: $scope, product: $product, template: $template);
    }

    /** @param list<Line> $lines */
    private function mayAlreadyBeThere(OdooScope $scope, Product $product, array $lines): bool
    {
        $codes = array_values(array_unique(array_filter([$product->code, ...array_map(static fn (Line $line): ?string => $line->sku, $lines)])));
        $found = [];
        foreach ([['default_code', $codes], ['barcode', array_values(array_filter([(string) $product->barcode]))]] as [$field, $sought]) {
            if ($sought === []) {
                continue;
            }
            $where = [[$field, 'in', $sought], ['active', 'in', [true, false]]];
            foreach ($this->door->odoo->all(scope: $scope, model: OdooTemplates::VARIANT, where: $where, fields: ['display_name', 'default_code', 'barcode', 'product_tmpl_id']) as $variant) {
                $found[RemoteValue::id(record: $variant, field: 'product_tmpl_id') ?? 0] ??= ['id' => RemoteValue::id(record: $variant, field: 'product_tmpl_id'), 'name' => RemoteValue::text(record: $variant, field: 'display_name'), 'by' => $field];
            }
        }
        $of = self::ref($product->id);
        if ($found === []) {
            return false;
        }
        ksort($found);
        $details = ['remote' => array_values($found)];
        $reason = 'its_code_is_already_in_odoo';
        if ($this->door->questions->whatToDoWith(scope: $scope, remote: null, local: $of, reason: $reason, details: $details) === 'create') {
            return false;
        }
        $this->door->questions->ask(scope: $scope, domain: self::DOMAIN, kind: TradeQuestion::KIND_TIE, reason: $reason, local: $of, label: (string) $product->getRawOriginal('name'), details: $details);

        return true;
    }

    /**
     * @param list<Line> $lines
     * @param array<string, array<string, array{0: int, 1: int}>> $values
     * @return Generator<int, OdooWrite, mixed, RemoteRef|null>
     */
    private function create(OdooScope $scope, Product $product, array $lines, array $values, ?RemoteRef $category): Generator
    {
        $isDigital = $product->product_type === 'digital';
        $unit = $isDigital ? null : $this->door->links->remoteOf(scope: $scope, local: new LocalRef(type: 'unit', id: (string) $product->unit), model: 'uom.uom');
        if (!$isDigital && $unit === null) {
            $this->refuse(scope: $scope, product: $product, reason: 'its_unit_is_not_tied', details: ['unit' => (string) $product->unit]);

            return null;
        }
        $of = self::ref($product->id);
        $facts = array_filter($this->facts->ofTheShop(scope: $scope, product: $product), static fn (?string $value): bool => $value !== null);
        if (!$this->door->odoo->has(scope: $scope, model: OdooTemplates::TEMPLATE, fields: ['hs_code'])) {
            unset($facts['customs_code']);
        }
        // The unit Odoo weighs in is read with the variant, which is where the weight is then written.
        unset($facts['weight']);
        $reference = '[' . $this->door->names->referenceOf(scope: $scope, local: $of) . ']';
        $hasPurchaseUnit = $unit !== null && $this->door->odoo->has(scope: $scope, model: OdooTemplates::TEMPLATE, fields: ['uom_po_id']);
        $template = yield from $this->step(scope: $scope, step: Step::create(
            name: 'catalogue.create_product',
            of: $of,
            values: [
                ...ProductFacts::asOdooWritesThem($facts),
                ...$this->templates->kind(scope: $scope, isDigital: $isDigital),
                ...($category === null ? [] : ['categ_id' => $category->id]),
                ...($unit === null ? [] : ['uom_id' => $unit->id]),
                ...($hasPurchaseUnit ? ['uom_po_id' => $unit->id] : []),
                'company_id' => $scope->companyId,
                'description' => $reference,
                'sale_ok' => true,
                ...self::attributeLines(lines: $lines, values: $values),
            ],
            // The brackets end the number: the reference of product 5 is no beginning of that of product 55.
            foundBy: [['description', 'ilike', $reference], ['active', 'in', [true, false]]],
            sameWhen: ['company_id' => $scope->companyId],
        ));
        if ($template !== null) {
            $this->door->agree(scope: $scope, local: $of, remote: $template, agreed: [...$facts, ...($category === null ? [] : ['category' => (string) $category->id]), 'archive' => self::IN_USE, 'stocked' => $isDigital ? '0' : '1']);
            $this->door->questions->close(scope: $scope, remote: null, local: $of);
        }

        return $template;
    }

    /**
     * @param list<Line> $lines
     * @param array<string, array<string, array{0: int, 1: int}>> $values
     * @return Generator<int, OdooWrite, mixed, RemoteRef|null>
     */
    private function change(OdooScope $scope, Product $product, RemoteRef $template, array $lines, array $values): Generator
    {
        $record = $this->door->odoo->one(scope: $scope, ref: $template, fields: $this->templates->fields($scope));
        if ($record === null) {
            $this->refuse(scope: $scope, product: $product, reason: 'it_is_no_longer_in_odoo');

            return null;
        }
        $of = self::ref($product->id);
        $there = $this->facts->ofOdoo(scope: $scope, template: $record);
        if (self::isWeighedByTheVariant($lines)) {
            unset($there['weight']);
        }
        $here = array_intersect_key($this->facts->ofTheShop(scope: $scope, product: $product), $there);
        $told = array_filter($here, fn (string $field): bool => $this->door->tells(scope: $scope, domain: self::DOMAIN, field: "product.{$field}"), ARRAY_FILTER_USE_KEY);
        $merged = FieldMerge::into(
            here: $there,
            there: $told,
            agreed: $this->door->links->lastAgreed(scope: $scope, local: $of, model: OdooTemplates::TEMPLATE),
            decides: $this->door->decides(scope: $scope, domain: self::DOMAIN, group: 'product', offers: 'shop', remote: $template),
        );
        if ($merged->conflicts !== []) {
            $this->door->askAboutConflicts(scope: $scope, domain: self::DOMAIN, merged: $merged, offers: 'shop', remote: $template, local: $of, label: (string) $product->getRawOriginal('name'));
        }
        $write = ProductFacts::asOdooWritesThem($merged->take);
        if (!RemoteValue::yes(record: $record, field: 'active') && $this->wasArchivedHere(scope: $scope, of: $of, model: OdooTemplates::TEMPLATE)) {
            $write['active'] = true;
        }
        $missing = $this->missingAttributes(scope: $scope, template: $template, lines: $lines, values: $values);
        if ($write !== [] || $missing !== []) {
            $done = yield from $this->step(scope: $scope, step: Step::change(name: 'catalogue.change_product', of: $of, on: $template, values: $write + $missing));
            if ($done === null) {
                return null;
            }
        }
        $this->door->agree(scope: $scope, local: $of, remote: $template, agreed: $merged->agreed + (isset($write['active']) ? ['archive' => self::IN_USE] : []));

        return $template;
    }

    /**
     * Ties each variant of Odoo to the one that stands for the same values, writes its code, and archives those the shop no longer has.
     *
     * @param list<Line> $lines
     * @param array<string, array<string, array{0: int, 1: int}>> $values
     * @return Generator<int, OdooWrite>
     */
    private function variants(OdooScope $scope, Product $product, RemoteRef $template, array $lines, array $values, bool $isNew): Generator
    {
        $there = $this->templates->variants(scope: $scope, template: $template->id);
        $meaning = $this->templates->valuesOf(scope: $scope, variants: $there);
        $ofTheLine = [];
        foreach ($lines as $line) {
            $wanted = [];
            foreach ($line->values as $attribute => $value) {
                $wanted[$values[$attribute][$value][0]] = $values[$attribute][$value][1];
            }
            ksort($wanted);
            $ofTheLine[json_encode($wanted)] = $line;
        }
        foreach ($there as $variant) {
            $tied = $this->door->links->localOf(scope: $scope, remote: $variant->ref, type: 'product');
            $stands = $meaning[$variant->ref->id];
            ksort($stands);
            $line = $tied === null
                ? ($ofTheLine[json_encode($stands)] ?? (count($lines) === 1 && count($there) === 1 ? $lines[0] : null))
                : (array_values(array_filter($lines, static fn (Line $line): bool => $line->key === $tied->line))[0] ?? null);
            if ($line !== null) {
                yield from $this->variant(scope: $scope, product: $product, variant: $variant, line: $line, isAlone: count($lines) === 1, isNew: $isNew);
            } elseif ($tied !== null && RemoteValue::yes(record: $variant, field: 'active')) {
                if ((yield from $this->step(scope: $scope, step: Step::change(name: 'catalogue.change_variant', of: $tied, on: $variant->ref, values: ['active' => false]))) === null) {
                    return;
                }
                $this->door->agree(scope: $scope, local: $tied, remote: $variant->ref, agreed: ['archive' => self::ARCHIVED_HERE]);
            }
        }
        $this->agreeOnTheWeight(scope: $scope, product: $product, template: $template, lines: $lines);
    }

    /** Odoo keeps the weight of an article with attributes on each of its variants, and the shop has one for all of them. @param list<Line> $lines */
    private static function isWeighedByTheVariant(array $lines): bool
    {
        return ($lines[0]->values ?? []) !== [];
    }

    /** Once every variant has the weight of the shop, the article has it, which is where a change in Odoo is compared. @param list<Line> $lines */
    private function agreeOnTheWeight(OdooScope $scope, Product $product, RemoteRef $template, array $lines): void
    {
        $weight = $this->facts->ofTheShop(scope: $scope, product: $product)['weight'] ?? null;
        $others = array_filter($lines, fn (Line $line): bool => ($this->door->links->lastAgreed(scope: $scope, local: self::ref(productId: $product->id, line: $line->key), model: OdooTemplates::VARIANT)['weight'] ?? null) !== $weight);
        if ($weight !== null && $others === []) {
            $this->door->agree(scope: $scope, local: self::ref($product->id), remote: $template, agreed: ['weight' => $weight]);
        }
    }

    /** @return Generator<int, OdooWrite> */
    private function variant(OdooScope $scope, Product $product, RemoteRecord $variant, Line $line, bool $isAlone, bool $isNew): Generator
    {
        $of = self::ref(productId: $product->id, line: $line->key);
        $codeField = $line->key === '' ? 'code' : 'variant_sku';
        $here = [$codeField => $line->sku] + ($isAlone ? ['barcode' => trim((string) $product->barcode) ?: null] : []);
        if (($isNew || $line->values !== []) && RemoteValue::text(record: $variant, field: 'weight_uom_name') === ProductFacts::UNIT_OF_WEIGHT) {
            $here += array_intersect_key($this->facts->ofTheShop(scope: $scope, product: $product), ['weight' => true]);
        }
        $told = array_filter($here, fn (string $field): bool => $this->door->tells(scope: $scope, domain: self::DOMAIN, field: "product.{$field}"), ARRAY_FILTER_USE_KEY);
        $merged = FieldMerge::into(
            here: [$codeField => RemoteValue::text(record: $variant, field: 'default_code'), 'barcode' => RemoteValue::text(record: $variant, field: 'barcode'), 'weight' => ProductFacts::weight(RemoteValue::amount(record: $variant, field: 'weight'))],
            there: $told,
            agreed: $this->door->links->lastAgreed(scope: $scope, local: $of, model: OdooTemplates::VARIANT),
            decides: $this->door->decides(scope: $scope, domain: self::DOMAIN, group: 'product', offers: 'shop', remote: $variant->ref),
        );
        if ($merged->conflicts !== []) {
            $this->door->askAboutConflicts(scope: $scope, domain: self::DOMAIN, merged: $merged, offers: 'shop', remote: $variant->ref, local: $of, label: trim($product->getRawOriginal('name') . ' ' . $line->key));
        }
        $write = [];
        foreach ($merged->take as $field => $value) {
            $write[in_array($field, ['barcode', 'weight'], true) ? $field : 'default_code'] = $value;
        }
        if (!$isNew && !RemoteValue::yes(record: $variant, field: 'active') && $this->wasArchivedHere(scope: $scope, of: $of, model: OdooTemplates::VARIANT)) {
            $write['active'] = true;
        }
        if ($write !== [] && (yield from $this->step(scope: $scope, step: Step::change(name: 'catalogue.change_variant', of: $of, on: $variant->ref, values: $write))) === null) {
            return;
        }
        $this->door->agree(scope: $scope, local: $of, remote: $variant->ref, agreed: $merged->agreed + (isset($write['active']) ? ['archive' => self::IN_USE] : []));
    }

    /** What was archived in Odoo itself is not brought back from here. */
    private function wasArchivedHere(OdooScope $scope, LocalRef $of, string $model): bool
    {
        return ($this->door->links->lastAgreed(scope: $scope, local: $of, model: $model)['archive'] ?? null) === self::ARCHIVED_HERE;
    }

    /** @return Generator<int, OdooWrite> */
    private function archive(OdooScope $scope, LocalRef $of): Generator
    {
        $template = $this->door->links->remoteOf(scope: $scope, local: $of, model: OdooTemplates::TEMPLATE);
        if ($template === null || !$this->door->tells(scope: $scope, domain: self::DOMAIN, field: 'product.archive')) {
            return;
        }
        if ((yield from $this->step(scope: $scope, step: Step::change(name: 'catalogue.archive_product', of: $of, on: $template, values: ['active' => false]))) !== null) {
            $this->door->agree(scope: $scope, local: $of, remote: $template, agreed: ['archive' => self::ARCHIVED_HERE]);
        }
    }

    /** The category and those above it, the highest first. @return Generator<int, OdooWrite, mixed, RemoteRef|null> */
    private function category(OdooScope $scope, ?int $id): Generator
    {
        $chain = [];
        while ($id !== null && !isset($chain[$id]) && ($category = Category::withoutGlobalScopes()->find($id)) !== null) {
            $chain[$id] = $category;
            $id = (int) $category->parent_id > 0 ? (int) $category->parent_id : null;
        }
        $parent = null;
        foreach (array_reverse($chain) as $category) {
            $of = new LocalRef(type: 'category', id: (string) $category->id);
            $remote = $this->door->links->remoteOf(scope: $scope, local: $of, model: 'product.category');
            if ($remote === null) {
                $name = trim((string) $category->getRawOriginal('name'));
                $same = ['name' => $name] + ($parent === null ? [] : ['parent_id' => $parent->id]);
                $remote = yield from $this->step(scope: $scope, step: Step::create(
                    name: 'catalogue.create_category', of: $of, values: $same, foundBy: [['name', '=', $name], ['parent_id', '=', $parent->id ?? false]], sameWhen: $same,
                ));
                if ($remote === null) {
                    return null;
                }
                $this->door->agree(scope: $scope, local: $of, remote: $remote, agreed: ['name' => $name]);
            }
            $parent = $remote;
        }

        return $parent;
    }

    /** @return Generator<int, OdooWrite> */
    private function renameCategory(OdooScope $scope, int $id): Generator
    {
        $of = new LocalRef(type: 'category', id: (string) $id);
        $remote = $this->door->links->remoteOf(scope: $scope, local: $of, model: 'product.category');
        $category = $remote === null ? null : Category::withoutGlobalScopes()->find($id);
        $record = $category === null ? null : $this->door->odoo->one(scope: $scope, ref: $remote, fields: ['name']);
        if ($record === null || !$this->door->tells(scope: $scope, domain: self::DOMAIN, field: 'category.name')) {
            return;
        }
        $merged = FieldMerge::into(
            here: ['name' => RemoteValue::text(record: $record, field: 'name')],
            there: ['name' => trim((string) $category->getRawOriginal('name'))],
            agreed: $this->door->links->lastAgreed(scope: $scope, local: $of, model: 'product.category'),
            decides: $this->door->decides(scope: $scope, domain: self::DOMAIN, group: 'category', offers: 'shop', remote: $remote),
        );
        if ($merged->conflicts !== []) {
            $this->door->askAboutConflicts(scope: $scope, domain: self::DOMAIN, merged: $merged, offers: 'shop', remote: $remote, local: $of, label: (string) $category->getRawOriginal('name'));
        }
        if ($merged->take !== [] && (yield from $this->step(scope: $scope, step: Step::change(name: 'catalogue.change_category', of: $of, on: $remote, values: $merged->take))) === null) {
            return;
        }
        $this->door->agree(scope: $scope, local: $of, remote: $remote, agreed: $merged->agreed);
    }

    /**
     * Every attribute and value the variants stand for, made there where it is missing.
     *
     * @param list<Line> $lines
     * @return Generator<int, OdooWrite, mixed, array<string, array<string, array{0: int, 1: int}>>|null> attribute => value => [the attribute there, the value there]
     */
    private function attributes(OdooScope $scope, array $lines): Generator
    {
        $needed = [];
        foreach ($lines as $line) {
            foreach ($line->values as $attribute => $value) {
                $needed[$attribute][$value] = $value;
            }
        }
        $found = [];
        foreach ($needed as $attribute => $values) {
            $isColour = $attribute === LinesOfAProduct::COLOURS;
            $name = match (true) {
                $isColour => 'Color',
                $attribute === LinesOfAProduct::DIGITAL_KINDS => 'File',
                default => trim((string) Attribute::find($attribute)?->getRawOriginal('name')),
            };
            if ($name === '') {
                return null;
            }
            $of = new LocalRef(type: 'attribute', id: (string) $attribute);
            $remote = $this->door->links->remoteOf(scope: $scope, local: $of, model: 'product.attribute') ?? yield from $this->step(scope: $scope, step: Step::create(
                name: 'catalogue.create_attribute',
                of: $of,
                values: ['name' => $name, 'create_variant' => 'always', 'display_type' => $isColour ? 'color' : 'select'],
                foundBy: [['name', '=', $name], ['create_variant', '=', 'always']],
                sameWhen: ['name' => $name, 'create_variant' => 'always'],
            ));
            if ($remote === null) {
                return null;
            }
            $this->door->agree(scope: $scope, local: $of, remote: $remote, agreed: ['name' => $name]);
            $colours = $isColour ? Color::whereIn('code', array_keys($values))->pluck('name', 'code')->all() : [];
            foreach ($values as $value) {
                $valueRef = new LocalRef(type: 'attribute_value', id: (string) $attribute, line: (string) $value);
                $text = (string) ($colours[$value] ?? $value);
                $same = ['name' => $text, 'attribute_id' => $remote->id];
                $remoteValue = $this->door->links->remoteOf(scope: $scope, local: $valueRef, model: 'product.attribute.value') ?? yield from $this->step(scope: $scope, step: Step::create(
                    name: 'catalogue.create_attribute_value', of: $valueRef, values: $same + ($isColour ? ['html_color' => $value] : []), foundBy: [['name', '=', $text], ['attribute_id', '=', $remote->id]], sameWhen: $same,
                ));
                if ($remoteValue === null) {
                    return null;
                }
                $this->door->agree(scope: $scope, local: $valueRef, remote: $remoteValue, agreed: ['name' => $text]);
                $found[$attribute][$value] = [$remote->id, $remoteValue->id];
            }
        }

        return $found;
    }

    /** @param list<Line> $lines @param array<string, array<string, array{0: int, 1: int}>> $values @return array<string, mixed> */
    private static function attributeLines(array $lines, array $values): array
    {
        $commands = [];
        foreach ($values as $ofOne) {
            $commands[] = [0, 0, ['attribute_id' => array_values($ofOne)[0][0], 'value_ids' => [[6, 0, array_column(array_values($ofOne), 1)]]]];
        }

        return $commands === [] ? [] : ['attribute_line_ids' => $commands];
    }

    /**
     * Values the shop has and the article there does not. A value the shop no longer has stays: taking it away would delete variants that were sold.
     *
     * @param list<Line> $lines
     * @param array<string, array<string, array{0: int, 1: int}>> $values
     * @return array<string, mixed>
     */
    private function missingAttributes(OdooScope $scope, RemoteRef $template, array $lines, array $values): array
    {
        if ($values === [] || !$this->door->tells(scope: $scope, domain: self::DOMAIN, field: 'product.variants')) {
            return [];
        }
        $there = [];
        foreach ($this->door->odoo->all(scope: $scope, model: 'product.template.attribute.line', where: [['product_tmpl_id', '=', $template->id]], fields: ['attribute_id', 'value_ids']) as $line) {
            $there[RemoteValue::id(record: $line, field: 'attribute_id')] = [$line->ref->id, RemoteValue::ids(record: $line, field: 'value_ids')];
        }
        $commands = [];
        foreach ($values as $ofOne) {
            $attribute = array_values($ofOne)[0][0];
            $wanted = array_column(array_values($ofOne), 1);
            if (!isset($there[$attribute])) {
                $commands[] = [0, 0, ['attribute_id' => $attribute, 'value_ids' => [[6, 0, $wanted]]]];
            } elseif (($new = array_values(array_diff($wanted, $there[$attribute][1]))) !== []) {
                $commands[] = [1, $there[$attribute][0], ['value_ids' => array_map(static fn (int $value): array => [4, $value], $new)]];
            }
        }

        return $commands === [] ? [] : ['attribute_line_ids' => $commands];
    }

    /** The name in the other languages of the shop, where somebody named which language of Odoo is which. @return Generator<int, OdooWrite> */
    private function names(OdooScope $scope, Product $product, RemoteRef $template): Generator
    {
        $languages = $this->door->policy->setting(scope: $scope, domain: self::DOMAIN, name: 'languages');
        if (!is_array($languages) || $languages === [] || !$this->door->tells(scope: $scope, domain: self::DOMAIN, field: 'product.name_in_other_languages')) {
            return;
        }
        $of = self::ref($product->id);
        $agreed = $this->door->links->lastAgreed(scope: $scope, local: $of, model: OdooTemplates::TEMPLATE);
        $names = $new = [];
        foreach ($product->translations()->withoutGlobalScopes()->where('key', 'name')->whereIn('locale', array_keys($languages))->pluck('value', 'locale') as $locale => $name) {
            if (trim((string) $name) !== '' && ($agreed["name:{$locale}"] ?? null) !== trim((string) $name)) {
                $names[$languages[$locale]] = $new["name:{$locale}"] = trim((string) $name);
            }
        }
        if ($names !== [] && (yield from $this->step(scope: $scope, step: Step::change(name: 'catalogue.name_product', of: $of, on: $template, values: ['field_name' => 'name', 'translations' => $names]))) !== null) {
            $this->door->agree(scope: $scope, local: $of, remote: $template, agreed: $new);
        }
    }

    /** @param array<string, mixed> $details */
    private function refuse(OdooScope $scope, Product $product, string $reason, array $details = []): void
    {
        $this->door->questions->ask(
            scope: $scope, domain: self::DOMAIN, kind: TradeQuestion::KIND_REFUSED, reason: $reason, local: self::ref($product->id), label: (string) $product->getRawOriginal('name'), details: $details,
        );
    }
}
