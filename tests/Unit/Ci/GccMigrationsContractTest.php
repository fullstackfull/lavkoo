<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;
use Tests\Support\PlatformWriteScanner;

/**
 * Every migration this programme adds can be run again after a run that stopped half way, and only ever adds (M2-16).
 *
 * ## Why a half-applied run is the case that matters
 *
 * A deploy of six markets onto a live single-market shop runs these migrations against a database nobody here has seen. A statement that
 * takes a metadata lock and times out, a connection the proxy drops, a runner killed by its own ceiling: each leaves the batch PART applied,
 * and Laravel has no record of a migration it did not finish, so `migrate` runs that file again from the top. An unguarded
 * `Schema::create('platform_admin_grants', ...)` then meets its own table and the deploy dies on the second attempt, with the first half
 * already in place and no way forward but by hand. The guard is one line and the absence of it is only visible on the day it costs the most,
 * which is why this is a scan and not a review note.
 *
 * ## What it reads, and why from the source
 *
 * The migration SOURCE, not a database: a new migration is caught by the file that adds it, in a job that needs no engine, rather than by
 * the deploy that runs it. For each file of this programme:
 *
 *   - every `Schema::create(X, ...)` needs a `hasTable(X)` somewhere up() can reach;
 *   - every `Schema::table(X, ...)` that adds a COLUMN needs a `hasColumn(X, ...)`;
 *   - `up()` may not drop, rename or `change()` anything: expand-only is what makes the old code keep working beside the new;
 *   - raw DDL, which no scan of the Blueprint API can read, has to be listed and read by a person;
 *   - `down()` must exist, so what was added can be taken back.
 *
 * The argument is matched AS WRITTEN rather than resolved to a table name. `Schema::create(self::TABLE, ...)` is satisfied by
 * `hasTable(self::TABLE)` and `Schema::table($name, ...)` inside a loop by `hasColumn($name, $column)` -- the thirteen files that name their
 * tables through a constant or a loop variable are read exactly as well as the ones that quote a literal, which a name resolver could not
 * do.
 *
 * Only what `up()` can REACH is read: its own body and, transitively, the private methods it calls. The first version read the whole file
 * with the `down()` body cut out, and it accused two migrations of dropping a column on the way up when the `dropColumn` was in a helper
 * only the rollback calls (`add_stock_allocation`, `add_purchase_order_sources_to_cost_tables`). A guard that cries wolf gets an exemption
 * written for it, which is the failure this file exists to prevent.
 *
 * ## The boundary, and why it is pinned by a count
 *
 * `2026_11_05_100000` is the first migration of this programme; the 300 before it are the single-market platform's and are not rewritten.
 * A new migration dated into that era would escape this contract silently, so the count of the files before the boundary is pinned: adding
 * one fails here and has to be explained rather than discovered.
 *
 * Two allow lists hold the files whose guard is of another shape, each with the reason. An entry that no longer violates the rule it is
 * listed for, or that names a file that is gone, fails too -- so the list cannot rot into a general exemption.
 */
class GccMigrationsContractTest extends TestCase
{
    /** The first migration of this programme. The platform's own are dated 2026_05_10 and earlier. */
    private const FIRST_OF_THIS_PROGRAMME = '2026_11_05_100000';

    /**
     * How many migration files are dated before the boundary. Pinned so that a new file BACKDATED into the platform's era -- which would
     * not be read by any test below -- fails here instead of passing unseen.
     */
    private const MIGRATIONS_BEFORE_THE_BOUNDARY = 300;

    /** `Schema::create` without a `hasTable`, and why re-running it is safe all the same. */
    private const CREATES_WITHOUT_A_GUARD = [];

    /** A column added without a `hasColumn`, and why re-running it is safe all the same. */
    private const COLUMNS_ADDED_WITHOUT_A_GUARD = [
        '2027_03_27_100000_let_two_empty_fields_be_empty_again.php'
            => 'adds no column: it lets two that exist be empty, and only where getColumns() says they may not be, so a second run does nothing',
    ];

    /** A migration that drops, renames or changes on the way up, and why that is what the change needed. */
    private const NOT_EXPAND_ONLY = [
        '2027_04_03_100000_carry_three_decimals_on_purchase_orders.php'
            => 'widens the scale of four amounts of an order to a supplier (24,2 -> 25,3), so that a cost of 1.375 is kept as it is; widening a decimal '
            . 'loses nothing (100.00 becomes 100.000), and the columns are written by code that was there before',
        '2027_05_04_100000_give_people_a_commission_and_books_of_their_own.php'
            => 'one order may be shared by two people: the wide unique key is laid before the narrow one goes, so no row stands without a key at any moment',
        '2027_03_27_100000_let_two_empty_fields_be_empty_again.php'
            => 'lets two columns be empty that refused it, so every write the code before it makes is still taken and no row changes; a column '
            . 'beside them could not do it, because the existing writers write these',
        '2026_12_14_100000_carry_three_decimals_on_provider_fulfillment_money.php'
            => 'widens the SCALE of five decimal columns (14,2 -> 14,3) so a fils amount is not rounded away on the way in, which a new '
            . 'column beside them could not do: the existing writers write these. Widening a decimal is lossless (12.34 becomes 12.340) '
            . 'and the migration re-runs: setScaleTo() reads the current scale and does nothing when it is already three',
        '2026_12_15_100000_carry_three_decimals_on_myfatoorah_refund_money.php'
            => 'the same shape as the entry above, for the three columns a gateway refund is computed from (24,2 -> 24,3): '
            . 'myfatoorah_refunds.amount and the attempt\'s expected_amount and captured_amount, which are what the headroom is read '
            . 'from. A column beside them could not do it either -- the existing writers write these -- and leaving the scale at two '
            . 'would store a payment of 10.005 as 10.01 and hand the refund path a ceiling five fils above what was paid, which is the '
            . 'over-refund D2-10 exists to prevent. Widening a decimal is lossless (150.00 becomes 150.000) and change() to the scale a '
            . 'column already has is the same statement again, so the migration re-runs',
        '2026_12_23_100000_add_country_to_provider_credentials_and_cities.php'
            => 'replaces the key (provider, external_id) with (provider, country, external_id) so two countries may map their own city of '
            . 'that id. The wide key is added BEFORE the narrow one is dropped, so there is no window in which a city could be imported '
            . 'twice; both steps ask hasIndex() first and are skipped when they are already done',
        '2026_12_28_100000_add_country_to_address_city_aliases.php'
            => 'the same shape for address_city_aliases.normalized_alias, which was unique platform-wide: one country recording "al khobar" '
            . 'would have stopped every other country recording its own, and the legacy matcher would have resolved a typed city to ANOTHER '
            . "country's. Wide key first, narrow key dropped after, each guarded by hasIndex()",
        '2026_11_30_120000_widen_orders_transaction_ref.php'
            => 'LENGTHENS one varchar, orders.transaction_ref from 30 to 100, which is the one shape of change() that cannot narrow '
            . 'anything: every stored reference is at most 30 characters and stays exactly as it is, nothing is truncated and nothing '
            . 'is rewritten. A column beside it could not do it -- the order\'s own copy is what the original-payment refund joins '
            . 'payment_requests on, and a short copy made the join miss and refunded the buyer at TODAY\'s rate instead of the rate '
            . 'they paid at. 100 rather than 32 to match payment_requests.transaction_id, so a reader does not have to know two widths '
            . 'for one reference; chosen by the owner on 2026-11-30 over joining through payment_requests instead. The migration asks '
            . 'hasTable() and hasColumn() first and re-runs, and its down() is deliberately not a narrowing. The rule this entry is an '
            . 'exception to reads change() and cannot see which direction it goes, which is the right way round for a guard: a '
            . 'widening has to be argued, not assumed',
        '2027_01_07_100000_add_market_to_inventory_pools.php'
            => 'the third of this shape, and the owner chose it on 2026-11-26 over splitting the drop into a later migration '
            . '(docs/gcc/M-656-STOCK-POOL-UNIQUE-KEY-EXPAND-ONLY.md records both options and what was measured). It replaces the key '
            . '(location_id, product_id, variant_key) with (storefront_country, location_id, product_id, variant_key) so two markets may '
            . 'each hold their own pool of a shelf and product they share -- which the narrow key refuses, so the drop cannot be left out '
            . 'of the plan, only moved. Wide key added BEFORE the narrow one is dropped and each step asks hasIndex() first, as both '
            . 'entries above do. What makes it safe for code running before the deploy was MEASURED on MariaDB rather than argued: the '
            . "market column defaults to '', so every row that code writes still collides on the WIDE key -- the pre-deploy duplicate is "
            . "refused with 'Duplicate entry for key ipool_market_location_product_variant_unique', and the FOR UPDATE on that row keeps "
            . 'the single-writer guarantee it always had. The column is an empty string and not NULL for exactly that reason: two keys '
            . 'containing NULL do not collide on MySQL or MariaDB',
        '2027_01_22_100000_add_storefront_and_entity_to_sales_channel_accounts.php'
            => 'the fourth of this shape. It replaces the key (channel, environment, external_account_id) with '
            . '(channel, environment, external_account_id, storefront_country) so one Trendyol or Amazon seller id may be an account per '
            . 'market, each with its own credentials and its own approvals (H2-06) -- which the narrow key refuses, so the drop cannot be '
            . 'left out of the plan. Wide key added BEFORE the narrow one is dropped and each step asks hasIndex() first, as the three '
            . "entries above do. Code running before the deploy is unaffected: the market column defaults to '', so every account such "
            . 'code creates still collides on the WIDE key exactly as it did on the narrow one, and the market is backfilled only by '
            . 'sales-channels:account-market-backfill. The column is an empty string and not NULL for the reason the inventory-pool entry '
            . 'records: two keys containing NULL do not collide on MySQL or MariaDB',
        '2027_02_21_143800_number_myfatoorah_payments_per_merchant_account.php'
            => 'the fifth of this shape, decided under the owner\'s delegation of 2026-12-20 on 2026-12-22. It replaces the key (payment_id) '
            . 'with (payment_id, gateway_account_id, mode) so two merchant accounts may each keep their own payment of one number, which the '
            . 'narrow key refuses, so the drop cannot be left out of the plan, only moved. Wide key added BEFORE the narrow one is dropped '
            . 'and each step asks hasIndex() first, as the entries above do. Code running before the deploy is unaffected: the account '
            . 'column defaults to 0 and not NULL, so a row that code writes still collides on the wide key, measured on SQLite and on '
            . 'MariaDB by TwoMerchantsMayNumberTwoPaymentsAlikeTest',
        '2027_02_22_100000_record_the_account_a_shipment_is_sent_under.php'
            => 'the sixth of this shape. It replaces the key (provider, provider_reference) of a shipment with (provider, '
            . "fulfillment_account_country, provider_reference), because two companies are two customers of one carrier and each is given "
            . 'its order numbers from the beginning, so the narrow key would refuse the second company a number the first one has. Wide '
            . 'key added BEFORE the narrow one is dropped and each step asks hasIndex() first. Code running before the deploy sends every '
            . "shipment under the platform-wide account, whose country is '', so a reference such code stores twice is still refused",
        '2027_02_22_100100_keep_each_accounts_lists_apart.php'
            => 'the same shape for the four lists an account of a carrier keeps: what it calls its items, what they are matched to, the '
            . 'spellings of its cities and when it was last heard from. Two accounts number their items from the same beginning, so the '
            . 'narrow keys would let one overwrite the other. Wide key added BEFORE the narrow one is dropped, each step asks hasIndex() '
            . "first, and the country defaults to '', under which every row that older code writes still collides as it did",
        '2027_02_21_151900_add_legal_entity_to_odoo_mappings_and_reconciliations.php'
            => 'the same shape, on two tables of the books. It puts legal_entity_id in front of the keys of odoo_account_mappings and '
            . 'odoo_reconciliations, so two companies whose Odoo servers both number their first company 1 may each map one fact and close one '
            . 'period (G1-12, g:342) -- which the narrow keys refuse, so the drop cannot be left out of the plan. Each wide key is added BEFORE '
            . 'its narrow one is dropped and every step asks hasIndex() first, as the entries above do. Code running before the deploy finds a '
            . 'row by the columns it always asked, which are all still there, and what it creates gets the default 0 and collides on the wide key '
            . 'as it did on the narrow one. The column is 0 and not NULL for the reason the inventory-pool entry records',
        '2027_03_08_100100_carry_three_decimals_and_a_currency_on_payment_routing_limits.php'
            => 'widens the SCALE of the two limits of a payment routing rule (two places -> three), as the two entries above for shipments and '
            . 'gateway refunds do and for the same reason: the rule screen writes these, and a limit of 10.005 dinars was rounded on the way '
            . 'in. Widening a decimal is lossless (100.00 becomes 100.000), code running before the deploy goes on writing two places into '
            . 'it, and change() to the scale a column already has is the same statement again, so the migration re-runs',
        '2027_03_09_110100_let_the_storefront_backfill_journal_name_its_rows.php'
            => 'lets storefront_backfill_journal.from_id and to_id be EMPTY, and changes nothing else about them. A payment is keyed by a UUID, '
            . 'so its batch has a range of text and no number to put in either: the text pair is added beside them, and a number column that '
            . 'still demanded one would have to be given a number that is not a key. Letting a column be empty is lossless -- every line keeps '
            . 'its range -- and code from before the deploy fills both on every line it writes, so nothing it does is refused. The migration '
            . 're-runs, and its down() is refused while a line carries a text range or names its rows',
        '2027_03_12_100000_keep_the_account_of_a_replaced_merchant.php'
            => 'the same shape, on the gateway accounts. It replaces the key (storefront_country, gateway, environment) with the same three '
            . 'and in_use, so that the account of a merchant that was replaced stays beside the one in use for the payments it took -- which '
            . 'the narrow key refuses, so the drop cannot be left out of the plan. Wide key added BEFORE the narrow one is dropped and each '
            . 'step asks hasIndex() first. Code running before the deploy is unaffected: in_use defaults to 1, so a second account that code '
            . 'opens still collides. It is NULL, which no unique key compares, for a replaced account alone, and only this change writes that',
        '2027_03_17_103000_let_a_legal_receipt_name_the_text_that_was_shown.php'
            => 'lets legal_document_id, document_version and document_hash of storefront_legal_acceptances be EMPTY, and changes nothing else '
            . 'about them. A page of the platform has no document, and a version nobody published has no text to hash: a column that still '
            . 'demanded one would have to be given a document the customer never saw. Letting a column be empty is lossless -- every receipt '
            . 'keeps what it holds -- and code from before the deploy fills all three on every receipt it writes. The migration re-runs, and '
            . 'its down() is refused while a receipt names what was shown',
        '2027_03_25_100000_let_four_amounts_reach_a_million.php'
            => 'widens four amounts that held at most 999,999.99 to the twenty digits every other amount of an order has, so nothing that is stored is '
            . 'cut and code running before the deploy writes and reads them as it did. Measured on MariaDB on 2026-12-26: 24,000 orders, 51,983 lines, '
            . '400 coupons and 2,239 uses hold the same values after it as before, in 4 seconds. change() to the size a column already has is the same statement again, so it re-runs',
        '2027_08_01_100500_hold_a_reference_within_its_merchant.php' => 'the wide unique key is laid before the narrow one goes, and older code writes two empty columns, for which the wide key is as narrow as the old one',
        '2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country.php' => 'the wide unique key is laid before the narrow one goes, and the default 0 keeps the rows of older code colliding as they did',
    ];

    /**
     * Raw DDL on the way up, which the Blueprint scan above cannot read a guard from, and what makes each re-runnable. Listed rather than
     * forbidden: a live ALTER wants ALGORITHM=INPLACE, LOCK=NONE and a lock_wait_timeout, and the query builder writes none of them.
     */
    private const RAW_DDL = [
        '2026_11_06_100000_widen_order_details_delivery_status_for_fulfillment.php'
            => 'LegacyColumnWidener::widenString() builds one ALTER TABLE ... MODIFY COLUMN from what information_schema says the column is '
            . 'now, returns without a statement when it is already wide enough, and gives up after a bounded lock wait, altering nothing',
        '2026_11_06_100100_widen_order_details_variation_for_fulfillment.php'
            => 'the same widener on order_details.variation',
        '2026_11_27_100000_add_order_currency_to_order_money_rows.php'
            => 'ADD COLUMN with ALGORITHM=INPLACE, LOCK=NONE so the money tables of a live shop are not locked for writes; the columns it '
            . 'adds are read with hasColumn() first and the statement is built only for the ones that are missing',
        '2027_03_08_100000_add_order_currency_to_the_rest_of_the_order_money_rows.php'
            => 'the same statement, asked for in the same way, for the four tables that migration left out; it adds an index on order_id in the '
            . 'same ALTER, only where getIndexes() shows none that begins with that column',
    ];

    /** A migration with no `down()`, and why nothing can be taken back. */
    private const WITHOUT_A_ROLLBACK = [];

    /**
     * Columns added to a table that already exists WITHOUT being nullable and without a default, with the reason each is safe anyway. A
     * column like that is additive -- it drops nothing -- and still stops a half-deployed application dead: the code that ran a second
     * before the migration writes a row without it and the engine refuses the insert. Empty, and meant to stay empty.
     *
     * @var array<string, string>
     */
    private const NOT_NULL_WITHOUT_A_DEFAULT = [];

    /** Methods a `Schema::table` callback may call without adding a column: an index or a key needs no `hasColumn`. */
    private const NOT_A_COLUMN = [
        'index', 'unique', 'primary', 'spatialIndex', 'fullText', 'foreign', 'rawIndex',
        'dropIndex', 'dropUnique', 'dropPrimary', 'dropForeign', 'dropColumn', 'dropIfExists',
        'references', 'on', 'onDelete', 'onUpdate', 'cascadeOnDelete', 'nullOnDelete', 'restrictOnDelete', 'name', 'algorithm',
    ];

    public function test_the_boundary_of_this_programme_is_where_it_was(): void
    {
        $all = $this->allMigrationFiles();
        $this->assertNotEmpty($all, 'no migration files were found, so this guard proved nothing');

        $before = array_values(array_filter(
            array_map('basename', $all),
            static fn (string $file): bool => strcmp(substr($file, 0, 17), self::FIRST_OF_THIS_PROGRAMME) < 0,
        ));

        $this->assertCount(
            self::MIGRATIONS_BEFORE_THE_BOUNDARY,
            $before,
            'A migration file is dated before ' . self::FIRST_OF_THIS_PROGRAMME . ', the first of this programme, so none of the rules below '
            . 'read it. If it is really the platform\'s own, raise MIGRATIONS_BEFORE_THE_BOUNDARY and say why in the commit; if it is new, '
            . 'date it after the boundary.',
        );

        $this->assertNotEmpty($this->migrationsOfThisProgramme(), 'no migration of this programme was found, so the rules below read nothing');
    }

    /**
     * Every `up()` of this programme can be found, which is what makes the four rules below read anything at all.
     *
     * **Measured on 2026-11-29, and it is why `migrationsOfThisProgramme()` strips comments.** `methodBodies()` walks braces and skips
     * over string literals, and it was handed the RAW source -- so an apostrophe inside a `//` comment in `up()` opened a string that
     * never closed, the brace never matched, `up` was missing from the bodies, and the file escaped ALL FOUR rules in silence. Fifteen of
     * this programme's migrations were in that state, fourteen of them for weeks: a create with no `hasTable`, a drop on the way up or a
     * NOT NULL column with no default in any of them would have been reported by nothing. Reading through
     * `PlatformWriteScanner::codeOf()` -- the one comment stripper in this repository -- made all fifteen readable and revealed no new
     * violation, so no migration had been hiding one; the guard had simply stopped looking. This test is here so that a silently
     * unreadable `up()` fails instead of exempting its file.
     */
    public function test_the_up_of_every_migration_of_this_programme_can_be_read(): void
    {
        $unreadable = [];
        foreach ($this->migrationsOfThisProgramme() as $file => $source) {
            if ($this->reachableFromUp($source) === '') {
                $unreadable[] = $file;
            }
        }

        $this->assertSame([], $unreadable, "The up() of these migrations could not be read, so every rule below skipped them:\n  " . implode("\n  ", $unreadable));
    }

    public function test_every_table_this_programme_creates_is_created_only_when_it_is_absent(): void
    {
        $unguarded = [];
        foreach ($this->migrationsOfThisProgramme() as $file => $source) {
            if (array_key_exists($file, self::CREATES_WITHOUT_A_GUARD)) {
                continue;
            }

            foreach ($this->unguardedCreates($source) as $table) {
                $unguarded[] = "{$file}: Schema::create({$table}) with no hasTable({$table})";
            }
        }

        $this->assertSame(
            [],
            $unguarded,
            "A migration that stopped half way leaves these tables behind, and running it again fails on the table it made itself:\n  "
            . implode("\n  ", $unguarded)
            . "\n\nWrap the create in `if (!Schema::hasTable(X))`, or list the file in CREATES_WITHOUT_A_GUARD with the reason.",
        );
    }

    public function test_every_column_this_programme_adds_is_added_only_when_it_is_absent(): void
    {
        $unguarded = [];
        foreach ($this->migrationsOfThisProgramme() as $file => $source) {
            if (array_key_exists($file, self::COLUMNS_ADDED_WITHOUT_A_GUARD)) {
                continue;
            }

            foreach ($this->unguardedColumnAdditions($source) as $table) {
                $unguarded[] = "{$file}: Schema::table({$table}) adds a column with no hasColumn({$table}, ...)";
            }
        }

        $this->assertSame(
            [],
            $unguarded,
            "Running these again meets the column they added themselves and the deploy stops:\n  " . implode("\n  ", $unguarded)
            . "\n\nGuard with `Schema::hasColumn(X, 'c')`, or list the file in COLUMNS_ADDED_WITHOUT_A_GUARD with the reason.",
        );
    }

    public function test_no_migration_of_this_programme_drops_renames_or_changes_on_the_way_up(): void
    {
        $narrowing = [];
        foreach ($this->migrationsOfThisProgramme() as $file => $source) {
            if (array_key_exists($file, self::NOT_EXPAND_ONLY)) {
                continue;
            }

            foreach ($this->narrowingStatements($source) as $statement) {
                $narrowing[] = "{$file}: {$statement}";
            }
        }

        $this->assertSame(
            [],
            $narrowing,
            "These migrations narrow the schema on the way up, so the code that ran before the deploy stops working the moment they run:\n  "
            . implode("\n  ", $narrowing)
            . "\n\nAdd beside, never in place of; or list the file in NOT_EXPAND_ONLY with the decision that allowed it.",
        );
    }

    /**
     * The gap M2-16's first criterion named: `test_no_migration_...drops_renames_or_changes` catches a column taken AWAY, and a column
     * ADDED to an existing table as NOT NULL with no default takes nothing away and breaks the running application just as surely -- the
     * code of the version that is still serving requests writes a row without it, and the engine refuses the insert. A create is not read
     * here: a table nothing has written to yet may have any column it likes.
     */
    public function test_no_column_this_programme_adds_to_an_existing_table_is_not_null_without_a_default(): void
    {
        $refused = [];
        foreach ($this->migrationsOfThisProgramme() as $file => $source) {
            if (array_key_exists($file, self::NOT_NULL_WITHOUT_A_DEFAULT)) {
                continue;
            }

            foreach ($this->columnsAddedWithoutANullOrADefault($source) as $column) {
                $refused[] = "{$file}: {$column}";
            }
        }

        $this->assertSame(
            [],
            $refused,
            "These columns are added to a table that already exists, are NOT NULL and have no default, so every insert the running version "
            . "makes between the migration and the deploy is refused:\n  " . implode("\n  ", $refused)
            . "\n\nAdd `->nullable()` or `->default(...)` and fill the column afterwards, or list the file in NOT_NULL_WITHOUT_A_DEFAULT with the reason.",
        );
    }

    public function test_every_raw_statement_on_the_way_up_is_listed_with_what_makes_it_re_runnable(): void
    {
        $unread = [];
        foreach ($this->migrationsOfThisProgramme() as $file => $source) {
            if (array_key_exists($file, self::RAW_DDL)) {
                continue;
            }

            foreach ($this->rawStatements($source) as $statement) {
                $unread[] = "{$file}: {$statement}";
            }
        }

        $this->assertSame(
            [],
            $unread,
            "These migrations run SQL this scan cannot read a guard from, so nothing above says whether they can be run twice:\n  "
            . implode("\n  ", $unread)
            . "\n\nUse the schema builder, or list the file in RAW_DDL with what makes the statement re-runnable.",
        );
    }

    public function test_every_migration_of_this_programme_can_be_taken_back(): void
    {
        $without = [];
        foreach ($this->migrationsOfThisProgramme() as $file => $source) {
            if (array_key_exists($file, self::WITHOUT_A_ROLLBACK)) {
                continue;
            }

            if (preg_match('/function\s+down\s*\(/', $source) !== 1) {
                $without[] = $file;
            }
        }

        $this->assertSame(
            [],
            $without,
            "These migrations cannot be taken back:\n  " . implode("\n  ", $without)
            . "\n\nAdd a down() that removes only what up() added, or list the file in WITHOUT_A_ROLLBACK with the reason.",
        );
    }

    public function test_no_entry_of_an_allow_list_has_gone_stale(): void
    {
        $files = $this->migrationsOfThisProgramme();
        $stale = [];

        $lists = [
            'CREATES_WITHOUT_A_GUARD' => [self::CREATES_WITHOUT_A_GUARD, fn (string $source): bool => $this->unguardedCreates($source) !== []],
            'COLUMNS_ADDED_WITHOUT_A_GUARD' => [self::COLUMNS_ADDED_WITHOUT_A_GUARD, fn (string $source): bool => $this->unguardedColumnAdditions($source) !== []],
            'NOT_EXPAND_ONLY' => [self::NOT_EXPAND_ONLY, fn (string $source): bool => $this->narrowingStatements($source) !== []],
            'RAW_DDL' => [self::RAW_DDL, fn (string $source): bool => $this->rawStatements($source) !== []],
            'WITHOUT_A_ROLLBACK' => [self::WITHOUT_A_ROLLBACK, static fn (string $source): bool => preg_match('/function\s+down\s*\(/', $source) !== 1],
            'NOT_NULL_WITHOUT_A_DEFAULT' => [self::NOT_NULL_WITHOUT_A_DEFAULT, fn (string $source): bool => $this->columnsAddedWithoutANullOrADefault($source) !== []],
        ];

        foreach ($lists as $name => [$entries, $stillBreaksTheRule]) {
            foreach ($entries as $file => $reason) {
                if (!array_key_exists($file, $files)) {
                    $stale[] = "{$name}: {$file} is not a migration of this programme";
                    continue;
                }
                if (trim((string) $reason) === '') {
                    $stale[] = "{$name}: {$file} has no reason";
                    continue;
                }
                if (!$stillBreaksTheRule($files[$file])) {
                    $stale[] = "{$name}: {$file} follows the rule now";
                }
            }
        }

        $this->assertSame([], $stale, "Correct these allow-list entries:\n  " . implode("\n  ", $stale));
    }

    /** @return list<string> the argument, as written, of every `Schema::create` with no matching `hasTable` on the way up */
    private function unguardedCreates(string $source): array
    {
        $onTheWayUp = $this->reachableFromUp($source);

        $unguarded = [];
        foreach ($this->firstArgumentsOf($onTheWayUp, 'create') as $table) {
            if (!$this->sourceAsks($onTheWayUp, 'hasTable', $table) && !str_contains($onTheWayUp, 'FinishedTable::stands(' . $table . ',')) {
                $unguarded[] = $table;
            }
        }

        return array_values(array_unique($unguarded));
    }

    /** @return list<string> the argument, as written, of every column-adding `Schema::table` with no matching `hasColumn` on the way up */
    private function unguardedColumnAdditions(string $source): array
    {
        $onTheWayUp = $this->reachableFromUp($source);

        $unguarded = [];
        foreach ($this->schemaCalls($onTheWayUp, 'table') as [$table, $body]) {
            if (!$this->addsAColumn($body)) {
                continue;
            }
            if (!$this->sourceAsks($onTheWayUp, 'hasColumn', $table)) {
                $unguarded[] = $table;
            }
        }

        return array_values(array_unique($unguarded));
    }

    /**
     * @return list<string> every column a `Schema::table` callback adds on the way up that is neither nullable nor given a default, as the
     *                      statement that adds it
     */
    private function columnsAddedWithoutANullOrADefault(string $source): array
    {
        $refused = [];
        foreach ($this->schemaCalls($this->reachableFromUp($source), 'table') as [$table, $body]) {
            $blueprint = $this->blueprintVariableOf($body);
            if ($blueprint === null) {
                continue;
            }

            foreach (explode(';', $body) as $statement) {
                $statement = trim(preg_replace('/\s+/', ' ', $statement) ?? '');
                // Only a statement that asks the BLUEPRINT for something defines a column. The migrations of this programme keep the
                // column they just defined in a variable and go on with it -- `$column->charset('ascii')->collation('ascii_bin')` for
                // every market column -- and reading that continuation as a definition of its own reported seventeen false alarms the
                // first time this rule was run.
                if (!str_contains($statement, $blueprint . '->') && !str_contains($statement, $blueprint . ' ->')) {
                    continue;
                }
                if (!$this->addsAColumn($statement)) {
                    continue;
                }
                // `timestamps()`, `softDeletes()` and `rememberToken()` are nullable by construction.
                if (preg_match('/->\s*(timestamps|softDeletes|nullableTimestamps|rememberToken)\s*\(/', $statement) === 1) {
                    continue;
                }
                // A `->change()` ADDS no column: it alters one that already exists, so the half-deployed window this rule exists to
                // close cannot open -- a writer that supplied the value a second before the deploy still supplies it. Without this the
                // scan reads `$table->decimal('amount', 24, 3)->change()` as a new NOT NULL column and a migration that only widens a
                // decimal's scale has to be excused in NOT_NULL_WITHOUT_A_DEFAULT, which is meant to stay empty.
                //
                // Nothing is lost by skipping it, and that is the point: `narrowingStatements()` flags EVERY `->change()` as not
                // expand-only, so a change() cannot reach this tree without a reasoned entry in NOT_EXPAND_ONLY. The dangerous case --
                // a change() that makes an existing NULLABLE column NOT NULL, which the rows already there would refuse -- is caught
                // and read there, by a human, rather than silently by a scan that cannot tell it from a widening.
                if (preg_match('/->\s*change\s*\(\s*\)/', $statement) === 1) {
                    continue;
                }
                if (preg_match('/->\s*(nullable|default|useCurrent|useCurrentOnUpdate|generatedAs|storedAs|virtualAs)\s*\(/', $statement) !== 1) {
                    $refused[] = $table . ': ' . $statement;
                }
            }
        }

        return array_values(array_unique($refused));
    }

    /**
     * The name of the blueprint the callback of a `Schema::table` is given (`function (Blueprint $table)`, `fn (Blueprint $t)`), which is
     * the only receiver that defines a column. Null when the callback does not name one, in which case this rule reads nothing of it --
     * the same limit the rest of this guard has, and for the same reason: it reads source, not a running migration.
     */
    private function blueprintVariableOf(string $body): ?string
    {
        return preg_match('/(?:function|fn)\s*\(\s*(?:[A-Za-z_\\\\][A-Za-z0-9_\\\\]*\s+)?(\$[A-Za-z_][A-Za-z0-9_]*)/', $body, $match) === 1 ? $match[1] : null;
    }

    /** @return list<string> every statement on the way up that takes something away or alters it in place */
    private function narrowingStatements(string $source): array
    {
        $onTheWayUp = $this->reachableFromUp($source);

        $found = [];
        foreach (['dropColumn', 'dropIfExists', 'dropTable', 'renameColumn', 'rename', 'dropIndex', 'dropUnique', 'dropPrimary'] as $method) {
            if (preg_match('/(?<![A-Za-z_])' . $method . '\s*\(/', $onTheWayUp) === 1) {
                $found[] = $method . '()';
            }
        }
        if (preg_match('/->\s*change\s*\(\s*\)/', $onTheWayUp) === 1) {
            $found[] = 'change()';
        }

        return $found;
    }

    /** True when the file asks the schema the question about this table, written the same way the create or the alter writes it. */
    private function sourceAsks(string $source, string $question, string $table): bool
    {
        foreach ($this->firstArgumentsOf($source, $question) as $asked) {
            if ($asked === $table) {
                return true;
            }
        }

        return false;
    }

    /**
     * True when a `Schema::table` callback adds a column rather than only an index or a key. Read by elimination: anything the blueprint is
     * asked for that is not one of the known index and key methods is a column, so a type this list has never heard of still counts.
     */
    private function addsAColumn(string $callback): bool
    {
        if (preg_match_all('/->\s*([A-Za-z_][A-Za-z0-9_]*)\s*\(/', $callback, $matches) === 0) {
            return false;
        }

        foreach ($matches[1] as $method) {
            if (!in_array($method, self::NOT_A_COLUMN, true)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the first argument, as written, of every `Schema::<method>` call */
    private function firstArgumentsOf(string $source, string $method): array
    {
        return array_map(static fn (array $call): string => $call[0], $this->schemaCalls($source, $method));
    }

    /**
     * Every `Schema::<method>(...)` call of the source, as its first argument and the rest of its arguments.
     *
     * @return list<array{0: string, 1: string}>
     */
    private function schemaCalls(string $source, string $method): array
    {
        $calls = [];
        $needle = 'Schema::' . $method . '(';
        $at = 0;

        while (($found = strpos($source, $needle, $at)) !== false) {
            $open = $found + strlen($needle) - 1;
            $close = $this->matchingParenthesis($source, $open);
            $at = $found + strlen($needle);

            if ($close === null) {
                continue;
            }

            $arguments = substr($source, $open + 1, $close - $open - 1);
            $comma = $this->firstTopLevelComma($arguments);
            $first = trim($comma === null ? $arguments : substr($arguments, 0, $comma));
            $rest = $comma === null ? '' : substr($arguments, $comma + 1);

            $calls[] = [$this->normalised($first), $rest];
        }

        return $calls;
    }

    private function matchingParenthesis(string $source, int $open): ?int
    {
        $depth = 0;
        $length = strlen($source);

        for ($at = $open; $at < $length; $at++) {
            $character = $source[$at];
            if ($character === "'" || $character === '"') {
                $at = $this->endOfString($source, $at);
                continue;
            }
            if ($character === '(') {
                $depth++;
            } elseif ($character === ')' && --$depth === 0) {
                return $at;
            }
        }

        return null;
    }

    private function endOfString(string $source, int $open): int
    {
        $quote = $source[$open];
        $length = strlen($source);

        for ($at = $open + 1; $at < $length; $at++) {
            if ($source[$at] === '\\') {
                $at++;
                continue;
            }
            if ($source[$at] === $quote) {
                return $at;
            }
        }

        return $length - 1;
    }

    private function firstTopLevelComma(string $arguments): ?int
    {
        $depth = 0;
        $length = strlen($arguments);

        for ($at = 0; $at < $length; $at++) {
            $character = $arguments[$at];
            if ($character === "'" || $character === '"') {
                $at = $this->endOfString($arguments, $at);
                continue;
            }
            if ($character === '(' || $character === '[') {
                $depth++;
            } elseif ($character === ')' || $character === ']') {
                $depth--;
            } elseif ($character === ',' && $depth === 0) {
                return $at;
            }
        }

        return null;
    }

    /** `table: self::TABLE` and `self::TABLE` are the same argument; whitespace inside one is not a difference either. */
    private function normalised(string $argument): string
    {
        $argument = preg_replace('/^[a-zA-Z_][a-zA-Z0-9_]*\s*:(?!:)\s*/', '', trim($argument)) ?? $argument;

        return (string) preg_replace('/\s+/', '', $argument);
    }

    /** @return list<string> the raw SQL calls on the way up, which carry their own guard or none and cannot be read as a Blueprint call */
    private function rawStatements(string $source): array
    {
        $onTheWayUp = $this->reachableFromUp($source);

        $found = [];
        foreach (['DB::statement', 'DB::unprepared', 'DB::raw', 'LegacyColumnWidener::'] as $call) {
            if (str_contains($onTheWayUp, $call)) {
                $found[] = $call . '()';
            }
        }

        return $found;
    }

    /**
     * The code `up()` can reach: its own body and, transitively, the bodies of the methods of this migration that it calls. A helper only
     * the rollback calls is not read, which is the difference between this and cutting `down()` out of the file.
     */
    private function reachableFromUp(string $source): string
    {
        $bodies = $this->methodBodies($source);
        if (!array_key_exists('up', $bodies)) {
            return '';
        }

        $reached = ['up' => $bodies['up']];
        $queue = ['up'];

        while ($method = array_shift($queue)) {
            preg_match_all('/(?:\$this->|self::|static::)([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/', $reached[$method], $calls);

            foreach ($calls[1] as $called) {
                if (!array_key_exists($called, $reached) && array_key_exists($called, $bodies)) {
                    $reached[$called] = $bodies[$called];
                    $queue[] = $called;
                }
            }
        }

        return implode("\n", $reached);
    }

    /** @return array<string, string> the body of every method the file declares, by name */
    private function methodBodies(string $source): array
    {
        preg_match_all('/function\s+([a-zA-Z_][a-zA-Z0-9_]*)\s*\(/', $source, $matches, PREG_OFFSET_CAPTURE);

        $bodies = [];
        foreach ($matches[1] as $index => [$name, $_]) {
            $signatureAt = $matches[0][$index][1];
            $brace = strpos($source, '{', $signatureAt);
            if ($brace === false) {
                continue;
            }

            $close = $this->matchingBrace($source, $brace);
            if ($close !== null) {
                $bodies[$name] = substr($source, $brace, $close - $brace + 1);
            }
        }

        return $bodies;
    }

    private function matchingBrace(string $source, int $open): ?int
    {
        $depth = 0;
        $length = strlen($source);

        for ($at = $open; $at < $length; $at++) {
            $character = $source[$at];
            if ($character === "'" || $character === '"') {
                $at = $this->endOfString($source, $at);
                continue;
            }
            if ($character === '{') {
                $depth++;
            } elseif ($character === '}' && --$depth === 0) {
                return $at;
            }
        }

        return null;
    }

    /** @return array<string, string> the source of every migration of this programme, by file name */
    private function migrationsOfThisProgramme(): array
    {
        $files = [];
        foreach ($this->allMigrationFiles() as $path) {
            $file = basename($path);
            if (strcmp(substr($file, 0, 17), self::FIRST_OF_THIS_PROGRAMME) >= 0) {
                $files[$file] = PlatformWriteScanner::codeOf((string) file_get_contents($path));
            }
        }

        ksort($files);

        return $files;
    }

    /** @return list<string> */
    private function allMigrationFiles(): array
    {
        return glob(dirname(__DIR__, 3) . '/database/migrations/*.php') ?: [];
    }
}
