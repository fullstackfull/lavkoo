<?php

/**
 * Builds `database/data/migrations/what-they-rely-on.json`: for every migration of this programme, the tables and columns it expects to
 * find already there, and what it is meant to add (`m:860`).
 *
 * Most of them return without a word when a table they alter is missing, so on a database whose structure differs they pass and do nothing.
 * `gcc:migrations:rehearse` compares a copy with this list before its first statement and stops when they differ.
 *
 * It is read out of the migrations, never out of a real database: this repository is public and the platform vendor's structure is not ours
 * to print. It holds only what this programme's own code already names. It lives under `database/` because the release package leaves `docs/`
 * behind and the command reads it on the server's copy.
 *
 * What the text of a migration does not show (a column named only in a helper or in raw SQL) is written by hand in ALSO_RELIES_ON, and
 * `tests/Feature/Migrations/TheMigrationsAreRehearsedOnACopyTest` runs every migration on a database that holds this list and nothing else:
 * a column missing from the list fails there.
 *
 * Usage: php docs/gcc/tools/build_migration_reliance.php [--check]
 */

define('MIGRATION_REGISTER_AS_LIBRARY', true);
require __DIR__ . '/build_migration_register.php';

const RELIANCE = 'database/data/migrations/what-they-rely-on.json';

/** The first day of this programme's migrations. The two of 2026-11-05 and the two of 2026-11-06 are in the deployed baseline; they are still ours. */
const FIRST_OF_THE_PROGRAMME = '2026_11_05';

/** @var array<string, array<string, list<string>>> migration => table => columns its text does not name where this tool reads them */
const ALSO_RELIES_ON = [
    '2026_11_06_100000_widen_order_details_delivery_status_for_fulfillment' => ['order_details' => ['delivery_status']],
    '2026_11_06_100100_widen_order_details_variation_for_fulfillment' => ['order_details' => ['variation']],
    '2026_11_08_100004_register_myfatoorah_payment_gateway' => ['addon_settings' => ['key_name', 'settings_type', 'mode', 'is_active', 'live_values', 'test_values', 'additional_data', 'created_at', 'updated_at']],
    '2026_11_26_100000_purge_customer_and_delivery_man_reset_proofs' => ['phone_or_email_verifications' => [], 'password_resets' => ['user_type']],
    '2026_11_26_100100_purge_seller_reset_proofs' => ['phone_or_email_verifications' => [], 'password_resets' => ['user_type']],
    '2026_11_26_100200_clear_seller_remember_tokens' => ['sellers' => ['remember_token']],
    '2026_12_02_110000_register_gateway_currency_refusal_setting' => ['business_settings' => ['type', 'value', 'created_at', 'updated_at']],
    '2026_12_12_100000_add_country_unique_codes_to_products' => ['products' => ['code']],
    '2027_03_08_100000_add_order_currency_to_the_rest_of_the_order_money_rows' => [
        'transactions' => ['order_id'], 'order_taxes' => ['order_id'], 'order_details_rewards' => ['order_id'], 'order_edit_histories' => ['order_id'],
    ],
    '2027_03_26_100000_find_the_reviews_and_the_wishes_of_a_product' => ['reviews' => ['product_id', 'status'], 'wishlists' => ['product_id']],
    '2027_03_29_100000_find_the_wallet_and_the_books_of_one_owner' => [
        'seller_wallets' => ['seller_id'], 'deliveryman_wallets' => ['delivery_man_id'], 'order_transactions' => ['order_id'],
    ],
    '2027_03_31_120000_keep_the_sign_ins_of_the_apps_as_digests' => ['sellers' => ['auth_token'], 'seller_staff' => ['auth_token'], 'delivery_men' => ['auth_token']],
    '2027_04_01_100000_find_the_basket_of_one_customer' => [
        'carts' => ['customer_id', 'is_guest', 'cart_group_id', 'product_id'], 'cart_shippings' => ['cart_group_id'],
    ],
    '2027_04_03_100000_carry_three_decimals_on_purchase_orders' => [
        'purchase_orders' => ['subtotal', 'total'], 'purchase_order_items' => ['unit_cost', 'line_total'],
    ],
    '2027_05_01_100000_give_every_shop_an_address_of_its_own' => ['shops' => ['slug', 'name'], 'shop_followers' => ['shop_id', 'user_id']],
    '2027_05_05_100000_lead_the_old_address_of_a_category_to_its_page' => ['redirects' => ['created_by_type', 'from_path', 'to_path']],
    '2027_05_05_100000_let_a_search_ask_for_more_than_the_name' => ['product_tag' => ['product_id'], 'product_search_index' => ['name_normalized', 'text_normalized']],
    '2027_05_05_100100_write_down_what_the_wallet_gave_back_before' => [
        'wallet_transactions' => ['transaction_type', 'reference', 'credit', 'created_at'], 'orders' => ['order_status', 'order_amount'],
    ],
    '2027_06_01_100000_create_the_messages_to_customers' => ['restock_products' => ['product_id'], 'restock_product_customers' => ['restock_product_id']],
];

/** @var array<string, string> migration => why it may rightly add nothing to a database that has everything it relies on */
const MAY_ADD_NOTHING = [
    '2026_12_12_100000_add_country_unique_codes_to_products' => 'its index waits for the country-scoped codes switch; gcc:catalog:code-readiness --apply builds it afterwards',
    '2027_05_05_110000_let_every_shop_keep_the_barcode_of_an_article' => 'it replaces the index that held a barcode once in a country, and does nothing where that index was never laid',
];

/** The columns one migration places something after, indexes or changes: they have to be there. */
function columnsItUses(string $source, array $constants): array
{
    $up = str_replace((string) methodBody($source, 'down'), '', $source);
    $used = [];

    foreach (explode(';', $up) as $statement) {
        preg_match_all('/->after\(\s*([^)]+?)\s*\)/', $statement, $after);
        $expressions = $after[1];

        if (preg_match_all('/->(?:index|unique)\(\s*(\[[^\]]*\]|[^,)]+)\s*,/', $statement, $indexed) > 0) {
            $expressions = [...$expressions, ...$indexed[1]];
        }

        if (str_contains($statement, '->change()')) {
            preg_match_all(columnCall(), $statement, $changed);
            $expressions = [...$expressions, ...$changed[1]];
        }

        foreach ($expressions as $expression) {
            $used = [...$used, ...(resolveName($expression, $source, $constants) ?? [])];
        }
    }

    return array_values(array_unique($used));
}

/** @return array<string, array{creates: list<string>, adds: list<string>, relies_on: array<string, list<string>>, changes_structure: bool, may_add_nothing: string|null}> */
function reliance(): array
{
    $list = [];

    foreach (migrationPaths() as $path) {
        $name = basename($path, '.php');

        if ($name < FIRST_OF_THE_PROGRAMME) {
            continue;
        }

        $source = (string) file_get_contents(REPOSITORY_ROOT . '/' . $path);
        $row = describe($path, []);
        $unreadable = false;
        $declared = $row['creates'] === [] ? [] : columnsOf(methodBody($source, 'up') ?? $source, $source, constants($source), $unreadable);
        $used = $row['alters'] === [] ? [] : array_values(array_diff(columnsItUses($source, constants($source)), $row['columns_added'], $declared));
        $relies = array_fill_keys($row['alters'], count($row['alters']) === 1 ? $used : []);

        foreach (ALSO_RELIES_ON[$name] ?? [] as $table => $columns) {
            $relies[$table] = array_values(array_unique([...($relies[$table] ?? []), ...$columns]));
        }

        ksort($relies);
        array_walk($relies, static function (array &$columns): void { sort($columns); });
        $list[$name] = [
            'creates' => $row['creates'],
            'adds' => $row['columns_added'],
            'relies_on' => $relies,
            'changes_structure' => $row['creates'] !== [] || $row['columns_added'] !== [] || $row['class'] === 'index on an existing table',
            'may_add_nothing' => MAY_ADD_NOTHING[$name] ?? null,
        ];
    }

    return $list;
}

$list = reliance();
$unknown = array_diff(array_keys(ALSO_RELIES_ON + MAY_ADD_NOTHING), array_keys($list));

if ($unknown !== []) {
    fwrite(STDERR, 'This tool names a migration that is not in the tree: ' . implode(', ', $unknown) . "\n");
    exit(1);
}

$json = json_encode($list, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
$json = str_replace('"relies_on": []', '"relies_on": {}', $json) . "\n";
$committed = is_file(REPOSITORY_ROOT . '/' . RELIANCE) ? (string) file_get_contents(REPOSITORY_ROOT . '/' . RELIANCE) : '';

if (in_array('--check', $argv, true)) {
    if ($json === $committed) {
        exit(0);
    }

    fwrite(STDERR, RELIANCE . ' is not what the migrations say. Run: php docs/gcc/tools/' . basename(__FILE__) . "\n");
    exit(1);
}

file_put_contents(REPOSITORY_ROOT . '/' . RELIANCE, $json);
echo RELIANCE, ': ', count($list), " migrations\n";
