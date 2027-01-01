<?php

namespace Tests\Support\PublicAnswers;

use App\Services\Storefront\HomeCountry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\RefusesNonTestDatabases;

/**
 * A shop with something in every table, in which every value that is not needed for the pages to work is a mark ({@see Marks}).
 *
 * The tables come from `tests/Fixtures/whole-shop-structure.json` and from each migration written after it, so a new column is marked without
 * a change here. What is written out below is only what a page cannot be drawn without: which rows belong together, and the settings.
 */
final class WholeShop
{
    use RefusesNonTestDatabases;

    /** Whose a row is. Two customers and two shops, so that what one of them reads of the other can be told from what is their own. */
    public const PLATFORM = 'platform';
    public const CUSTOMER = 'customer';
    public const STRANGER = 'stranger';
    public const SHOP = 'shop';
    public const OTHER_SHOP = 'other shop';
    public const GUEST = 'guest';

    public const CUSTOMER_ID = 5;
    public const STRANGER_ID = 6;
    public const GUEST_ID = 71;
    public const OTHER_GUEST_ID = 72;
    public const SHOP_ID = 21;
    public const OTHER_SHOP_ID = 22;
    public const RIDER_ID = 31;
    public const OTHER_RIDER_ID = 32;
    public const IN_HOUSE_PRODUCT = 11;
    public const PRODUCT = 12;
    public const OTHER_PRODUCT = 13;
    public const CUSTOMERS_ORDER = 100101;
    public const STRANGERS_ORDER = 100102;
    public const GUESTS_ORDER = 100103;

    public const SHOP_TOKEN = 'the-token-of-the-shop-which-is-long-enough-to-be-read';
    public const OTHER_SHOP_TOKEN = 'the-token-of-the-other-shop-which-is-long-enough-to-be-read';
    public const RIDER_TOKEN = 'the-token-of-the-rider-which-is-long-enough-to-be-read';

    /** A row of these says how the platform behaves: one with nonsense in it stops pages from being drawn, so they stay empty and are named. */
    private const LEFT_EMPTY = [
        'attachments', 'auction_products', 'auction_transactions', 'auction_commission_payments', 'auction_commission_receipts', 'markets',
        'jobs', 'failed_jobs', 'theme_assets', 'theme_blocks', 'theme_saved_parts', 'theme_sections', 'theme_versions', 'themes',
        'experience_campaigns', 'experience_experiments', 'experience_pages', 'experience_campaign_coupons', 'translations',
        'oauth_access_tokens', 'oauth_auth_codes', 'oauth_clients', 'oauth_personal_access_clients', 'oauth_refresh_tokens', 'storages',
        'redirects', 'storefront_entity_visibility', 'storefront_legal_documents', 'storefront_backfill_journal', 'app_carousel_settings',
        'address_regions', 'address_cities', 'address_city_aliases', 'robots_meta_contents', 'seo_templates', 'seo_meta_info', 'seo_meta_translations',
        'storefront_destination_pairs', 'platform_market_settings', 'integration_settings', 'delivery_mans', 'error_logses', 'offline_paymentses',
        'add_fund_bonus_categorieses', 'taxables', 'system_tax_setups', 'taxes', 'tax_additional_setups', 'login_setups', 'shipping_zones',
    ];

    /** Columns that take one of a few words, which the code turns into an enum. */
    private const WORDS_WITH_A_MEANING = [
        'payment_account_assignments.account_id' => 1, 'payment_account_assignments.company_id' => 1, 'payment_seller_appointments.company_id' => 1,
        'payment_account_ways.account_id' => 1, 'payment_account_ways.company_id' => 1,
        'payment_collection_mandates.account_id' => 1, 'payment_collection_mandates.selling_company_id' => 1, 'payment_attempts.state' => 'failed',
        'payment_attempts.raised' => 'not_carried_out', 'payment_attempt_events.attempt_id' => 'an-attempt',
        'payment_attempt_decisions.attempt_id' => 'an-attempt', 'payment_attempt_decisions.based_on' => 'amount_not_told', 'payment_attempt_decisions.currency' => 'AED',
        'payment_attempt_refunds.attempt_id' => 'an-attempt', 'payment_attempt_refunds.state' => 'refused', 'payment_settings_versions.state' => 'discarded',
        'order_fulfillments.status' => 'delivered', 'provider_fulfillments.status' => 'delivered', 'provider_fulfillments.provider' => 'delivery_syria',
        'carrier_place_scopes.country' => 'SA', 'carrier_place_scopes.origin_country' => '',
        'oto_accounts.country' => 'SA', 'oto_places.country' => 'SA', 'oto_parcels.origin_country' => 'SA', 'oto_parcels.destination_country' => 'SA', 'oto_goods_kinds.category_id' => 1,
        'sellers.app_language' => 'en', 'payment_follow_ups.payment_id' => 'a-payment-that-waits-for-a-person', 'payment_notices.payment_gateway_account_id' => 1,
        // The settlement of a gateway: each row belongs to the first of the rows it needs.
        'payment_settlement_profiles.merchant_account_id' => 1, 'payment_settlement_profiles.state' => 'draft', 'payment_settlement_profiles.time_zone' => 'Asia/Dubai',
        'payment_settlement_profiles.books' => null, 'payment_settlement_profiles.tolerances' => null, 'payment_settlement_profiles.settled_currency' => 'AED',
        'payment_settlement_profiles.cut_off' => '00:00', 'payment_settlement_profiles.cycle' => 'daily',
        'payment_settlement_tariffs.profile_id' => 1, 'payment_settlement_tariffs.charged_for' => 'collection', 'payment_settlement_tariffs.method' => 'percent',
        'payment_settlement_tariffs.currency' => 'AED', 'payment_settlement_tariffs.steps' => null,
        'payment_settlement_items.kind' => 'collected', 'payment_settlement_items.environment' => 'live', 'payment_settlement_items.market' => 'AE',
        'payment_settlement_items.paid_currency' => 'AED', 'payment_settlement_items.worked_out_by' => null,
        'payment_settlement_ties.item_id' => 1, 'payment_settlement_ties.kind' => 'receipt', 'payment_settlement_ties.currency' => 'AED',
        'payment_settlement_shares.item_id' => 1, 'payment_settlement_shares.currency' => 'AED',
        'payment_settlement_differences.kind' => 'fee', 'payment_settlement_differences.state' => 'open', 'payment_settlement_differences.reason' => 'other',
        'payment_settlement_differences.currency' => 'AED',
        // What a supplier sends: each row belongs to the first of the rows it needs.
        'supply_agreements.account_id' => 1, 'supply_agreements.legal_entity_id' => 1,
        'supply_sources.line_id' => 1, 'supply_sources.sale_id' => 1,
        'direct_orders.sale_id' => 1,
        'direct_order_lines.direct_order_id' => 1, 'direct_order_lines.supply_source_id' => 1, 'direct_order_lines.line_id' => 1,
        'direct_deliveries.direct_order_line_id' => 1,
        'supplier_bills.invoice_id' => 1,
        'supplier_bill_shares.invoice_id' => 1, 'supplier_bill_shares.invoice_item_id' => 1, 'supplier_bill_shares.direct_order_line_id' => 1,
        'supplier_money_uses.supplier_money_id' => 1, 'supplier_money_uses.invoice_id' => 1,
        'direct_orders.storefront_country' => 'SA',
        'direct_supply_closed_books.closed_until' => '2026-01-31',
        'supply_agreements.storefront_country' => 'SA',
        'supplier_claims.direct_order_line_id' => 1,
        'direct_collections.direct_order_id' => 1,
        'direct_supply_closed_books.legal_entity_id' => 1,
        // What the connection with Odoo keeps: each row belongs to the first scope, company and account.
        'odoo_approvals.local_id' => 1, 'odoo_approvals.scope_id' => 1,
        'odoo_conflicts.scope_id' => 1, 'odoo_conflicts.local_id' => 1, 'odoo_conflicts.remote_id' => 1,
        'odoo_connections.account_id' => 1,
        'odoo_cursors.scope_id' => 1,
        'odoo_events.local_id' => 1,
        'odoo_heard.scope_id' => 1, 'odoo_heard.remote_id' => 1,
        'odoo_links.scope_id' => 1, 'odoo_links.local_id' => 1, 'odoo_links.remote_id' => 1,
        'odoo_policies.scope_id' => 1,
        'odoo_scopes.account_id' => 1, 'odoo_scopes.database_id' => 1, 'odoo_scopes.company_id' => 1, 'odoo_scopes.storefront_country' => 'SA',
        'odoo_shapes.account_id' => 1,
        'odoo_tax_decisions.legal_entity_id' => 1, 'odoo_tax_decisions.ref_id' => 1, 'odoo_tax_decisions.country' => 'SA',
        'odoo_tax_answers.country' => 'SA', 'odoo_tax_selling_companies.country' => 'SA',
        'odoo_tax_party_registrations.party_id' => 1, 'odoo_tax_party_registrations.country' => 'SA',
        'odoo_tax_party_seats.party_id' => 1, 'odoo_tax_party_seats.country' => 'SA',
        'odoo_tax_kinds_without_a_line.scope_id' => 1, 'odoo_tax_kinds_without_a_line.legal_entity_id' => 1,
        'odoo_tax_goods_classes.legal_entity_id' => 1, 'odoo_tax_goods_classes.country' => 'SA', 'odoo_tax_goods_classes.subject_id' => 1,
        'odoo_tax_registrations.legal_entity_id' => 1, 'odoo_tax_registrations.country' => 'SA',
        'odoo_tax_rules.legal_entity_id' => 1, 'odoo_tax_rules.country' => 'SA',
        'odoo_tax_sending_settings.legal_entity_id' => 1, 'odoo_tax_sending_settings.country' => 'SA',
        'odoo_tax_ties.scope_id' => 1, 'odoo_tax_ties.legal_entity_id' => 1, 'odoo_tax_ties.rule_id' => 1, 'odoo_tax_ties.odoo_company_id' => 1, 'odoo_tax_ties.odoo_tax_id' => 1,
        'channel_bank_accounts.storefront_country' => 'SA',
        'channel_bank_lines.bank_account_id' => 1,
        'channel_bank_uses.bank_line_id' => 1,
        'channel_payout_parts.payout_id' => 1, 'channel_payout_parts.statement_id' => 1,
        'channel_payouts.source_id' => 1,
        'channel_statement_lines.statement_id' => 1, 'channel_statement_lines.source_id' => 1,
        'channel_statement_sources.storefront_country' => 'SA',
        'channel_statements.source_id' => 1,
        'odoo_counted_units.place_id' => 1, 'odoo_counted_units.sale_id' => 1,
        'odoo_deliveries.scope_id' => 1, 'odoo_deliveries.remote_id' => 1,
        'odoo_set_aside.scope_id' => 1,
        'odoo_stock_holds.scope_id' => 1, 'odoo_stock_holds.place_id' => 1,
        'odoo_stock_places.scope_id' => 1, 'odoo_stock_places.location_id' => 1, 'odoo_stock_places.remote_location_id' => 1,
        'odoo_documents.scope_id' => 1, 'odoo_documents.storefront_country' => 'SA', 'odoo_documents.ref_id' => 1,
        'odoo_matching_cases.odoo_scope_id' => 1, 'odoo_matching_cases.odoo_matching_item_id' => 1,
        'odoo_matching_closing_items.odoo_matching_closing_id' => 1,
        'odoo_matching_closings.odoo_scope_id' => 1, 'odoo_matching_closings.odoo_matching_run_id' => 1,
        'odoo_matching_items.odoo_scope_id' => 1,
        'odoo_matching_limits.odoo_scope_id' => 1,
        'odoo_matching_proposals.odoo_scope_id' => 1,
        'odoo_matching_refs.odoo_scope_id' => 1, 'odoo_matching_refs.odoo_matching_item_id' => 1,
        'odoo_matching_runs.odoo_scope_id' => 1,
        'odoo_matching_settings.odoo_scope_id' => 1,
        'odoo_matching_shares.odoo_scope_id' => 1,
        'odoo_matching_steps.odoo_scope_id' => 1, 'odoo_matching_steps.about_id' => 1,
        'odoo_matching_reads.odoo_matching_run_id' => 1,
        'odoo_trade_packs.scope_id' => 1, 'odoo_trade_packs.remote_id' => 1,
        'odoo_trade_questions.scope_id' => 1, 'odoo_trade_questions.remote_id' => 1, 'odoo_trade_questions.local_id' => 1,
        'odoo_trade_units.scope_id' => 1, 'odoo_trade_units.remote_id' => 1,
        'shop_expense_budgets.country' => 'SA',
        'shop_expense_contracts.country' => 'SA',
        'shop_expenses.country' => 'SA',
        'shop_expense_shares.country' => 'SA', 'shop_expense_shares.expense_id' => 1,
        'shop_expense_decisions.expense_id' => 1,
        'shop_expense_lines.expense_id' => 1,
        'shop_expense_moments.expense_id' => 1,
        'shop_expense_papers.expense_id' => 1,
        'shop_expense_payments.expense_id' => 1,
        'shop_expense_choices.country' => 'SA',
        'shop_expense_company_papers.expense_id' => 1, 'shop_expense_company_papers.share_id' => 1, 'shop_expense_company_papers.choice_id' => 1, 'shop_expense_company_papers.from_country' => 'SA',
        'shop_expense_company_papers.to_country' => 'SA',
        'odoo_writes.scope_id' => 1, 'odoo_writes.local_id' => 1,
    ];

    private const MOMENTS_TO_COME = '/(end|expire|expires|until|valid_to|release|due)/';

    private const MOMENTS_THAT_DID_NOT_HAPPEN = '/(delet|retired|revoked|disabled|suspended|resolved|used_at|consumed|closed|temp_block|reversed|cancel)/';

    /** @var array<string, array{columns: array<string, string>, unique?: list<list<string>>}> */
    private array $tables;

    /** @var list<string> */
    private array $held;

    public readonly Marks $marks;

    public function __construct()
    {
        $file = json_decode(file_get_contents(base_path('tests/Fixtures/whole-shop-structure.json')), true, flags: JSON_THROW_ON_ERROR);
        [$this->tables, $this->held] = [$file['tables'], $file['holds']];
        $this->marks = new Marks();
    }

    public function build(): self
    {
        $this->refuseUnlessDisposableTestDatabase();
        $this->makeTheTables();
        $this->teachSqliteTheFunctionsOfMysql();
        $this->sayHowTheShopWorks();
        $this->openTheShops();
        $this->fillTheCatalogue();
        $this->letPeopleIn();
        $this->takeOrders();
        $this->writeDownWhoIsWho();
        $this->tieTheShopToOdoo();
        $this->putSomethingInEveryOtherTable();
        Cache::flush();

        return $this;
    }

    /** @return list<string> the tables that hold no row, each of which is one the sweep says nothing about */
    public function emptyTables(): array
    {
        return array_values(array_filter(array_keys($this->tables), static fn (string $table): bool => !DB::table($table)->exists()));
    }

    /**
     * One row, in which every column that is not named holds a mark.
     *
     * @param array<string, mixed> $values
     */
    public function row(string $table, string $owner, array $values = []): void
    {
        $row = $values;
        foreach (Schema::getColumns($table) as $column) {
            $name = $column['name'];
            if (!array_key_exists($name, $values) && !$column['auto_increment']) {
                $row[$name] = $this->valueFor(table: $table, column: $name, type: $this->tables[$table]['columns'][$name] ?? $this->kindOf($column['type_name']), owner: $owner, row: $values);
                if ($row[$name] === null && !$column['nullable']) {
                    // A table nobody wrote a row for by hand points at the first row of whatever it belongs to, and that of another owner at the second.
                    $row[$name] = str_ends_with($name, '_id') ? 1 + (int) in_array($owner, [self::STRANGER, self::OTHER_SHOP], true) : '';
                }
            }
        }
        DB::table($table)->insert(array_map(static fn (mixed $value): mixed => is_array($value) ? json_encode($value) : $value, $row));
    }

    private function makeTheTables(): void
    {
        foreach ($this->tables as $name => $table) {
            if (Schema::hasTable($name)) {
                Schema::drop($name);
            }
            Schema::create($name, function (Blueprint $blueprint) use ($name, $table): void {
                foreach ($table['columns'] as $column => $type) {
                    $this->addColumn(blueprint: $blueprint, name: $column, type: $type);
                }
                foreach ($table['unique'] ?? [] as $number => $columns) {
                    if (!in_array('text', array_map(static fn (string $column): string => $table['columns'][$column], $columns), true)) {
                        $blueprint->unique($columns, substr($name, 0, 50) . '_u' . $number);
                    }
                }
            });
        }

        foreach ([...glob(database_path('migrations/*.php')), ...glob(base_path('Modules/*/database/migrations/*.php'))] as $file) {
            if (!in_array(basename($file, '.php'), $this->held, true)) {
                (require $file)->up();
            }
        }
        foreach (Schema::getTableListing(schema: Schema::getCurrentSchemaName(), schemaQualified: false) as $table) {
            $this->tables[$table] ??= ['columns' => []];
        }
        unset($this->tables['sqlite_sequence'], $this->tables['migrations']);
        $this->widenWhatIsTooNarrowForAMark();
    }

    /** The migration of a column gives it the width of its values, such as a percentage, and a real engine refuses a mark in it. MySQL refuses a key that may be empty. */
    private function widenWhatIsTooNarrowForAMark(): void
    {
        foreach ($this->tables as $name => $table) {
            $key = array_merge(...array_column(array_filter(Schema::getIndexes($name), static fn (array $index): bool => $index['primary']), 'columns'));
            foreach (Schema::getColumns($name) as ['name' => $column, 'type' => $type]) {
                if (isset($table['columns'][$column])) {
                    continue;
                }
                $wider = match (true) {
                    preg_match('/^decimal\((\d+),(\d+)\)/', $type, $width) === 1 && $width[1] - $width[2] < Marks::NUMBER_LENGTH => 'decimal',
                    preg_match('/^(?:var)?char\((\d+)\)/', $type, $width) === 1 && $width[1] < Marks::WORD_LENGTH => 'text:191',
                    str_starts_with($type, 'smallint') => 'integer',
                    default => null,
                };
                if ($wider !== null) {
                    Schema::table($name, fn (Blueprint $blueprint) => $this->addColumn(blueprint: $blueprint, name: $column, type: $wider)
                        ->nullable(!in_array($column, $key, true))->change());
                }
            }
        }
    }

    /** The functions of MySQL the searches and the reports of the shop ask for. */
    private function teachSqliteTheFunctionsOfMysql(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return;
        }

        $functions = [
            'LOCATE' => [static fn (?string $needle, ?string $text): int => ($at = mb_stripos((string) $text, (string) $needle)) === false ? 0 : $at + 1, 2],
            'YEAR' => [static fn (?string $moment): ?int => $moment === null ? null : Carbon::parse($moment)->year, 1],
            'MONTH' => [static fn (?string $moment): ?int => $moment === null ? null : Carbon::parse($moment)->month, 1],
            'DATE_FORMAT' => [static fn (?string $moment, string $as): ?string => $moment === null ? null : Carbon::parse($moment)->format(strtr($as, ['%Y' => 'Y', '%m' => 'm', '%d' => 'd', '%H' => 'H', '%i' => 'i', '%s' => 's'])), 2],
        ];

        foreach ($functions as $name => [$function, $arguments]) {
            DB::connection()->getPdo()->sqliteCreateFunction($name, $function, $arguments);
        }
    }

    private function addColumn(Blueprint $blueprint, string $name, string $type): ColumnDefinition
    {
        [$kind, $default] = explode('=', $type, 2) + [1 => null];
        [$kind, $length] = explode(':', $kind) + [1 => null];
        $column = match (true) {
            $kind === 'id' => $blueprint->bigIncrements($name),
            $kind === 'flag' => $blueprint->tinyInteger($name),
            $kind === 'integer' => $blueprint->bigInteger($name),
            $kind === 'decimal' => $blueprint->decimal($name, 40, 20),
            $kind === 'moment' => $blueprint->dateTime($name),
            $kind === 'date' => $blueprint->date($name),
            $kind === 'time' => $blueprint->time($name),
            $kind === 'binary' => $blueprint->binary($name),
            $length !== null => $blueprint->string($name, (int) $length),
            default => $blueprint->longText($name),
        };
        if ($kind !== 'id') {
            $column->nullable();
        }
        if ($default !== null) {
            $column->default($default);
        }

        return $column;
    }

    private function kindOf(string $type): string
    {
        return match (true) {
            str_contains($type, 'tinyint') => 'flag',
            str_contains($type, 'int') => 'integer',
            preg_match('/(decimal|numeric|double|float|real)/', $type) === 1 => 'decimal',
            preg_match('/(datetime|timestamp)/', $type) === 1 => 'moment',
            in_array($type, ['date', 'time', 'json', 'blob'], true) => $type,
            // What MariaDB calls a JSON column, which refuses a word that is not JSON.
            $type === 'longtext' => 'json',
            default => 'text',
        };
    }

    /** @param array<string, mixed> $row */
    private function valueFor(string $table, string $column, string $type, string $owner, array $row): mixed
    {
        [$kind, $length] = explode(':', explode('=', $type)[0]) + [1 => Marks::WORD_LENGTH];

        return self::WORDS_WITH_A_MEANING["$table.$column"] ?? match (true) {
            str_ends_with($column, 'storage_type') => 'public',
            str_ends_with($column, 'country') || str_ends_with($column, 'locale') || str_ends_with($column, '_language') => null,
            "$table.$column" === 'payment_attempts.pays_from' => Crypt::encryptString(json_encode([
                'address' => $this->marks->word(column: "$table.$column", owner: $owner), 'agreedAt' => now()->toIso8601String(),
            ])),
            "$table.$column" === 'money_not_handed_over.source_id' => $owner === self::STRANGER ? 2 : 1,
            in_array("$table.$column", ['payment_attempts.payment_request_id', 'money_not_handed_over.payment_id'], true) => $this->marks->word(column: "$table.$column", owner: $owner),
            str_ends_with($column, '_id') || $column === 'referred_by' => $this->neighbour(column: $column, owner: $owner),
            $kind === 'flag' => (int) in_array($column, ['is_active', 'status', 'published', 'active_status', 'approved', 'is_checked'], true),
            $kind === 'integer' && in_array($column, ['status', 'is_active', 'priority', 'quantity', 'qty'], true) => 1,
            $kind === 'moment', $kind === 'date' => $this->momentFor($column, $kind),
            $kind === 'time' => '00:00:00',
            $kind === 'json' => json_encode(['mark' => $this->marks->word(column: "$table.$column", owner: $owner)]),
            $kind === 'binary' => null,
            $kind === 'decimal', $kind === 'integer' => $this->marks->number(column: "$table.$column", owner: $owner),
            (int) $length < Marks::WORD_LENGTH => null,
            default => $this->marks->word(column: "$table.$column", owner: $owner),
        };
    }

    private function momentFor(string $column, string $kind): ?string
    {
        if (preg_match(self::MOMENTS_THAT_DID_NOT_HAPPEN, $column) === 1) {
            return null;
        }
        $moment = preg_match(self::MOMENTS_TO_COME, $column) === 1 ? now()->addDays(20) : now()->subDay();

        return $kind === 'date' ? $moment->toDateString() : $moment->toDateTimeString();
    }

    /** What a row points at when nothing says otherwise. */
    private function neighbour(string $column, string $owner): ?int
    {
        $stranger = $owner === self::STRANGER;

        return match ($column) {
            'customer_id', 'user_id' => $stranger ? self::STRANGER_ID : self::CUSTOMER_ID,
            'seller_id', 'vendor_id', 'shop_id' => $owner === self::OTHER_SHOP ? self::OTHER_SHOP_ID : self::SHOP_ID,
            'product_id' => $owner === self::OTHER_SHOP ? self::OTHER_PRODUCT : self::PRODUCT,
            'order_id' => $stranger ? self::STRANGERS_ORDER : self::CUSTOMERS_ORDER,
            'order_details_id', 'order_detail_id', 'refund_request_id', 'order_discount_share_id' => $stranger ? 2 : 1,
            'delivery_man_id' => $stranger ? self::OTHER_RIDER_ID : self::RIDER_ID,
            'settlement_id' => $owner === self::OTHER_SHOP ? 2 : 1,
            'product_work_id', 'batch_id', 'order_fulfillment_id', 'provider_fulfillment_id' => $stranger || $owner === self::OTHER_SHOP ? 2 : 1,
            'admin_id', 'admin_role_id', 'supplier_id', 'warehouse_id', 'scope_id', 'place_id', 'run_id', 'account_id', 'oto_account_id', 'oto_return_id', 'group_id' => 1,
            default => null,
        };
    }

    private function setting(string $type, mixed $value): void
    {
        DB::table('business_settings')->insert(['type' => $type, 'value' => is_string($value) ? $value : json_encode($value)]);
    }

    /** A setting whose every value is private to the platform. @param list<string> $keys @param array<string, mixed> $plain */
    private function secretSetting(string $type, array $keys, array $plain = []): void
    {
        $values = $plain;
        foreach ($keys as $key) {
            $values[$key] = $this->marks->word(column: "business_settings.$type>$key", owner: self::PLATFORM);
        }
        $this->setting(type: $type, value: $values);
    }

    private function sayHowTheShopWorks(): void
    {
        DB::table('currencies')->insert(['id' => 1, 'name' => 'Saudi Riyal', 'symbol' => 'SR', 'code' => 'SAR', 'exchange_rate' => '1', 'status' => 1]);
        $picture = ['image_name' => 'logo.png', 'storage' => 'public'];
        foreach ([
            'system_default_currency' => '1', 'currency_model' => 'single_currency', 'currency_symbol_position' => 'left', 'decimal_point_settings' => '2',
            'language' => [['id' => 1, 'name' => 'english', 'direction' => 'ltr', 'code' => 'en', 'status' => 1, 'default' => true]],
            'pnc_language' => ['en'], 'business_mode' => 'multi', 'product_brand' => '1', 'digital_product' => '1', 'stock_limit' => '5', 'pagination_limit' => '20',
            'guest_checkout' => '1', 'blog_feature_active_status' => '1', 'cash_on_delivery' => ['status' => 1], 'digital_payment' => ['status' => 1],
            'offline_payment' => ['status' => 1], 'wallet_status' => '1', 'loyalty_point_status' => '1', 'loyalty_point_exchange_rate' => '10',
            'loyalty_point_item_purchase_point' => '5', 'loyalty_point_minimum_point' => '10', 'shipping_method' => 'sellerwise_shipping',
            'billing_input_by_customer' => '1', 'timezone' => 'Asia/Riyadh', 'country_code' => 'SA', 'seller_registration' => '1', 'vendor_registration' => '1',
            'company_name' => 'The shop', 'company_phone' => '+966500000000', 'company_email' => 'shop@example.test', 'shop_address' => 'Riyadh',
            'company_copyright_text' => 'The shop', 'company_web_logo' => $picture, 'company_mobile_logo' => $picture, 'company_footer_logo' => $picture,
            'company_fav_icon' => $picture, 'loader_gif' => $picture, 'company_web_logo_png' => $picture, 'shop_banner' => $picture, 'offer_banner' => $picture, 'bottom_banner' => $picture,
            'announcement' => ['status' => '1', 'color' => '#ffffff', 'text_color' => '#000000', 'announcement' => 'Open'],
            'cookie_setting' => ['status' => 1, 'cookie_text' => 'Cookies'], 'whatsapp' => ['status' => 1, 'phone' => '966500000000'],
            'maintenance_mode' => '0', 'colors' => ['primary' => '#1455ac', 'secondary' => '#f5b301', 'primary_light' => '#cfdfe2', 'panel-sidebar' => '#073b74'],
            'free_delivery_status' => '0', 'minimum_order_amount_status' => '0', 'minimum_order_amount_by_seller' => '0', 'featured_deal' => '1', 'order_verification' => '1',
            'upload_picture_on_delivery' => '1', 'ref_earning_status' => '1', 'ref_earning_exchange_rate' => '1', 'default_location' => ['lat' => '24.7', 'lng' => '46.7'],
            'map_api_status' => '1', 'refund_day_limit' => '7', 'delivery_country_restriction' => '0', 'delivery_zip_code_area_restriction' => '0',
            'temporary_close' => ['status' => 0], 'vacation_add' => ['status' => 0, 'vacation_start_date' => null, 'vacation_end_date' => null, 'vacation_note' => null],
            'admin_login_url' => 'admin', 'employee_login_url' => 'employee', 'app_deep_link' => ['playstore_redirect_url' => '', 'app_store_redirect_url' => ''],
            'bought_together_status' => '1', 'bought_together_limit' => '6', 'add_funds_to_wallet' => '1', 'minimum_add_fund_amount' => '1', 'maximum_add_fund_amount' => '1000',
            'maintenance_message_setup' => ['business_number' => 0, 'business_email' => 0, 'maintenance_message' => '', 'message_body' => ''],
            'product_live_viewers_status' => '0', 'zip_code_field_status' => '0', 'forgot_password_verification' => 'email', 'order_wise' => '0',
            'download_app_apple_stroe' => ['status' => 0, 'link' => ''], 'download_app_google_stroe' => ['status' => 0, 'link' => ''], 'loyalty_point_for_each_order' => '1',
            'company_reliability' => [], 'analytic' => '', 'invoice_settings' => ['terms_and_condition' => '', 'business_identity' => '', 'image' => $picture],
        ] as $type => $value) {
            $this->setting(type: $type, value: $value);
        }

        $this->secretSetting(type: 'mail_config', keys: ['name', 'host', 'driver', 'port', 'username', 'email_id', 'encryption', 'password'], plain: ['status' => 1]);
        $this->secretSetting(type: 'mail_config_sendgrid', keys: ['name', 'host', 'username', 'email_id', 'password'], plain: ['status' => 0]);
        $this->secretSetting(type: 'recaptcha', keys: ['secret_key'], plain: ['status' => 0, 'site_key' => 'the-site-key']);
        $this->secretSetting(type: 'fcm_credentials', keys: ['vapidKey', 'measurementId'], plain: ['apiKey' => '', 'authDomain' => '', 'projectId' => '', 'storageBucket' => '', 'messagingSenderId' => '', 'appId' => '']);
        $this->secretSetting(type: 'firebase_otp_verification', keys: ['web_api_key'], plain: ['status' => 0]);
        $this->secretSetting(type: 'delivery_syria', keys: ['token', 'username', 'password'], plain: ['status' => 0]);
        $this->secretSetting(type: 'storage_connection_s3_credential', keys: ['key', 'secret', 'region', 'bucket', 'url', 'end_point']);
        foreach (['push_notification_key', 'map_api_key_server', 'map_api_key', 'sales_commission', 'fcm_project_id', 'login_url_secret'] as $type) {
            $this->setting(type: $type, value: $this->marks->word(column: "business_settings.$type", owner: self::PLATFORM));
        }
        $login = [];
        foreach (['google', 'facebook'] as $medium) {
            $login[] = ['login_medium' => $medium, 'client_id' => 'the-client-id', 'status' => 1, 'client_secret' => $this->marks->word(column: 'business_settings.social_login>client_secret', owner: self::PLATFORM)];
        }
        $this->setting(type: 'social_login', value: $login);
        $this->setting(type: 'apple_login', value: [[
            'login_medium' => 'apple', 'client_id' => 'the-client-id', 'status' => 0, 'redirect_url' => '',
            ...array_map(fn (string $key): string => $this->marks->word(column: "business_settings.apple_login>$key", owner: self::PLATFORM), array_combine(['client_secret', 'team_id', 'key_id', 'service_file'], ['client_secret', 'team_id', 'key_id', 'service_file'])),
        ]]);

        foreach (['login_options' => ['manual_login' => 1, 'otp_login' => 0, 'social_login' => 1], 'social_media_for_login' => ['google' => 1, 'facebook' => 1, 'apple' => 0], 'phone_verification' => 0, 'email_verification' => 0] as $key => $value) {
            DB::table('login_setups')->insert(['key' => $key, 'value' => json_encode($value)]);
        }
        foreach (['ssl_commerz' => ['store_id', 'store_password'], 'stripe' => ['api_key', 'published_key'], 'paypal' => ['client_id', 'client_secret']] as $gateway => $keys) {
            $values = ['gateway' => $gateway, 'mode' => 'test', 'status' => '1'];
            foreach ($keys as $key) {
                $values[$key] = $this->marks->word(column: "addon_settings.live_values>$key", owner: self::PLATFORM);
            }
            DB::table('addon_settings')->insert([
                'id' => (string) str()->uuid(), 'key_name' => $gateway, 'live_values' => json_encode($values), 'test_values' => json_encode($values), 'settings_type' => 'payment_config',
                'mode' => 'test', 'is_active' => 1, 'additional_data' => json_encode(['gateway_title' => $gateway, 'gateway_image' => null, 'storage' => 'public']),
            ]);
        }
        DB::table('addon_settings')->insert([
            'id' => (string) str()->uuid(), 'key_name' => 'twilio', 'settings_type' => 'sms_config', 'mode' => 'live', 'is_active' => 0,
            'live_values' => json_encode(['gateway' => 'twilio', 'status' => 0, 'token' => $this->marks->word(column: 'addon_settings.live_values>token', owner: self::PLATFORM)]), 'test_values' => json_encode([]),
        ]);
        DB::table('system_tax_setups')->insert(['tax_type' => 'order_wise', 'tax_payer' => 'vendor', 'is_default' => 1, 'is_active' => 0, 'is_included' => 0]);
        $this->row('shipping_methods', self::PLATFORM, ['id' => 1, 'creator_id' => 1, 'creator_type' => 'admin', 'title' => 'By road', 'cost' => 12, 'duration' => '2 days', 'status' => 1]);
    }

    private function openTheShops(): void
    {
        $this->row('admin_roles', self::PLATFORM, ['id' => 1, 'module_access' => json_encode([]), 'status' => 1]);
        $this->row('admins', self::PLATFORM, ['id' => 1, 'admin_role_id' => 1]);
        $this->row('shops', self::PLATFORM, ['id' => 1, 'seller_id' => 0, 'author_type' => 'admin', 'slug' => 'the-shop', 'temporary_close' => 0, 'vacation_status' => 0, 'setup_guide' => null, 'setup_guide_app' => null]);
        foreach ([[self::SHOP_ID, self::SHOP, self::SHOP_TOKEN], [self::OTHER_SHOP_ID, self::OTHER_SHOP, self::OTHER_SHOP_TOKEN]] as [$id, $owner, $token]) {
            $this->row('sellers', $owner, ['id' => $id, 'status' => 'approved', 'auth_token' => $token, 'free_delivery_status' => 0, 'deleted_at' => null, 'pos_status' => 1]);
            $this->row('shops', $owner, ['id' => $id, 'seller_id' => $id, 'author_type' => 'vendor', 'slug' => "shop-$id", 'temporary_close' => 0, 'vacation_status' => 0, 'setup_guide' => null, 'setup_guide_app' => null]);
            $this->row('shipping_types', $owner, ['seller_id' => $id, 'shipping_type' => 'order_wise']);
            $this->row('shipping_methods', $owner, ['creator_id' => $id, 'creator_type' => 'seller', 'title' => 'By road', 'cost' => 12, 'duration' => '2 days', 'status' => 1]);
        }
        $this->row('delivery_men', self::PLATFORM, ['id' => self::RIDER_ID, 'seller_id' => 0, 'is_active' => 1, 'is_online' => 1, 'identity_image' => [], 'auth_token' => self::RIDER_TOKEN]);
        $this->row('delivery_men', self::STRANGER, ['id' => self::OTHER_RIDER_ID, 'seller_id' => 0, 'is_active' => 1, 'is_online' => 1, 'identity_image' => [], 'auth_token' => 'the-token-of-the-other-rider-which-is-long-enough-to-be-read']);
    }

    private function fillTheCatalogue(): void
    {
        foreach ([1 => [0, 0], 2 => [1, 1], 3 => [2, 2]] as $id => [$parent, $position]) {
            $this->row('categories', self::PLATFORM, ['id' => $id, 'name' => "Category $id", 'slug' => "category-$id", 'icon' => 'icon.png', 'parent_id' => $parent, 'position' => $position, 'home_status' => 1, 'priority' => 1]);
        }
        $this->row('brands', self::PLATFORM, ['id' => 1, 'name' => 'Brand', 'slug' => 'brand-1', 'status' => 1]);
        $this->row('attributes', self::PLATFORM, ['id' => 1, 'name' => 'Size']);
        $this->row('tags', self::PLATFORM, ['id' => 1, 'tag' => 'lamp']);
        DB::table('colors')->insert(['id' => 1, 'name' => 'Red', 'code' => '#FF0000']);

        foreach ([[self::IN_HOUSE_PRODUCT, 'admin', 1, self::PLATFORM], [self::PRODUCT, 'seller', self::SHOP_ID, self::SHOP], [self::OTHER_PRODUCT, 'seller', self::OTHER_SHOP_ID, self::OTHER_SHOP]] as [$id, $addedBy, $userId, $owner]) {
            $this->product(id: $id, addedBy: $addedBy, userId: $userId, owner: $owner);
        }
        $this->row('product_facts', self::PLATFORM, ['id' => 1, 'names' => ['en' => 'Skin type'], 'kind' => 'choices', 'category_ids' => null, 'may_narrow' => 1, 'is_on' => 1, 'place' => 1]);
        $this->row('product_fact_choices', self::PLATFORM, ['id' => 1, 'product_fact_id' => 1, 'names' => ['en' => 'Dry'], 'place' => 1]);
        foreach ([[self::PRODUCT, self::SHOP], [self::OTHER_PRODUCT, self::OTHER_SHOP]] as [$product, $owner]) {
            $this->row('product_fact_values', $owner, ['product_id' => $product, 'product_fact_id' => 1, 'product_fact_choice_id' => 1, 'words' => null]);
        }
        $this->row('product_cards', self::PLATFORM, ['id' => 1, 'storefront_country' => HomeCountry::code(), 'name' => 'Lamp', 'brand_id' => 1, 'category_id' => 1, 'pictured_by' => self::PRODUCT, 'variants' => ['Red-L'], 'closed_at' => null]);
        foreach ([[1, self::PRODUCT, self::SHOP_ID, self::SHOP], [2, self::OTHER_PRODUCT, self::OTHER_SHOP_ID, self::OTHER_SHOP]] as [$place, $product, $seller, $owner]) {
            $this->row('product_card_offers', $owner, ['product_card_id' => 1, 'product_id' => $product, 'seller_id' => $seller, 'variants' => ['Red-L' => 'Red-L'], 'place' => $place]);
            $this->row('product_card_requests', $owner, ['product_id' => $product, 'with_product_id' => self::IN_HOUSE_PRODUCT, 'seller_id' => $seller, 'status' => 'refused', 'waits_as' => null]);
        }
        $this->row('flash_deals', self::PLATFORM, ['id' => 1, 'title' => 'Flash', 'slug' => 'flash', 'deal_type' => 'flash_deal', 'status' => 1, 'featured' => 1, 'product_id' => null]);
        $this->row('flash_deals', self::PLATFORM, ['id' => 2, 'title' => 'Feature', 'slug' => 'feature', 'deal_type' => 'feature_deal', 'status' => 1, 'featured' => 1, 'product_id' => null]);
        foreach ([1, 2] as $deal) {
            foreach ([self::IN_HOUSE_PRODUCT, self::PRODUCT] as $product) {
                $this->row('flash_deal_products', self::PLATFORM, ['flash_deal_id' => $deal, 'product_id' => $product, 'discount' => 1, 'discount_type' => 'flat']);
            }
        }
        $this->row('deal_of_the_days', self::PLATFORM, ['title' => 'Today', 'product_id' => self::PRODUCT, 'discount' => 1, 'discount_type' => 'flat', 'status' => 1]);
        $this->row('most_demandeds', self::PLATFORM, ['product_id' => self::PRODUCT, 'status' => 1, 'banner' => 'banner.png']);
        foreach ([[1, 'admin', null, 'admin', self::IN_HOUSE_PRODUCT], [2, 'vendor', self::SHOP_ID, 'seller', self::PRODUCT]] as [$setup, $setupBy, $shop, $addedBy, $product]) {
            $this->row('stock_clearance_setups', self::PLATFORM, ['id' => $setup, 'setup_by' => $setupBy, 'user_id' => $shop ?? 1, 'shop_id' => $shop ?? 0, 'is_active' => 1, 'discount_type' => 'flat', 'discount_amount' => 1, 'offer_active_time' => 'always', 'show_in_homepage' => 1, 'show_in_homepage_once' => 0, 'show_in_shop' => 1]);
            $this->row('stock_clearance_products', self::PLATFORM, ['added_by' => $addedBy, 'user_id' => $shop ?? 1, 'product_id' => $product, 'setup_id' => $setup, 'shop_id' => $shop ?? 0, 'is_active' => 1, 'discount_type' => 'flat', 'discount_amount' => 1]);
        }
        foreach (['Main Banner', 'Popup Banner', 'Footer Banner', 'Main Section Banner'] as $type) {
            $this->row('banners', self::PLATFORM, ['banner_type' => $type, 'theme' => 'default', 'published' => 1, 'photo' => 'banner.png', 'url' => 'https://example.test/', 'resource_type' => 'product', 'resource_id' => self::PRODUCT]);
        }
        $this->row('blog_categories', self::PLATFORM, ['id' => 1, 'name' => 'News', 'slug' => 'news', 'status' => 1]);
        $this->row('blogs', self::PLATFORM, ['id' => 1, 'slug' => 'a-post', 'category_id' => 1, 'status' => 1, 'is_published' => 1, 'is_draft' => 0, 'writer' => 'The writer', 'title' => 'A post', 'description' => 'Text', 'image' => 'blog.png', 'publish_date' => now()->subDay()->toDateTimeString()]);
        $this->row('business_pages', self::PLATFORM, ['id' => 1, 'title' => 'About', 'slug' => 'about-us', 'description' => 'Text', 'status' => 1, 'default_status' => 1]);
        $this->row('notifications', self::PLATFORM, ['id' => 1, 'sent_by' => 'admin', 'sent_to' => 'customer', 'title' => 'News', 'description' => 'Text', 'status' => 1]);
        $this->row('social_medias', self::PLATFORM, ['name' => 'instagram', 'link' => 'https://example.test/', 'icon' => 'fa', 'status' => 1, 'active_status' => 1]);
        $this->row('help_topics', self::PLATFORM, ['question' => 'Why?', 'answer' => 'Because', 'status' => 1, 'type' => 'default']);
        foreach ([[1, 'admin', null, 0, self::PLATFORM], [2, 'seller', self::SHOP_ID, 0, self::SHOP], [3, 'admin', null, self::STRANGER_ID, self::STRANGER], [4, 'admin', null, self::CUSTOMER_ID, self::CUSTOMER]] as [$id, $addedBy, $seller, $customer, $owner]) {
            $this->row('coupons', $owner, ['id' => $id, 'added_by' => $addedBy, 'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => $addedBy === 'admin' ? 'inhouse' : 'seller', 'seller_id' => $seller, 'customer_id' => $customer, 'min_purchase' => 1, 'max_discount' => 5, 'discount' => 5, 'discount_type' => 'amount', 'status' => 1, 'limit' => 9, 'eligible_items' => null, 'audience' => null]);
        }
    }

    private function product(int $id, string $addedBy, int $userId, string $owner): void
    {
        $this->row('products', $owner, [
            'id' => $id, 'name' => "Lamp $id", 'slug' => "lamp-$id", 'added_by' => $addedBy, 'user_id' => $userId, 'seller_id' => null, 'shop_id' => $userId, 'product_type' => 'physical', 'digital_product_type' => null,
            'category_ids' => [['id' => '1', 'position' => 1], ['id' => '2', 'position' => 2], ['id' => '3', 'position' => 3]], 'category_id' => 1, 'sub_category_id' => 2, 'sub_sub_category_id' => 3, 'brand_id' => 1,
            'unit' => 'pc', 'unit_price' => 100, 'discount' => 2, 'discount_type' => 'flat', 'tax' => 0, 'tax_type' => 'percent', 'tax_model' => 'exclude', 'current_stock' => 50, 'minimum_order_qty' => 1, 'min_qty' => 1,
            'variation' => [['type' => 'Red-L', 'price' => 100, 'sku' => "SKU-$id", 'qty' => 50, 'purchase_price' => $this->marks->number(column: 'products.variation>purchase_price', owner: $owner)]],
            'colors' => ['#FF0000'], 'attributes' => ['1'], 'choice_options' => [['name' => 'choice_1', 'title' => 'Size', 'options' => ['L']]], 'images' => [['image_name' => 'lamp.png', 'storage' => 'public']],
            'color_image' => [], 'thumbnail' => 'lamp.png', 'details' => 'A lamp', 'digital_product_file_types' => [], 'digital_product_extensions' => [], 'digital_file_ready' => $this->marks->word(column: 'products.digital_file_ready', owner: $owner),
            'bought_together_ids' => null, 'status' => 1, 'request_status' => 1, 'published' => 1, 'featured' => 1, 'featured_status' => 1, 'shipping_cost' => 10, 'multiply_qty' => 1, 'free_shipping' => 0, 'refundable' => 1,
            'flash_deal' => 0, 'video_url' => null, 'video_provider' => null, 'weight_grams' => 100, 'is_shipping_cost_updated' => 0, 'code' => "CODE$id", 'preview_file' => null, 'legal_entity_id' => null,
        ]);
        $this->row('product_stocks', $owner, ['product_id' => $id, 'variant' => 'Red-L', 'sku' => "SKU-$id", 'price' => 100, 'qty' => 50]);
        $this->row('product_tag', $owner, ['product_id' => $id, 'tag_id' => 1]);
        $this->row('product_seos', $owner, ['product_id' => $id, 'title' => 'Lamp', 'description' => 'A lamp']);
    }

    private function letPeopleIn(): void
    {
        foreach ([[self::CUSTOMER_ID, self::CUSTOMER], [self::STRANGER_ID, self::STRANGER]] as [$id, $owner]) {
            $phone = '+96650000000' . $id;
            $this->marks->plant($phone, "users.phone", $owner);
            $this->row('users', $owner, ['id' => $id, 'phone' => $phone, 'is_active' => 1, 'is_temp_blocked' => 0, 'temp_block_time' => null, 'login_medium' => 'manual', 'is_phone_verified' => 1, 'is_email_verified' => 1, 'loyalty_point' => 100, 'wallet_balance' => $this->marks->number(column: 'users.wallet_balance', owner: $owner)]);
            foreach ([0, 1] as $billing) {
                $this->row('shipping_addresses', $owner, ['id' => $id * 10 + $billing, 'customer_id' => $id, 'is_guest' => 0, 'is_billing' => $billing, 'latitude' => '24.7', 'longitude' => '46.7', 'address_type' => 'home']);
            }
            $this->row('wishlists', $owner, ['customer_id' => $id, 'product_id' => self::PRODUCT]);
            $this->row('product_compares', $owner, ['user_id' => $id, 'product_id' => self::PRODUCT]);
            $this->row('reviews', $owner, ['id' => $id, 'customer_id' => $id, 'product_id' => self::PRODUCT, 'order_id' => $id === self::CUSTOMER_ID ? self::CUSTOMERS_ORDER : self::STRANGERS_ORDER, 'delivery_man_id' => null, 'rating' => 5, 'status' => 1, 'attachment' => []]);
            $this->row('support_tickets', $owner, ['id' => $id, 'customer_id' => $id, 'status' => 'open', 'type' => 'website_problem', 'priority' => 'low', 'attachment' => []]);
            $this->row('support_ticket_convs', $owner, ['support_ticket_id' => $id, 'admin_id' => null, 'attachment' => []]);
            foreach ([['seller_id' => self::SHOP_ID, 'delivery_man_id' => null], ['seller_id' => null, 'delivery_man_id' => $owner === self::STRANGER ? self::OTHER_RIDER_ID : self::RIDER_ID]] as $partner) {
                $this->row('chattings', $owner, ['user_id' => $id, 'admin_id' => null, 'shop_id' => $partner['seller_id'], 'attachment' => [], 'sent_by_customer' => 1, 'status' => 1, ...$partner]);
            }
            $this->row('restock_products', $owner, ['id' => $id, 'product_id' => self::PRODUCT, 'variant' => '']);
            $this->row('restock_product_customers', $owner, ['restock_product_id' => $id, 'customer_id' => $id, 'variant' => '']);
            $this->cart(owner: $owner, customer: $id, isGuest: 0);
        }
        foreach ([[self::GUEST_ID, self::GUEST], [self::OTHER_GUEST_ID, self::STRANGER]] as [$id, $owner]) {
            $this->row('guest_users', $owner, ['id' => $id, 'secret_hash' => null]);
            $this->row('shipping_addresses', $owner, ['id' => $id, 'customer_id' => $id, 'is_guest' => 1, 'is_billing' => 0, 'latitude' => '24.7', 'longitude' => '46.7', 'address_type' => 'home']);
            $this->cart(owner: $owner, customer: $id, isGuest: 1);
        }
    }

    private function cart(string $owner, int $customer, int $isGuest): void
    {
        $this->row('carts', $owner, [
            'customer_id' => $customer, 'cart_group_id' => "$customer-group", 'product_id' => self::PRODUCT, 'product_type' => 'physical', 'color' => '#FF0000', 'choices' => ['choice_1' => 'L'], 'variations' => ['color' => 'Red', 'Size' => 'L'],
            'variant' => 'Red-L', 'quantity' => 1, 'price' => 100, 'tax' => 0, 'discount' => 2, 'tax_model' => 'exclude', 'slug' => 'lamp-12', 'name' => 'Lamp 12', 'thumbnail' => 'lamp.png', 'seller_id' => self::SHOP_ID, 'seller_is' => 'seller',
            'shop_info' => 'Shop', 'shipping_cost' => 0, 'shipping_type' => 'order_wise', 'is_guest' => $isGuest, 'is_checked' => 1,
        ]);
    }

    private function takeOrders(): void
    {
        foreach ([[self::CUSTOMERS_ORDER, self::CUSTOMER_ID, 0, self::CUSTOMER], [self::STRANGERS_ORDER, self::STRANGER_ID, 0, self::STRANGER], [self::GUESTS_ORDER, self::GUEST_ID, 1, self::GUEST]] as $number => [$id, $customer, $isGuest, $owner]) {
            $address = [];
            foreach (['contact_person_name', 'phone', 'email', 'address', 'city', 'zip'] as $field) {
                $address[$field] = $this->marks->word(column: "orders.shipping_address_data>$field", owner: $owner);
            }
            $address += ['id' => $customer * 10, 'country' => 'Saudi Arabia', 'latitude' => '24.7', 'longitude' => '46.7', 'address_type' => 'home', 'is_billing' => 0];
            $this->row('orders', $owner, [
                'id' => $id, 'customer_id' => $customer, 'is_guest' => $isGuest, 'customer_type' => 'customer', 'order_status' => 'delivered', 'payment_status' => 'paid', 'payment_method' => 'cash_on_delivery', 'order_amount' => 100, 'init_order_amount' => 100,
                'total_tax_amount' => 0, 'paid_amount' => 100, 'discount_amount' => 0, 'discount_type' => null, 'coupon_code' => null, 'coupon_discount_bearer' => 'inhouse', 'shipping_responsibility' => 'sellerwise_shipping', 'shipping_method_id' => 1, 'shipping_cost' => 12,
                'order_group_id' => "group-$id", 'seller_id' => self::SHOP_ID, 'seller_is' => 'seller', 'shipping_address' => $customer * 10, 'shipping_address_data' => $address, 'billing_address' => $customer * 10, 'billing_address_data' => $address,
                'delivery_man_id' => $owner === self::STRANGER ? self::OTHER_RIDER_ID : self::RIDER_ID, 'order_type' => 'default_type', 'extra_discount' => 0, 'extra_discount_type' => null, 'refer_and_earn_discount' => 0, 'is_shipping_free' => 0, 'shipping_type' => 'order_wise', 'delivery_type' => 'self_delivery',
                'bring_change_amount' => 0, 'edit_due_amount' => 0, 'edit_return_amount' => 0, 'edited_status' => 0, 'currency_code' => null, 'currency_rate' => null, 'legal_entity_id' => null, 'included_tax_amount' => 0, 'tax_model' => 'exclude', 'tax_type' => 'order_wise',
                'free_delivery_bearer' => null, 'shipping_kind' => null, 'customs_quote' => null, 'entity_snapshot' => null, 'is_pause' => '0', 'payment_by' => null, 'checked' => 1,
            ]);
            $copy = (array) DB::table('products')->find(self::PRODUCT);
            $copy['purchase_price'] = $this->marks->number(column: 'order_details.product_details>purchase_price', owner: self::SHOP);
            $this->row('order_details', $owner, [
                'id' => $number + 1, 'order_id' => $id, 'product_id' => self::PRODUCT, 'seller_id' => self::SHOP_ID, 'seller_is' => 'seller', 'product_details' => $copy, 'qty' => 1, 'price' => 100, 'discount' => 0, 'tax' => 0, 'tax_model' => 'exclude', 'variant' => 'Red-L',
                'variation' => ['color' => 'Red', 'Size' => 'L'], 'delivery_status' => 'delivered', 'payment_status' => 'paid', 'discount_type' => 'discount_on_product', 'shipping_method_id' => 1, 'refund_request' => $number, 'currency_code' => null, 'currency_rate' => null,
                'bundle_discount' => 0, 'included_tax' => 0,
            ]);
            $this->row('refund_requests', $owner, ['id' => $number + 1, 'order_details_id' => $number + 1, 'customer_id' => $customer, 'status' => 'pending', 'product_id' => self::PRODUCT, 'order_id' => $id, 'images' => []]);
            $this->row('offline_payments', $owner, ['order_id' => $id, 'payment_info' => ['method_name' => 'Bank', 'the_note' => $this->marks->word(column: 'offline_payments.payment_info', owner: $owner)]]);
        }
        $this->row('offline_payment_methods', self::PLATFORM, ['id' => 1, 'method_name' => 'Bank', 'method_fields' => [['input_name' => 'IBAN', 'input_data' => 'SA00']], 'method_informations' => [['customer_input' => 'name', 'customer_placeholder' => 'name', 'is_required' => 1]], 'status' => 1]);
    }

    /** A shop with a public profile and what it recommends, in an installation that has not switched the profiles on. */
    private function writeDownWhoIsWho(): void
    {
        $type = DB::table('profile_types')->where('key', 'vendor')->value('id');
        $this->row('public_profiles', self::SHOP, ['id' => 1, 'type_id' => $type, 'seller_id' => self::SHOP_ID, 'shop_id' => self::SHOP_ID, 'slug' => 'a-shop-with-a-profile', 'status' => 'active', 'gender' => null]);
        $this->row('profile_type_links', self::SHOP, ['profile_id' => 1, 'type_id' => $type]);
        $this->row('profile_addresses', self::SHOP, ['profile_id' => 1, 'slug' => 'a-shop-with-a-profile']);
        $this->row('profile_setting_sheets', self::PLATFORM, ['id' => 1, 'scope' => 'store', 'scope_id' => 0, 'storefront_country' => '', 'live' => ['system.on' => false], 'draft' => null, 'publish_at' => null]);
        $this->row('profile_setting_revisions', self::PLATFORM, ['sheet_id' => 1, 'revision' => 1, 'values' => ['system.on' => false]]);
        $this->row('profile_setting_files', self::PLATFORM, ['called' => 'settings.json', 'content' => ['holds' => [], 'agreements' => [], 'left_out' => []], 'before' => null, 'after' => null]);
        $this->row('profile_names', self::PLATFORM, ['type_id' => $type, 'storefront_country' => '', 'place' => 'one', 'form' => 'any', 'locale' => 'xx']);
        $this->row('profile_collections', self::SHOP, ['id' => 1, 'profile_id' => 1, 'kind' => 'picks']);
        $this->row('profile_collection_products', self::SHOP, ['collection_id' => 1, 'product_id' => self::PRODUCT]);
        $this->row('profile_followers', self::CUSTOMER, ['profile_id' => 1, 'user_id' => self::CUSTOMER_ID]);
        $this->row('profile_members', self::SHOP, ['id' => 1, 'seller_id' => self::SHOP_ID, 'profile_id' => 1, 'abilities' => ['words'], 'state' => 'invited']);
        $this->row('profile_applications', self::STRANGER, ['type_id' => $type, 'f_name' => 'Asks', 'l_name' => 'Alone', 'email' => 'asks@example.test']);
        $this->row('profile_letters', self::SHOP, ['member_id' => 1, 'kind' => 'accepted', 'about' => 'once']);
        $this->row('profile_change_requests', self::SHOP, ['profile_id' => 1, 'seller_id' => self::SHOP_ID, 'state' => 'waiting', 'content' => []]);
        $this->row('profile_links', self::SHOP, ['id' => 1, 'profile_id' => 1, 'campaign_id' => 1, 'opens' => 'page', 'opens_id' => 0, 'is_active' => true]);
        $this->row('profile_coupons', self::SHOP, ['profile_id' => 1, 'coupon_id' => 1]);
        $this->row('profile_order_credits', self::CUSTOMER, ['order_id' => self::CUSTOMERS_ORDER, 'profile_id' => 1, 'basis' => 'link', 'link_id' => 1, 'coupon_id' => null, 'days' => 30]);
        $this->row('profile_commission_rules', self::PLATFORM, ['id' => 1, 'root_id' => 1, 'scope' => 'shop', 'scope_id' => 0, 'profile_id' => null, 'storefront_country' => '', 'kind' => 'percent', 'base' => 'paid_goods', 'steps' => null, 'approved_at' => null, 'refused_at' => null]);
        $this->row('profile_commission_lines', self::SHOP, ['id' => 1, 'order_id' => self::CUSTOMERS_ORDER, 'order_details_id' => 1, 'profile_id' => 1, 'product_id' => self::PRODUCT, 'rule_id' => 1, 'parts' => null, 'terms' => [], 'is_trial' => true, 'status' => 'waiting', 'held_for' => null, 'notice' => null, 'statement_id' => null, 'legal_entity_id' => 0]);
        $this->row('profile_commission_movements', self::SHOP, ['line_id' => 1, 'kind' => 'written', 'reference_type' => 'order', 'reference_id' => self::CUSTOMERS_ORDER]);
        $this->row('profile_ledger_entries', self::SHOP, ['id' => 1, 'profile_id' => 1, 'legal_entity_id' => 0, 'type' => 'commission', 'reference_type' => 'movement', 'reference_id' => 1]);
        $this->row('profile_statements', self::SHOP, ['profile_id' => 1, 'legal_entity_id' => 0, 'after_entry_id' => 0, 'until_entry_id' => 1, 'status' => 'draft', 'open_key' => null]);
    }

    /** One stream to a company in Odoo that is shut, in an installation that has not switched the engine on, with something in each of its books. */
    private function tieTheShopToOdoo(): void
    {
        $ofTheOrder = ['local_type' => 'order', 'local_id' => (string) self::CUSTOMERS_ORDER, 'local_line' => '', 'local_version' => '1'];
        $ofTheProduct = ['local_type' => 'product', 'local_id' => (string) self::PRODUCT, 'local_line' => ''];

        $this->row('odoo_installations', self::PLATFORM, ['id' => 1, 'is_on' => 0]);
        $this->row('odoo_databases', self::PLATFORM, ['id' => 1, 'basis' => 'uuid']);
        $this->row('odoo_connections', self::PLATFORM, ['account_id' => 1, 'database_id' => 1, 'found' => []]);
        $this->row('odoo_shapes', self::PLATFORM, ['account_id' => 1, 'model' => 'sale.order', 'is_there' => 1, 'fields' => []]);
        $this->row('odoo_scopes', self::PLATFORM, ['id' => 1, 'account_id' => 1, 'database_id' => 1, 'company_id' => 1, 'legal_entity_id' => null, 'storefront_country' => '', 'channel' => '', 'is_open' => 0]);
        $this->row('odoo_policies', self::PLATFORM, ['scope_id' => 1, 'domain' => 'sales', 'direction' => 'off', 'decides' => 'ask', 'fields' => [], 'operations' => [], 'settings' => [], 'preview' => null]);
        $this->row('odoo_stops', self::PLATFORM, ['level' => 'domain', 'of' => 'prices']);
        $this->row('odoo_links', self::PLATFORM, ['scope_id' => 1, 'model' => 'product.product', 'remote_id' => 1, ...$ofTheProduct]);
        $this->row('odoo_events', self::CUSTOMER, ['id' => 1, 'scope_id' => 1, 'domain' => 'sales', 'storefront_country' => null, 'legal_entity_id' => null, 'channel' => '', 'state' => 'held', ...$ofTheOrder]);
        $this->row('odoo_writes', self::CUSTOMER, ['scope_id' => 1, 'event_id' => 1, 'domain' => 'sales', 'model' => 'sale.order', 'on_id' => null, 'remote_id' => null, 'state' => 'unknown', ...$ofTheOrder]);
        $this->row('odoo_heard', self::PLATFORM, ['scope_id' => 1, 'domain' => 'partners', 'model' => 'res.partner', 'remote_id' => 1, 'state' => 'needs_person', 'result' => 'needs_tying']);
        $this->row('odoo_cursors', self::PLATFORM, ['scope_id' => 1, 'domain' => 'partners', 'model' => 'res.partner']);
        $this->row('odoo_conflicts', self::PLATFORM, ['scope_id' => 1, 'domain' => 'catalogue', 'model' => 'product.product', 'remote_id' => 1, 'state' => 'open', ...$ofTheProduct]);
        $this->row('odoo_approvals', self::CUSTOMER, ['scope_id' => 1, 'state' => 'asked', ...$ofTheOrder]);
        $this->row('odoo_trail', self::PLATFORM, ['scope_id' => 1, 'what' => 'scope_added', 'before' => null, 'after' => []]);
        foreach ([1 => self::SHOP, 2 => self::OTHER_SHOP] as $remote => $owner) {
            $this->row(table: 'odoo_trade_price_rules', owner: $owner, values: ['scope_id' => 1, 'remote_id' => $remote, 'pricelist_id' => 1, 'storefront_country' => 'SA']);
            $this->row(table: 'shop_expense_goods_parts', owner: $owner, values: ['expense_id' => 1, 'choice_id' => 1, 'purchase_order_id' => 1, 'purchase_order_item_id' => $remote]);
        }
    }

    private function putSomethingInEveryOtherTable(): void
    {
        foreach ([1, 2] as $work) {
            $this->row('product_works', self::PLATFORM, ['id' => $work]);
        }
        foreach (array_keys($this->tables) as $table) {
            if (in_array($table, self::LEFT_EMPTY, true) || DB::table($table)->exists()) {
                continue;
            }
            $columns = Schema::getColumnListing($table);
            $owners = match (true) {
                in_array('customer_id', $columns, true) || in_array('user_id', $columns, true) || in_array('order_id', $columns, true) => [self::CUSTOMER, self::STRANGER],
                in_array('seller_id', $columns, true) || in_array('product_id', $columns, true) => [self::SHOP, self::OTHER_SHOP],
                default => [self::PLATFORM],
            };
            foreach ($owners as $owner) {
                $this->row(table: $table, owner: $owner);
            }
        }
    }
}
