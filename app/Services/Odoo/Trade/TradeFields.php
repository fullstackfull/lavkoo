<?php

namespace App\Services\Odoo\Trade;

/**
 * The matrix of fields of the trade: where a value lives here and there, which way it may go, and what is never touched. The page, the documents and the tests read this list,
 * and nothing that hears Odoo writes a column that is not in it.
 *
 * What a scope does within `ways` is decided by its policy; what is outside `ways` no policy can open.
 */
final class TradeFields
{
    public const BOTH = 'both';

    public const TOLD = 'to_odoo';

    public const HEARD = 'from_odoo';

    public const NEVER = 'never';

    /** Beyond the policy, `names_from_odoo` must be said: the name is a text of the shop. */
    public const ASKED = 'both_when_asked';

    /** @var array<string, array{0: string, 1: list<string>, 2: string}> group.field => [ways, columns of the shop, field of Odoo] */
    public const MATRIX = [
        'product.name' => [self::ASKED, ['products.name'], 'product.template.name'],
        'product.code' => [self::BOTH, ['products.code'], 'product.product.default_code'],
        'product.barcode' => [self::BOTH, ['products.barcode'], 'product.product.barcode'],
        'product.variant_sku' => [self::BOTH, ['products.variation', 'digital_product_variations.sku'], 'product.product.default_code'],
        'product.category' => [self::BOTH, ['products.category_id', 'products.sub_category_id', 'products.sub_sub_category_id', 'products.category_ids'], 'product.template.categ_id'],
        'product.weight' => [self::BOTH, ['products.weight_grams'], 'product.template.weight'],
        'product.customs_code' => [self::BOTH, ['products.hs_code'], 'product.template.hs_code'],
        'product.unit' => [self::TOLD, ['products.unit'], 'product.template.uom_id'],
        'product.kind' => [self::TOLD, ['products.product_type'], 'product.template.type'],
        'product.variants' => [self::TOLD, ['products.colors', 'products.choice_options', 'products.attributes'], 'product.template.attribute_line_ids'],
        'product.picture' => [self::BOTH, ['products.thumbnail', 'products.images'], 'product.template.image_1920'],
        'product.archive' => [self::BOTH, ['products.status'], 'product.template.active'],
        'product.price' => [self::BOTH, ['products.unit_price', 'products.variation'], 'product.pricelist.item.fixed_price'],
        'product.offer' => [self::TOLD, ['products.discount', 'products.discount_type'], 'product.pricelist.item.fixed_price'],
        'product.name_in_other_languages' => [self::TOLD, ['translations.value'], 'product.template.name'],
        'product.details' => [self::NEVER, ['products.details', 'products.tags'], ''],
        'product.search_words' => [self::NEVER, ['products.slug', 'products.meta_title', 'products.meta_description', 'products.meta_image'], ''],
        'product.purchase_price' => [self::NEVER, ['products.purchase_price'], 'product.product.standard_price'],
        'product.stock' => [self::NEVER, ['products.current_stock', 'products.variation'], ''],
        'product.publishing' => [self::NEVER, ['products.status', 'products.request_status', 'products.featured'], ''],
        'product.seller' => [self::NEVER, ['products.added_by', 'products.user_id', 'products.shop_id'], ''],
        'category.name' => [self::TOLD, ['categories.name', 'categories.parent_id'], 'product.category.name'],
        'attribute.name' => [self::TOLD, ['attributes.name', 'colors.name', 'colors.code'], 'product.attribute.name'],
        'customer.name' => [self::ASKED, ['users.f_name', 'users.l_name'], 'res.partner.name'],
        'customer.contact' => [self::TOLD, ['users.email', 'users.phone'], 'res.partner.email'],
        'customer.sign_in' => [self::NEVER, ['users.email', 'users.phone', 'users.password', 'users.is_active'], ''],
        'customer.money' => [self::NEVER, ['users.wallet_balance', 'users.loyalty_point'], ''],
        'address.place' => [self::BOTH, ['shipping_addresses.address', 'shipping_addresses.city', 'shipping_addresses.zip', 'shipping_addresses.contact_person_name'], 'res.partner.street'],
        'address.country' => [self::TOLD, ['shipping_addresses.country'], 'res.partner.country_id'],
        'address.national' => [self::NEVER, ['shipping_addresses.region_id', 'shipping_addresses.city_id', 'shipping_addresses.national_address'], ''],
        'supplier.name' => [self::BOTH, ['suppliers.name'], 'res.partner.name'],
        'supplier.contact' => [self::BOTH, ['suppliers.email', 'suppliers.phone', 'suppliers.address'], 'res.partner.email'],
        'supplier.tax_number' => [self::BOTH, ['suppliers.tax_number'], 'res.partner.vat'],
        'supplier.status' => [self::BOTH, ['suppliers.status'], 'res.partner.active'],
        'supplier.notes' => [self::NEVER, ['suppliers.notes', 'suppliers.contact_name'], ''],
    ];

    /** @var array<string, array{0: string, 1: string, 2: list<string>}> name of a write => [model, method, the fields it may fill] */
    public const WRITES = [
        'catalogue.create_category' => ['product.category', 'create', ['name', 'parent_id']],
        'catalogue.change_category' => ['product.category', 'write', ['name', 'parent_id']],
        'catalogue.create_attribute' => ['product.attribute', 'create', ['name', 'create_variant', 'display_type']],
        'catalogue.create_attribute_value' => ['product.attribute.value', 'create', ['name', 'attribute_id', 'html_color']],
        'catalogue.create_product' => ['product.template', 'create', self::TEMPLATE],
        'catalogue.change_product' => ['product.template', 'write', self::TEMPLATE],
        'catalogue.name_product' => ['product.template', 'update_field_translations', ['field_name', 'translations']],
        'catalogue.picture_product' => ['product.template', 'write', ['image_1920']],
        'catalogue.archive_product' => ['product.template', 'write', ['active']],
        'catalogue.change_variant' => ['product.product', 'write', ['default_code', 'barcode', 'weight', 'active']],
        'prices.create_rule' => ['product.pricelist.item', 'create', self::RULE],
        'prices.change_rule' => ['product.pricelist.item', 'write', ['fixed_price', 'date_start', 'date_end']],
        'prices.change_sales_price' => ['product.template', 'write', ['list_price']],
        'partners.create_partner' => ['res.partner', 'create', self::PARTNER],
        'partners.change_partner' => ['res.partner', 'write', self::PARTNER],
        'partners.archive_partner' => ['res.partner', 'write', ['active']],
    ];

    private const TEMPLATE = [
        'name', 'type', 'detailed_type', 'is_storable', 'categ_id', 'uom_id', 'uom_po_id', 'weight', 'hs_code', 'sale_ok', 'active', 'company_id', 'description', 'list_price',
        'attribute_line_ids', 'attribute_line_ids.attribute_id', 'attribute_line_ids.value_ids',
    ];

    private const RULE = ['pricelist_id', 'applied_on', 'product_tmpl_id', 'product_id', 'min_quantity', 'compute_price', 'fixed_price', 'date_start', 'date_end', 'company_id'];

    private const PARTNER = [
        'name', 'ref', 'email', 'phone', 'vat', 'street', 'street2', 'city', 'zip', 'country_id', 'type', 'parent_id', 'company_id', 'is_company', 'customer_rank', 'supplier_rank', 'active',
    ];

    public static function mayBeHeard(string $field): bool
    {
        return in_array(self::MATRIX[$field][0] ?? self::NEVER, [self::BOTH, self::HEARD, self::ASKED], true);
    }

    public static function mayBeTold(string $field): bool
    {
        return in_array(self::MATRIX[$field][0] ?? self::NEVER, [self::BOTH, self::TOLD, self::ASKED], true);
    }
}
