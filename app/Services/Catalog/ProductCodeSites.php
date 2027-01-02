<?php

namespace App\Services\Catalog;

/**
 * Every place the platform finds a product from its SKU or barcode, and what the country-scoped codes switch does about it
 * (docs/gcc/GCC-14B-COUNTRY-SCOPED-CODES.md). The ids are those of the lookup survey of 2026-11-16.
 *
 * What the owner has to read before turning the switch on is the list of sites that are not covered: each one still treats a code as if it
 * named one product.
 */
final class ProductCodeSites
{
    /** The site is behind ProductCodeScope: it asks the country, or it answers an ambiguity. */
    public const COVERED = 'covered';

    /** Part of the site is covered and part is not: the note says which. */
    public const PARTIAL = 'partial';

    /**
     * A person picks a product from a list that can hold the products of two countries, and while the switch is on every row names its country
     * (ProductCodeScope::countryTag). Nothing is narrowed: what is picked (a promotion, a cost layer, a listing link) has no country, and it is
     * saved by the picked id.
     */
    public const LABELLED = 'labelled';

    /** Nothing resolves a product from the code there: it is keyed by an id, or it is a list a person reads. */
    public const ID_KEYED = 'id_keyed';

    /** The site still treats a code as one product. */
    public const NOT_COVERED = 'not_covered';

    /** The site is safe as it is, and a feature that would change it waits for the owner's approval: the note says what it needs. */
    public const DEFERRED = 'deferred';

    /**
     * @return list<array{id: string, where: string, status: string, note: string}>
     */
    public static function all(): array
    {
        return array_map(
            static fn (array $site): array => ['id' => $site[0], 'where' => $site[1], 'status' => $site[2], 'note' => $site[3]],
            self::SITES,
        );
    }

    /** @return list<array{id: string, where: string, status: string, note: string}> the sites that are still open: a code is read as one product there, wholly or in part, or a feature waits for the owner */
    public static function notCovered(): array
    {
        return array_values(array_filter(
            self::all(),
            static fn (array $site): bool => in_array($site['status'], [self::NOT_COVERED, self::PARTIAL, self::DEFERRED], true),
        ));
    }

    /** @return array{covered: int, labelled: int, id_keyed: int, open: int} how many sites are in each state; every site is in exactly one */
    public static function counts(): array
    {
        $byStatus = array_count_values(array_column(self::all(), 'status'));

        return [
            'covered' => $byStatus[self::COVERED] ?? 0,
            'labelled' => $byStatus[self::LABELLED] ?? 0,
            'id_keyed' => $byStatus[self::ID_KEYED] ?? 0,
            'open' => count(self::notCovered()),
        ];
    }

    private const SITES = [
        ['A1', 'ProductAddRequest: code', self::COVERED, 'Unique inside the country the add action saves the product in (the admin\'s choice, the table default for a vendor).'],
        ['A2', 'ProductAddRequest: barcode', self::COVERED, 'Unique inside the same country, and there inside the shop where other sellers sell.'],
        ['A3', 'ProductUpdateRequest: code', self::COVERED, 'Unique inside the product\'s own country; the product itself is ignored.'],
        ['A4', 'ProductUpdateRequest: barcode', self::COVERED, 'Unique inside the product\'s own country, and there inside the shop where other sellers sell; the product itself is ignored.'],
        ['A5', 'RestAPI v2 seller ProductController::add_new', self::COVERED, 'Unique inside the table default country, where a seller product is saved.'],
        ['A6', 'RestAPI v2 seller ProductController::update', self::COVERED, 'Unique inside the product\'s own country; the product itself is ignored.'],
        ['A7', 'RestAPI v3 seller ProductController::add_new', self::COVERED, 'Unique inside the table default country, where a seller product is saved.'],
        ['A8', 'RestAPI v3 seller ProductController::updateProduct', self::COVERED, 'Unique inside the product\'s own country; the product itself is ignored.'],
        ['A9', 'ProductService::getUniqueProductSKUCode', self::COVERED, 'Free in the country the import SAVES its rows in: the one the operator chose on the screen (B-08), else the table default. One call to BulkImportCountry::forRows() decides both, so the country checked is the country written.'],
        ['A10', 'M5aznProductImporter::clashesWithExistingProduct', self::COVERED, 'Parks an item only when its SKU or barcode is used in the country it is imported into (the table default, written explicitly while the switch is on).'],
        ['A11', 'Variant SKU gate and till lookup', self::COVERED, 'The variant SKU gate of the four product forms and the till lookup that finds a product by one. A variant SKU may not be repeated inside a product, nor be one another product of the same country holds; both narrow through ProductCodeScope and confirm by decoding the stored list.'],
        ['B1', 'ProductService::getImportBulkProductData ($productsTax)', self::COVERED, 'The tax ids are listed in the order of the sheet rows, not keyed by code.'],
        ['B2', 'Admin ProductController::importBulkProduct', self::COVERED, 'The tax rows go to the ids of the rows the import just created; no product is found by its code.'],
        ['B3', 'WholesaleSheet', self::COVERED, 'The sheet of the prices of a group of traders finds a product by its code inside the country of the group.'],
        ['C1', 'RestAPI v3 seller POSController::get_product_by_barcode', self::COVERED, 'Looks at the code, the barcode and the variant SKUs of the seller own products, narrowed to the country of the request (country, else the default storefront); more than one match answers 409 ambiguous_code. Switch off: the first product with the code, as before.'],
        ['C2', 'ProductRepository::getListWithScope (search_from=pos)', self::LABELLED, 'The admin POS search rows name the country at the end of the SKU line. The vendor POS search rows list the seller\'s own products, which are all in the table default country (no seller path writes another), so they stay as they are; a test pins it.'],
        ['C3', 'ProductRepository::getWebListWithScope', self::LABELLED, 'The admin POS grid cards, the admin product gallery cards and their details panels name the country after the name, and the admin product export has a country column after its last one (the admin product list has had its country column since GCC-14a). The vendor POS grid, export and gallery list the seller\'s own products, all in the table default country, and stay as they are; a test pins it.'],
        ['C4', 'ProductRepository::getListWithScope (searchValue)', self::LABELLED, 'The admin and vendor order-edit pickers offer the products of the order\'s country (it follows from the order lines), and the admin picker also names the country in each row, for an order whose lines do not name one. The admin clearance-sale picker offers every country (a promotion has no country) and names it in each row and chip. The vendor pickers list the seller\'s own products, all in the table default country.'],
        ['C5', 'ProductRepository::getListWhere (code filter)', self::LABELLED, 'The code filter of the admin product searches (the reviews filter and the promotion pickers behind them) offers every country and names it in each row and chip. The vendor search lists the seller\'s own products.'],
        ['C6', 'Flash deal and deal of the day pickers', self::LABELLED, 'The promotion pickers offer every country (a promotion has no country to narrow to) and name it in each row and chip; the discount is written by the picked id.'],
        ['C7', 'ProductRepository stock-limit list', self::ID_KEYED, 'A list a person reads (code LIKE); every action on a row is keyed by its id. The rows do not name the country.'],
        ['C8', 'RestockProductRepository', self::ID_KEYED, 'A list a person reads (code LIKE); every action on a row is keyed by its id. The rows do not name the country.'],
        ['C9', 'SellerCenter ProductList', self::ID_KEYED, 'A list a person reads (code LIKE); every action on a row is keyed by its id.'],
        ['C10', 'SellerCenter InventoryList', self::ID_KEYED, 'A list a person reads (code LIKE); every action on a row is keyed by its id.'],
        ['C11', 'SellerCenter Search', self::ID_KEYED, 'A list a person reads (code LIKE); every action on a row is keyed by its id.'],
        ['C12', 'The goods finder of the marketplace desk (GoodsByNumber)', self::LABELLED, 'The forms of the warehouses, purchase orders, batches and counts find a product by its name, its code or its number. The answers name the country of each product, an employee of some countries is answered only with theirs, and the form is saved by the picked id.'],
        ['C13', 'WhereGoodsStandController', self::LABELLED, 'Where goods stand, asked by a code: every product of the code is offered with its country, and one is shown by its id.'],
        ['C14', 'BuyingRepository', self::ID_KEYED, 'A list a person reads (code LIKE), narrowed to one country where one is chosen; every line of an order is written by its id.'],
        ['C15', 'CardsOfASeller and EqualBarcodes', self::ID_KEYED, 'The same article of two sellers is looked for inside one country and tied by the ids; two countries are never compared.'],
        ['C16', 'BasketOfAPreview', self::ID_KEYED, 'The preview of a basket runs inside the market that is previewed, where the product of another one is not found.'],
        ['D1', 'SalesChannels ProductMatcher', self::COVERED, 'A listing is proposed only the products of the country its account sells in. An account whose marketplace or storefront names a country this platform has no storefront for is proposed nothing; an account of two of our own countries, of a marketplace the list does not know, or of none, is not narrowed and a shared code stays a conflict.'],
        ['D2', 'ChannelOrderIngestor', self::ID_KEYED, 'The mapping is found by the account and the channel\'s own listing key; a code never picks it.'],
        ['D3', 'ListingDraftService / ListingPublisher', self::COVERED, 'The default outbound key is the product code; a key a listing of the account already holds for another product refuses the second publish. Pinned across two countries, switch on and off.'],
        ['D4', 'ChannelInventoryWriter', self::ID_KEYED, 'Keyed by the account\'s listing key.'],
        ['D5', 'StockPricePublisher', self::ID_KEYED, 'Keyed by the account\'s listing key.'],
        ['D6', 'RoutingRuleMatcher', self::COVERED, 'A SKU condition also needs the line\'s product to be in the country the rule names, or in the default storefront\'s when it names none; an unknown product country matches no SKU rule. A rule keyed by a product id is untouched.'],
        ['D7', 'Admin SalesChannels ProductDirectory', self::LABELLED, 'The listing-link picker (and the routing rule\'s product picker, which shares it) offers every country and names the country at the end of each row; the link is saved by the picked id.'],
        ['D8', 'LocationStockPage', self::ID_KEYED, 'A stock page filter (code LIKE); a list a person reads.'],
        ['D9', 'FindsOurProduct', self::ID_KEYED, 'What Odoo says of a code is offered only among the products of the market of its connection, and a person ties the two.'],
        ['E1', 'ProviderMappingService::suggestionsFor', self::COVERED, 'Suggests only the products of the connection own country (ProviderStorefrontCountry): its storefront_country setting, else the provider own country setting, else the default storefront. Nothing at all for a connection that serves a country we have no storefront for.'],
        ['E2', 'TorodMatchingController::productSearch', self::COVERED, 'Offers only the products of the Torod connection own country, by the same three steps, and nothing at all when that connection serves a country we have no storefront for.'],
        ['E3', 'TorodChecks', self::ID_KEYED, 'A diagnostic that reads warehouse items, not store products.'],
        ['E4', 'ThingsOfTheShop', self::ID_KEYED, 'The goods of one carrier account are narrowed to the country of the account before a code is asked; two things of one code are none.'],
        ['F1', 'Admin ProductCostController picker', self::LABELLED, 'The cost-layer picker offers every country and names the country at the end of each row and of the chosen product; the layer is written by the picked product id.'],
        ['G1', 'Printed labels and seller PDFs', self::ID_KEYED, 'Display only: the label prints the code of a product chosen by id.'],
        ['G2', 'Product screens and exports', self::ID_KEYED, 'Display only (the admin list has a country column since GCC-14a).'],
        ['G3', 'Storefront structured data (sku, gtin)', self::ID_KEYED, 'Display only, and a storefront shows its own country\'s products.'],
        ['G4', 'Order-line snapshots', self::ID_KEYED, 'A copy of the code beside the product id.'],
        ['G5', 'Purchase orders and cost ledgers', self::ID_KEYED, 'A SKU label beside product_id; pool keys are location, product id and variant.'],
        ['G6', 'Stock rows', self::ID_KEYED, 'Display only.'],
        ['G7', 'Outbound attributes (Torod externalId, M5AZN)', self::ID_KEYED, 'The product id is the external id; SKU and barcode are only attributes.'],
        ['G8', 'CatalogIntegrityProducer', self::ID_KEYED, 'A diagnostic that flags the same barcode inside one seller: a false positive for twins once sellers have markets.'],
        ['G9', 'Product gallery copy', self::COVERED, 'The gallery copy that opens the add form is unchanged; beside it a copy-to-country action makes the copy itself: an explicit target that is never the source country, the code, the barcode and every variant SKU kept only when free there, image files of its own, no stock and no price carried, created unpublished, and an audit line written with the row or neither.'],
    ];
}
