<?php

namespace Tests\Support\Odoo;

/** Goods and their variants, contacts, currencies, price lists and attachments. */
final class FakeOdooCatalogue extends FakeOdooApp
{
    private const OF_THE_VARIANT = ['default_code', 'barcode', 'standard_price', 'weight'];

    /** A template made for a variant that is on its way gets no second one. */
    private bool $variantIsOnItsWay = false;

    public function defaults(FakeOdooEnv $env, string $model, array $values): array
    {
        return match ($model) {
            'res.partner' => ['active' => true, 'type' => 'contact', 'lang' => 'en_US'],
            'res.currency', 'res.users', 'res.company', 'product.pricelist', 'account.analytic.account' => ['active' => true],
            'product.template' => $this->templateDefaults($env),
            'product.product' => $this->variantDefaults($env, $values),
            'product.attribute' => ['create_variant' => 'always'],
            'product.template.attribute.value' => ['ptav_active' => true],
            'product.pricelist.item' => ['applied_on' => '3_global', 'compute_price' => 'fixed'],
            'product.supplierinfo' => ['currency_id' => $this->db->value('res.company', $env->company(), 'currency_id'), 'delay' => 1, 'min_qty' => 0.0],
            'ir.attachment' => ['type' => 'binary'],
            'uom.uom' => $this->major() < 19 ? ['uom_type' => 'reference'] : ['relative_factor' => 1.0],
            default => [],
        };
    }

    /** @return array<string, mixed> */
    private function templateDefaults(FakeOdooEnv $env): array
    {
        $kind = $this->major() < 18 ? ['detailed_type' => 'consu'] : ['type' => 'consu', 'is_storable' => false];

        return ['active' => true, 'sale_ok' => true, 'purchase_ok' => true, 'list_price' => 1.0, 'invoice_policy' => 'order', 'uom_id' => 1, 'categ_id' => 1, 'tracking' => 'none', ...$kind];
    }

    /** @param array<string, mixed> $values @return array<string, mixed> */
    private function variantDefaults(FakeOdooEnv $env, array $values): array
    {
        if (isset($values['product_tmpl_id'])) {
            return ['active' => true];
        }
        $ofTemplate = array_filter($values, fn (mixed $value, string $name): bool => ($this->db->shape->field('product.product', $name)?->related ?? '') !== '' && $this->db->shape->has('product.template', $name), ARRAY_FILTER_USE_BOTH);
        if (isset($values['lst_price'])) {
            $ofTemplate['list_price'] = $values['lst_price'];
        }
        $this->variantIsOnItsWay = true;
        $template = $this->db->create($env->asRoot(), 'product.template', $ofTemplate);
        $this->variantIsOnItsWay = false;

        return ['active' => true, 'product_tmpl_id' => $template];
    }

    public function made(FakeOdooEnv $env, string $model, int $id): void
    {
        if ($model === 'product.template' && !$this->variantIsOnItsWay) {
            $this->makeVariants($env, $id);
            $this->passOn($env, $id, self::OF_THE_VARIANT);
        } elseif ($model === 'product.product') {
            $this->demandOneBarcode($id);
        } elseif ($model === 'product.template.attribute.line') {
            $this->makeVariants($env, $this->db->value($model, $id, 'product_tmpl_id'), true);
        } elseif ($model === 'product.pricelist.item') {
            $this->demandOneCompanyOfAPrice($id);
        }
    }

    public function changed(FakeOdooEnv $env, string $model, int $id, array $before, array $changed): void
    {
        if ($model === 'product.template') {
            $this->passOn($env, $id, $changed);
        } elseif ($model === 'product.pricelist.item') {
            $this->demandOneCompanyOfAPrice($id);
        } elseif ($model === 'product.template.attribute.line') {
            $this->makeVariants($env, $this->db->value($model, $id, 'product_tmpl_id'), true);
        } elseif ($model === 'product.product') {
            if (in_array('barcode', $changed, true)) {
                $this->demandOneBarcode($id);
            }
            if (in_array('lst_price', $changed, true)) {
                $this->db->set('product.template', $this->template($id), ['list_price' => $this->db->value($model, $id, 'lst_price') - $this->extra($id)]);
            }
        }
    }

    /** What is written on a template with one variant belongs to the variant. @param list<string> $names */
    private function passOn(FakeOdooEnv $env, int $template, array $names): void
    {
        $variants = $this->db->ids('product.product', ['product_tmpl_id' => $template]);
        $row = $this->db->row('product.template', $template);
        $values = array_intersect_key($row, array_flip(array_intersect($names, self::OF_THE_VARIANT)));
        if (count($variants) === 1 && $values !== []) {
            $this->db->write($env->asRoot(), 'product.product', $variants, $values);
        }
    }

    private function demandOneBarcode(int $id): void
    {
        $barcode = $this->db->value('product.product', $id, 'barcode');
        $others = $barcode === false || $barcode === '' ? [] : $this->db->ids('product.product', ['barcode' => $barcode]);
        if (count($others) > 1) {
            $names = array_map(fn (int $product): string => (string) $this->db->raw('product.product', $product, 'name'), $others);
            throw FakeOdooRefusal::invalid("Barcode(s) already assigned:\n\n- Barcode \"{$barcode}\" already assigned to product(s): " . implode($this->major() < 18 ? ', ' : ' and ', $names) . "\n\nNote: products that you don't have access to will not be shown above.");
        }
    }

    /** One variant for each way to choose a value of every attribute. */
    private function makeVariants(FakeOdooEnv $env, int $template, bool $again = false): void
    {
        $ways = [[]];
        foreach ($this->db->ids('product.template.attribute.line', ['product_tmpl_id' => $template]) as $line) {
            $choices = [];
            foreach ($this->db->value('product.template.attribute.line', $line, 'value_ids') as $value) {
                $choices[] = $this->db->first('product.template.attribute.value', ['attribute_line_id' => $line, 'product_attribute_value_id' => $value])
                    ?? $this->db->create($env->asRoot(), 'product.template.attribute.value', ['attribute_line_id' => $line, 'product_attribute_value_id' => $value]);
            }
            $ways = $choices === [] ? $ways : array_merge(...array_map(static fn (array $way): array => array_map(static fn (int $choice): array => [...$way, $choice], $choices), $ways));
        }
        $kept = [];
        foreach ($ways as $way) {
            $kept[] = $this->db->first('product.product', static fn (array $row): bool => $row['product_tmpl_id'] === $template && ($row['product_template_attribute_value_ids'] ?? []) === $way)
                ?? $this->db->create($env->asRoot(), 'product.product', ['product_tmpl_id' => $template, 'product_template_attribute_value_ids' => $way]);
        }
        if (!$again) {
            return;
        }
        foreach (array_diff($this->db->ids('product.product', ['product_tmpl_id' => $template]), $kept) as $gone) {
            $isUsed = $this->db->ids('sale.order.line', ['product_id' => $gone]) !== [] || $this->db->ids('stock.move', ['product_id' => $gone]) !== [] || $this->db->ids('stock.quant', ['product_id' => $gone]) !== [];
            $isUsed ? $this->db->set('product.product', $gone, ['active' => false]) : $this->db->remove('product.product', $gone);
        }
    }

    public function beforeDelete(FakeOdooEnv $env, string $model, int $id): void
    {
        if ($model === 'res.partner' && $this->db->ids('account.move', ['partner_id' => $id]) !== []) {
            throw FakeOdooRefusal::rule('You cannot delete ' . $this->db->label($env, $model, $id) . ' as they are used in Accounting. Archive them instead.');
        }
        if ($model === 'res.partner' && ($this->db->ids('sale.order', ['partner_id' => $id]) !== [] || $this->db->ids('purchase.order', ['partner_id' => $id]) !== [])) {
            throw FakeOdooRefusal::invalid("The operation cannot be completed: another model requires the record being deleted. If possible, archive it instead.\n\nModel: {$model}");
        }
    }

    public function worksOut(FakeOdooEnv $env, string $model, int $id, string $field): mixed
    {
        return match ($model) {
            'product.product' => $this->ofVariant($env, $id, $field),
            'product.template' => $this->ofTemplate($env, $id, $field),
            'res.partner' => $this->ofPartner($id, $field),
            'res.currency' => match ($field) {
                'decimal_places' => $this->decimals($id),
                'rate' => $this->rate($id, $env->company(), $this->db->today()),
                default => self::NOT_MINE,
            },
            'product.category' => $this->ofCategory($env, $id, $field),
            'uom.uom' => $this->ofUnit($env, $id, $field),
            'product.template.attribute.value' => $field === 'display_name' ? $this->attributeWithValue($id) : self::NOT_MINE,
            'product.attribute.value' => $field === 'display_name' ? $this->db->value('product.attribute', $this->db->value($model, $id, 'attribute_id'), 'name') . ': ' . $this->db->value($model, $id, 'name') : self::NOT_MINE,
            'product.pricelist' => $field === 'display_name' ? $this->db->value($model, $id, 'name') . ' (' . $this->db->value('res.currency', $this->db->value($model, $id, 'currency_id'), 'name') . ')' : self::NOT_MINE,
            'ir.attachment' => $this->ofAttachment($id, $field),
            'product.pricelist.item' => $this->major() >= 19 ? $this->ofAPrice($env, $id, $field) : self::NOT_MINE,
            'res.company' => $field === 'country_id' ? $this->db->value($model, $id, $field) : self::NOT_MINE,
            default => self::NOT_MINE,
        };
    }

    /** An article of a company has its price only in a list of that company, and from 19.0 on in one of no company too. */
    private function demandOneCompanyOfAPrice(int $id): void
    {
        $item = $this->db->row('product.pricelist.item', $id);
        $company = $this->companyOfAPrice($item);
        foreach (['product.template' => $item['product_tmpl_id'] ?? false, 'product.product' => $item['product_id'] ?? false] as $model => $article) {
            $ofTheArticle = $article ? $this->db->value('product.template', $model === 'product.product' ? $this->template($article) : $article, 'company_id') : false;
            if ($ofTheArticle && $ofTheArticle !== $company) {
                throw FakeOdooRefusal::rule("Incompatible companies on records:\n- a price of company '" . ($company ? $this->db->value('res.company', $company, 'name') : '') . "' and an article that belongs to another company.");
            }
        }
    }

    /** @param array<string, mixed> $item */
    private function companyOfAPrice(array $item): int|false
    {
        $ofTheList = ($item['pricelist_id'] ?? false) ? $this->db->value('product.pricelist', $item['pricelist_id'], 'company_id') : false;
        $mayBeOfTheArticle = $this->major() >= 19 && ($item['product_tmpl_id'] ?? false);

        return $ofTheList ?: ($mayBeOfTheArticle ? $this->db->value('product.template', $item['product_tmpl_id'], 'company_id') : false) ?: false;
    }

    /** From 19.0 on a price takes its company from its list or else from its article, and its currency from the list or else from that company. Before, both are those of the list. */
    private function ofAPrice(FakeOdooEnv $env, int $id, string $field): mixed
    {
        $item = $this->db->row('product.pricelist.item', $id);

        return match ($field) {
            'company_id' => $this->companyOfAPrice($item),
            'currency_id' => (($item['pricelist_id'] ?? false) ? $this->db->value('product.pricelist', $item['pricelist_id'], 'currency_id') : false)
                ?: $this->db->value('res.company', $this->companyOfAPrice($item) ?: $env->company(), 'currency_id'),
            default => self::NOT_MINE,
        };
    }

    /** From 19.0 on a unit is so many of another unit, and its factor is worked out down to the last of them. */
    private function ofUnit(FakeOdooEnv $env, int $id, string $field): mixed
    {
        if ($field === 'factor' && $this->major() < 19) {
            return self::NOT_MINE;
        }
        $of = $field === 'factor' ? $this->db->raw('uom.uom', $id, 'relative_uom_id') : false;

        return match ($field) {
            'factor' => $this->db->raw('uom.uom', $id, 'relative_factor') * ($of ? $this->db->get($env, 'uom.uom', $of, 'factor') : 1.0),
            'factor_inv' => 1 / $this->db->raw('uom.uom', $id, 'factor'),
            'rounding' => 0.01,
            default => self::NOT_MINE,
        };
    }

    private function ofVariant(FakeOdooEnv $env, int $id, string $field): mixed
    {
        return match ($field) {
            'display_name', 'partner_ref' => $this->nameOfVariant($id),
            'lst_price' => $this->db->raw('product.product', $id, 'list_price') + $this->extra($id),
            'price_extra' => $this->extra($id),
            'combination_indices' => implode(',', $this->db->value('product.product', $id, 'product_template_attribute_value_ids')),
            'product_template_variant_value_ids' => $this->db->value('product.product', $id, 'product_template_attribute_value_ids'),
            // A changed price of the template is a changed variant.
            'write_date' => max($this->db->row('product.product', $id)['write_date'], $this->db->row('product.template', $this->template($id))['write_date']),
            default => self::NOT_MINE,
        };
    }

    private function ofTemplate(FakeOdooEnv $env, int $id, string $field): mixed
    {
        $variants = fn (): array => $this->db->ids('product.product', static fn (array $row): bool => $row['product_tmpl_id'] === $id && $row['active']);
        if (in_array($field, self::OF_THE_VARIANT, true)) {
            return count($variants()) === 1 ? $this->db->get($env, 'product.product', $variants()[0], $field) : $this->db->shape->field('product.template', $field)->empty();
        }

        return match ($field) {
            'display_name' => $this->nameOfTemplate($env, $id),
            'product_variant_ids' => $variants(),
            'product_variant_id' => $variants()[0] ?? false,
            'product_variant_count' => count($variants()),
            'type' => $this->major() < 18 ? $this->db->value('product.template', $id, 'detailed_type') : self::NOT_MINE,
            'currency_id' => $this->db->value('res.company', $env->company(), 'currency_id'),
            'weight_uom_name' => 'kg',
            'purchase_method' => $this->purchasePolicy($id),
            'qty_available', 'virtual_available' => array_sum(array_map(fn (int $variant): float => $this->db->get($env, 'product.product', $variant, $field), $variants())),
            default => self::NOT_MINE,
        };
    }

    private function purchasePolicy(int $template): string
    {
        $written = $this->db->value('product.template', $template, 'purchase_method');

        return $written ?: ($this->major() >= 18 && $this->isService($template) ? 'purchase' : 'receive');
    }

    private function nameOfTemplate(FakeOdooEnv $env, int $id): string
    {
        $code = $this->ofTemplate($env, $id, 'default_code');

        return ($code ? "[{$code}] " : '') . $this->db->value('product.template', $id, 'name');
    }

    private function nameOfVariant(int $id): string
    {
        $code = $this->db->value('product.product', $id, 'default_code');
        $values = [];
        foreach ($this->db->value('product.product', $id, 'product_template_attribute_value_ids') as $value) {
            $line = $this->db->value('product.template.attribute.value', $value, 'attribute_line_id');
            // An attribute with one value tells nothing apart, so it is not in the name.
            if (count($this->db->value('product.template.attribute.line', $line, 'value_ids')) > 1) {
                $values[] = $this->db->raw('product.template.attribute.value', $value, 'name');
            }
        }

        return ($code ? "[{$code}] " : '') . $this->db->raw('product.product', $id, 'name') . ($values === [] ? '' : ' (' . implode(', ', $values) . ')');
    }

    private function attributeWithValue(int $id): string
    {
        return $this->db->value('product.attribute', $this->db->raw('product.template.attribute.value', $id, 'attribute_id'), 'name') . ': ' . $this->db->raw('product.template.attribute.value', $id, 'name');
    }

    private function extra(int $variant): float
    {
        return array_sum(array_map(fn (int $value): float => $this->db->value('product.template.attribute.value', $value, 'price_extra'), $this->db->value('product.product', $variant, 'product_template_attribute_value_ids')));
    }

    private function ofPartner(int $id, string $field): mixed
    {
        $parent = $this->db->value('res.partner', $id, 'parent_id');

        return match ($field) {
            'commercial_partner_id' => $parent && !$this->db->value('res.partner', $id, 'is_company') ? $this->ofPartner($parent, $field) : $id,
            'company_type' => $this->db->value('res.partner', $id, 'is_company') ? 'company' : 'person',
            'display_name' => $parent ? $this->ofPartner($parent, $field) . ', ' . $this->db->value('res.partner', $id, 'name') : ($this->db->value('res.partner', $id, 'name') ?: false),
            default => self::NOT_MINE,
        };
    }

    private function ofCategory(FakeOdooEnv $env, int $id, string $field): mixed
    {
        $written = $this->db->row('product.category', $id)[$field . '@'][$env->company()] ?? null;
        $path = function (int $category) use (&$path): string {
            $parent = $this->db->value('product.category', $category, 'parent_id');

            return ($parent ? $path($parent) . ' / ' : '') . $this->db->value('product.category', $category, 'name');
        };

        return match ($field) {
            'property_cost_method' => $written ?: 'standard',
            'property_valuation' => $written ?: ($this->major() >= 19 ? 'periodic' : 'manual_periodic'),
            'complete_name', 'display_name' => $path($id),
            default => self::NOT_MINE,
        };
    }

    private function ofAttachment(int $id, string $field): mixed
    {
        $row = $this->db->row('ir.attachment', $id);
        $content = isset($row['datas']) && is_string($row['datas']) ? (string) base64_decode($row['datas'], true) : (string) ($row['raw'] ?? '');

        return match ($field) {
            'datas' => $content === '' ? false : base64_encode($content),
            'raw' => $content === '' ? false : $content,
            'checksum' => sha1($content),
            'file_size' => strlen($content),
            default => self::NOT_MINE,
        };
    }

    public function calls(FakeOdooEnv $env, string $model, string $method, array $ids, array $arguments): mixed
    {
        if ($model === 'res.users' && $method === 'context_get') {
            return ['lang' => 'en_US', 'tz' => false, 'uid' => $env->userId];
        }

        return self::NOT_MINE;
    }

    // ---- asked by the other applications ---------------------------------------------------------------------------

    public function template(int $product): int
    {
        return $this->db->value('product.product', $product, 'product_tmpl_id');
    }

    public function isService(int $template): bool
    {
        return $this->db->value('product.template', $template, $this->major() < 18 ? 'detailed_type' : 'type') === 'service';
    }

    /** Whether its pieces are counted: such goods are on the shelf, others only pass through. */
    public function isCounted(int $product): bool
    {
        $template = $this->template($product);

        return $this->major() < 18 ? $this->db->value('product.template', $template, 'detailed_type') === 'product' : (bool) $this->db->value('product.template', $template, 'is_storable');
    }

    public function decimals(int $currency): int
    {
        $smallest = (float) ($this->db->value('res.currency', $currency, 'rounding') ?: 0.01);

        return max(0, (int) round(-log10($smallest)));
    }

    /** How many of this currency one of the company's is worth on that day. */
    public function rate(int $currency, int $company, string $day): float
    {
        $rates = $this->db->ids('res.currency.rate', static fn (array $row): bool => $row['currency_id'] === $currency && in_array($row['company_id'] ?? false, [false, $company], true) && $row['name'] <= $day);
        usort($rates, fn (int $left, int $right): int => $this->db->value('res.currency.rate', $right, 'name') <=> $this->db->value('res.currency.rate', $left, 'name'));

        return $rates === [] ? 1.0 : (float) $this->db->value('res.currency.rate', $rates[0], 'rate');
    }

    /** The price list first, then the price of the goods. */
    public function price(FakeOdooEnv $env, int $product, int|false $list, float $quantity = 1.0): float
    {
        $price = $this->ofVariant($env, $product, 'lst_price');
        $items = $list === false ? [] : $this->db->ids('product.pricelist.item', ['pricelist_id' => $list]);
        $of = fn (int $item): int => match ($this->db->value('product.pricelist.item', $item, 'applied_on')) {
            '0_product_variant' => $this->db->value('product.pricelist.item', $item, 'product_id') === $product ? 0 : 9,
            '1_product' => $this->db->value('product.pricelist.item', $item, 'product_tmpl_id') === $this->template($product) ? 1 : 9,
            '3_global' => 3,
            default => throw new FakeOdooDoesNotKnow('A price list by category is not simulated.'),
        };
        $items = array_filter($items, fn (int $item): bool => $of($item) < 9 && $this->db->value('product.pricelist.item', $item, 'min_quantity') <= $quantity);
        usort($items, static fn (int $left, int $right): int => $of($left) <=> $of($right));
        if ($items === []) {
            return $price;
        }

        return match ($this->db->value('product.pricelist.item', $items[0], 'compute_price')) {
            'fixed' => $this->db->value('product.pricelist.item', $items[0], 'fixed_price'),
            'percentage' => $price * (1 - $this->db->value('product.pricelist.item', $items[0], 'percent_price') / 100),
            default => throw new FakeOdooDoesNotKnow('A price list with a formula is not simulated.'),
        };
    }
}
