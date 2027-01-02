<?php

namespace Tests\Feature\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EmptiesTheWholeDatabase;
use Tests\TestCase;
use Throwable;

/**
 * Every column this programme adds to a table this programme itself created applies, rolls back and applies again, on the engine the run is
 * pointed at (axis-M: "the database can be rolled back", and "new tables are additive and their migrations apply and roll back on MySQL and
 * MariaDB").
 *
 * {@see EveryNewTableAppliesAndRollsBackTest} walks the migrations that CREATE something and says, as a stated limit, that migrations which
 * ALTER a table are out of scope because they need the installation's own schema -- which this repository does not hold. That is true of
 * most of them and NOT true of all of them: a migration that adds a column to `platform_admin_tokens` or `storefront_legal_documents` is
 * altering a table one of this programme's own create-migrations made, so the whole walk is available here with nothing borrowed from an
 * installation. 31 of the 118 non-create migrations are in that position, and until this file nothing had ever called `down()` on one of
 * them. Axis-M named three of them by hand -- the storefront legal documents, their effective window and their acceptances -- and the
 * reason it could name only three is that nobody had counted.
 *
 * **The set is measured, not trusted, and the register cannot rot in either direction.** Every non-create migration of 2026 and 2027 is run
 * in filename order after the create set; what it changed is read off the schema, not off the file. A migration that reaches one of our
 * tables and is not in `REACHES_OUR_OWN_TABLES` is reported with its name (add it, and it gets walked); a migration in that list that stops
 * reaching anything is reported too (it was guarded away, or the table it alters is no longer ours). Everything else -- 87 of them -- cannot
 * run here at all, because the table it alters came with the installation dump, and the walk asserts only that such a migration changed
 * nothing of OURS on its way past.
 *
 * **What is asserted, per migration, in the order a release does it:** it applies and at least one column of ours appears; `down()` runs and
 * every column it added is gone, with the table still standing unless the migration made the table too; `up()` runs again and brings back
 * exactly what it brought the first time, because a rollback nobody can re-apply strands the database between two releases.
 *
 * **TWO of them change a column's TYPE rather than its name, and what this file can say about them depends on the engine.** The pair that
 * widens provider-fulfilment and MyFatoorah money from `decimal(14, 2)` to `decimal(14, 3)` -- so that a fils amount survives being
 * stored -- adds no column, so a walk that compared column NAMES would have called them silent. The shape read here is name => type, which
 * on MySQL and MariaDB carries the precision and makes the widening and its reversal visible, and on SQLite answers a bare `numeric` for
 * every decimal. So on SQLite this file records that the engine cannot tell, and on the two server engines it is a real measurement -- which
 * is the right way round, because those are the engines a release runs on.
 */
class EveryColumnAddedToOurOwnTablesRollsBackTest extends TestCase
{
    use EmptiesTheWholeDatabase;

    /**
     * The non-create migrations that alter a table this programme creates, in filename order: the ones this walk can run end to end.
     *
     * Measured, not typed from the names: each one was run after the create set and reported at least one column of ours appearing. A new
     * migration of this shape has to be added here, and the test that fails says so with its basename.
     *
     * @var list<string>
     */
    private const REACHES_OUR_OWN_TABLES = [
        '2026_11_07_100300_add_directory_columns_to_provider_cities_table.php',
        '2026_11_08_100000_add_state_before_dispute_to_operational_cost_entries.php',
        '2026_11_08_100005_add_hook_lease_to_myfatoorah_attempts.php',
        '2026_11_08_100006_add_hook_lease_token_to_myfatoorah_attempts.php',
        '2026_11_08_100007_add_live_slot_to_myfatoorah_attempts.php',
        '2026_11_09_100000_add_refund_columns_to_external_order_lines.php',
        '2026_11_09_100100_add_charge_matching_to_sales_channel_events.php',
        '2026_11_09_100300_add_basis_to_operational_cost_reconciliations.php',
        '2026_11_10_100000_add_stock_allocation.php',
        '2026_11_11_100000_add_purchase_order_sources_to_cost_tables.php',
        '2026_11_14_100000_add_catalog_match_to_channel_listing_drafts.php',
        '2026_11_24_100000_add_effective_window_to_storefront_legal_documents.php',
        '2026_11_29_100200_add_mfa_method_to_platform_admin_tokens_table.php',
        '2026_11_30_100000_add_expiry_and_capabilities_to_platform_admin_grants_table.php',
        '2026_11_30_100100_add_hash_chain_to_platform_admin_audit_logs_table.php',
        '2026_12_05_140000_add_sharing_key_to_market_balance_accounts.php',
        '2026_12_20_100300_add_clearance_reference_to_product_destination_permissions.php',
        '2026_12_21_100000_carry_the_order_group_on_a_gateway_refund.php',
        '2026_12_23_100000_add_country_to_provider_credentials_and_cities.php',
        '2026_12_27_100000_add_market_and_company_to_inventory_locations.php',
        '2026_12_28_100000_add_country_to_address_city_aliases.php',
        '2026_12_29_100100_add_grant_trail_to_admin_country_scopes.php',
        '2026_12_31_100000_add_step_up_to_platform_admin_tokens_table.php',
        '2026_12_31_100000_add_storefront_to_payment_routing_rules.php',
        '2027_01_02_100000_add_market_and_account_to_provider_fulfillment_items.php',
        '2027_01_06_100000_add_legal_entity_to_storefront_legal_acceptances_table.php',
        '2027_01_07_100000_add_market_to_inventory_pools.php',
        '2027_01_09_100000_add_idempotency_key_to_notification_send_attempts.php',
        '2027_01_22_100000_add_storefront_and_entity_to_sales_channel_accounts.php',
        '2027_01_22_100100_add_legal_entity_to_odoo_posting_queue.php',
        '2027_02_21_140700_let_a_staff_country_scope_name_a_role.php',
        '2027_02_21_143700_add_connection_facts_to_payment_gateway_accounts_table.php',
        '2027_02_21_143800_number_myfatoorah_payments_per_merchant_account.php',
        '2027_02_21_151900_add_legal_entity_to_odoo_mappings_and_reconciliations.php',
        '2027_02_21_172700_add_what_is_unsettled_to_platform_admin_devices_table.php',
        '2027_02_22_083100_add_the_change_to_approval_requests_table.php',
        '2027_02_22_100000_record_the_account_a_shipment_is_sent_under.php',
        '2027_02_22_100100_keep_each_accounts_lists_apart.php',
        '2027_03_08_100000_add_order_currency_to_the_rest_of_the_order_money_rows.php',
        '2027_03_08_100100_carry_three_decimals_and_a_currency_on_payment_routing_limits.php',
        '2027_03_09_110100_let_the_storefront_backfill_journal_name_its_rows.php',
        '2027_03_11_100000_keep_a_riders_money_in_each_currency.php',
        '2027_03_12_100000_keep_the_account_of_a_replaced_merchant.php',
        '2027_03_17_103000_let_a_legal_receipt_name_the_text_that_was_shown.php',
        '2027_03_21_100000_keep_what_a_provider_agreed_to_on_its_account.php',
        '2027_03_22_100000_say_from_which_day_a_company_numbers_its_invoices.php',
        '2027_03_25_100000_say_who_pays_for_a_discount.php',
        '2027_03_31_100000_seal_the_lines_of_the_audit_trail.php',
        '2027_04_01_100000_remember_which_accounts_were_closed.php',
        '2027_05_01_100400_let_a_profile_have_a_film.php',
        '2027_05_02_100000_let_a_person_look_after_their_own_page.php',
        '2027_05_03_100000_give_people_links_and_the_credit_for_an_order.php',
        '2027_05_04_100000_give_people_a_commission_and_books_of_their_own.php',
        '2027_05_05_100000_keep_the_changes_of_a_product_that_wait.php',
        '2027_05_05_100000_let_a_profile_lead_to_its_social_networks.php',
        '2027_05_05_100000_tell_a_return_by_its_pieces.php',
        '2027_05_05_110000_let_customers_follow_somebody_without_a_shop.php',
        '2027_05_05_120000_keep_what_a_seller_agreed_to.php',
        '2027_05_05_120000_let_a_picture_or_a_film_stand_beside_a_product.php',
        '2027_05_05_130000_keep_the_settings_of_the_profiles_a_file_brought.php',
        '2027_05_05_140000_remember_what_a_creator_was_written.php',
        '2027_05_05_150000_let_a_page_of_somebody_say_its_own_words_to_search_engines.php',
        '2027_05_05_160000_keep_who_asks_for_a_page_of_their_own.php',
        '2027_05_06_100000_keep_the_cash_statements_of_couriers.php',
        '2027_05_07_100000_draw_settlements_on_a_calendar_and_invoice_the_commission.php',
        '2027_05_07_100000_let_a_product_tell_its_facts.php',
        '2027_05_08_100000_keep_the_questions_about_a_product.php',
        '2027_05_08_100100_keep_the_long_sheets_that_are_written_later.php',
        '2027_05_10_100000_let_the_staff_write_notes_on_an_order.php',
        '2027_05_11_100100_add_at_how_many_a_product_runs_low.php',
        '2027_05_13_100100_let_the_batches_follow_the_stock.php',
        '2027_05_14_100100_say_what_lies_in_a_parcel.php',
        '2027_06_01_100100_say_how_a_cart_reminder_went_and_in_which_money.php',
        '2027_06_02_100000_say_what_to_order_from_the_suppliers.php',
        '2027_07_01_100100_hear_a_hint_of_odoo_and_keep_what_a_preview_found.php',
        '2027_07_01_100200_say_which_choice_an_event_for_odoo_waits_for.php',
        '2027_07_03_100100_name_the_payment_odoo_keeps_units_for.php',
        '2027_07_08_100200_say_who_sells_and_who_owes_the_tax.php',
        '2027_07_08_100300_say_where_a_supplier_is_and_what_needs_no_tax_line.php',
        '2027_08_01_100000_let_one_payment_account_serve_many_markets.php',
        '2027_08_01_100400_judge_a_routing_rule_by_currency_and_channel.php',
        '2027_08_01_100500_hold_a_reference_within_its_merchant.php',
        '2027_08_01_100600_say_who_ended_an_attempt_nobody_answered.php',
        '2027_08_01_100700_say_what_a_contract_with_a_gateway_allows.php',
        '2027_08_01_100800_say_which_ways_an_account_carries.php',
        '2027_08_01_100900_keep_the_goods_for_a_code_as_long_as_the_shop_says.php',
        '2027_08_01_100950_name_who_agreed_to_what_a_gateway_proved.php',
        '2027_08_01_100960_let_two_people_decide_about_money_put_aside.php',
        '2027_08_01_100970_remember_money_that_was_written_down_and_not_handed_over.php',
        '2027_08_07_100100_tell_the_lender_and_its_share_in_a_settlement.php',
        '2027_09_01_100200_keep_the_works_and_the_figures_of_the_directory.php',
        '2027_09_01_100300_say_as_what_a_town_is_offered.php',
        '2027_09_02_100000_keep_what_a_carrier_lists.php',
        '2027_09_02_100100_take_a_carriers_list_from_a_file.php',
        '2027_09_04_100200_keep_what_a_customer_chose_at_the_checkout.php',
        '2027_09_05_100200_keep_what_the_owner_decides_for_a_desk.php',
        '2027_09_10_110000_keep_who_ships_for_whom.php',
        '2027_09_10_120000_keep_the_decision_with_the_parcel.php',
        '2027_09_10_130000_keep_who_brings_goods_back.php',
        '2027_09_10_140000_keep_what_a_decided_parcel_costs.php',
        '2027_09_11_100000_let_a_carrier_have_several_accounts_in_a_country.php',
        '2027_09_11_100100_keep_which_supply_an_item_of_a_carrier_is_of.php',
        '2027_09_14_100400_share_out_what_a_shelf_costs.php',
        '2027_09_15_100000_keep_the_draft_of_who_ships_for_whom.php',
        '2027_09_15_100100_keep_why_a_return_was_given_by_hand.php',
        '2027_09_16_100000_let_a_bank_line_pay_the_transfer_of_a_carrier.php',
    ];

    /**
     * The two whose change is a column's type, and what they change it to. Their rollback is measured only where the engine's reported type
     * carries the precision.
     *
     * @var array<string, string>
     */
    private const CHANGES_A_TYPE_NOT_A_COLUMN = [
        '2026_12_14_100000_carry_three_decimals_on_provider_fulfillment_money.php' => 'the four money columns of a provider shipment and '
            . 'the line total they are summed from go from decimal(14, 2) to decimal(14, 3), so that a fils amount survives being stored; '
            . 'down() narrows them again',
        '2026_12_15_100000_carry_three_decimals_on_myfatoorah_refund_money.php' => 'the paid and refunded amounts of a MyFatoorah attempt '
            . 'and its refunds go from decimal(14, 2) to decimal(14, 3), for the same three thousandth-pricing markets; down() narrows them '
            . 'again',
    ];

    /** The one that widens a type for good: going back would cut every amount that needed the room, so its rollback leaves the wide column. */
    private const WIDENS_A_TYPE_FOR_GOOD = ['2027_03_25_100000_let_four_amounts_reach_a_million.php'];

    /** Floors, so a glob that matched nothing could not pass as "every migration walked". */
    private const AT_LEAST_CREATES = 55;

    private const AT_LEAST_ALTERS = 100;

    /** @var list<string> the create-migrations, in filename order, which is also dependency order */
    private array $creates = [];

    /** @var list<string> every other migration of this programme, in filename order */
    private array $alters = [];

    protected function setUp(): void
    {
        parent::setUp();

        $programme = collect(glob(database_path('migrations/*.php')))
            ->filter(static fn (string $path): bool => preg_match('/\/202[67]_/', $path) === 1)
            ->sort()
            ->values();

        $this->creates = $programme->filter(static fn (string $p): bool => str_contains($p, 'create_'))->values()->all();
        $this->alters = $programme->reject(static fn (string $p): bool => str_contains($p, 'create_'))->values()->all();

        $this->emptyEveryTable();
    }

    protected function tearDown(): void
    {
        $this->emptyEveryTable();

        parent::tearDown();
    }

    /**
     * The shape of this database: every table's columns and the type the engine reports for each.
     *
     * The type is part of the shape on purpose. Without it the two decimal-precision migrations change nothing a walk can see.
     *
     * @return array<string, array<string, string>>
     */
    private function shape(): array
    {
        $shape = [];

        // A server engine is asked once for every table: asked table by table, the walk outlasts the time a run is given.
        if (DB::getDriverName() !== 'sqlite') {
            foreach (DB::select('SELECT table_name AS t, column_name AS c, column_type AS type FROM information_schema.columns WHERE table_schema = DATABASE() ORDER BY table_name, ordinal_position') as $column) {
                $shape[$column->t][$column->c] = (string) $column->type;
            }

            return $shape;
        }

        foreach ($this->tablesOfThisDatabase() as $table) {
            $shape[$table] = collect(Schema::getColumns($table))
                ->mapWithKeys(static fn (array $column): array => [$column['name'] => (string) $column['type']])
                ->all();
        }

        return $shape;
    }

    /**
     * What changed between two shapes, as a column list per table.
     *
     * A table that is new since the first shape is reported as one entry, so a non-create migration that makes a table (there is one:
     * `add_stock_allocation` makes `inventory_pools`) is not read as a table full of new columns.
     *
     * @param array<string, array<string, string>> $before
     * @param array<string, array<string, string>> $after
     * @return array<string, list<string>>
     */
    private static function whatChanged(array $before, array $after): array
    {
        $changed = [];

        foreach ($after as $table => $columns) {
            if (!isset($before[$table])) {
                $changed[$table] = ['<the table itself>'];

                continue;
            }

            $different = [];

            foreach ($columns as $name => $type) {
                if (!array_key_exists($name, $before[$table])) {
                    $different[] = $name;
                } elseif ($before[$table][$name] !== $type) {
                    $different[] = $name . ' ' . $before[$table][$name] . ' -> ' . $type;
                }
            }

            if ($different !== []) {
                $changed[$table] = $different;
            }
        }

        return $changed;
    }

    /** @param array<string, list<string>> $changed */
    private static function inWords(array $changed): string
    {
        return implode('; ', array_map(
            static fn (string $table, array $columns): string => $table . ': ' . implode(', ', $columns),
            array_keys($changed),
            $changed,
        )) ?: 'nothing';
    }

    private function applyTheCreateSet(): void
    {
        foreach ($this->creates as $path) {
            (require $path)->up();
        }
    }

    /** Whether this engine's reported column type carries a decimal's precision at all. SQLite answers a bare `numeric`. */
    private function theEngineReportsPrecision(): bool
    {
        return collect(Schema::getColumns('provider_fulfillments'))
            ->contains(static fn (array $column): bool => str_contains((string) $column['type'], '('));
    }

    /**
     * Runs every non-create migration in filename order after the create set, and answers what each one did to OUR tables.
     *
     * A migration whose table came with the installation dump either returns at its own `hasTable` guard or throws, because the table is not
     * here; both are recorded as reaching nothing, and the shape is re-read afterwards so that a migration which changed something of ours
     * on its way to failing is still seen.
     *
     * @return array<string, array{changed: array<string, list<string>>, threw: ?string}>
     */
    private function walkTheAlters(): array
    {
        $this->applyTheCreateSet();

        $walked = [];

        foreach ($this->alters as $path) {
            $before = $this->shape();
            $threw = null;

            try {
                (require $path)->up();
            } catch (Throwable $failure) {
                $threw = $failure::class;
            }

            $walked[basename($path)] = ['changed' => self::whatChanged($before, $this->shape()), 'threw' => $threw];
        }

        return $walked;
    }

    public function test_both_sets_are_the_programmes_own_and_neither_is_empty(): void
    {
        $this->assertGreaterThanOrEqual(
            self::AT_LEAST_CREATES,
            count($this->creates),
            'the walk found almost no create-migration, so it is reading the wrong directory and every case below proves nothing',
        );
        $this->assertGreaterThanOrEqual(
            self::AT_LEAST_ALTERS,
            count($this->alters),
            'the walk found almost no other migration, so it is reading the wrong directory',
        );
        $this->assertSame(
            [],
            array_diff(self::REACHES_OUR_OWN_TABLES, array_map('basename', $this->alters)),
            'a migration this file walks is not in database/migrations any more: take it out of REACHES_OUR_OWN_TABLES',
        );
    }

    /** The register is what the walk measures, both ways round: nothing missing from it, and nothing in it that no longer reaches us. */
    public function test_the_walk_reaches_exactly_the_migrations_it_declares(): void
    {
        $walked = $this->walkTheAlters();

        $reached = array_keys(array_filter($walked, static fn (array $result): bool => $result['changed'] !== []));

        $this->assertSame(
            [],
            array_values(array_diff($reached, self::REACHES_OUR_OWN_TABLES, array_keys(self::CHANGES_A_TYPE_NOT_A_COLUMN), self::WIDENS_A_TYPE_FOR_GOOD)),
            'a migration changed a table this programme creates and is in no register here, so nothing rolls it back: add its basename to '
            . 'REACHES_OUR_OWN_TABLES (a column) or CHANGES_A_TYPE_NOT_A_COLUMN (a type) and it will be walked',
        );
        $this->assertSame(
            [],
            array_values(array_diff(self::REACHES_OUR_OWN_TABLES, $reached)),
            'a migration this file says reaches our own tables changed nothing: either it was guarded away, or the table it alters is no '
            . 'longer one this programme creates, and either way its line here is now a claim about nothing',
        );
    }

    /**
     * Each of them applies, rolls back leaving no column behind, and applies again -- measured one at a time, in the order a release runs
     * them, with the rollback and the second apply done before the next migration is reached.
     */
    public function test_every_one_of_them_applies_rolls_back_and_applies_again(): void
    {
        $this->applyTheCreateSet();

        $walked = 0;

        foreach ($this->alters as $path) {
            $basename = basename($path);

            if (!in_array($basename, self::REACHES_OUR_OWN_TABLES, true)) {
                try {
                    (require $path)->up();
                } catch (Throwable) {
                    // Its table came with the installation dump, so it cannot run here. The next case is what holds it to changing
                    // nothing of ours.
                }

                continue;
            }

            $before = $this->shape();

            $migration = require $path;
            $migration->up();

            $added = self::whatChanged($before, $this->shape());
            $this->assertNotSame([], $added, $basename . ' applied and changed nothing');

            $migration->down();

            $left = self::whatChanged($before, $this->shape());
            $this->assertSame(
                [],
                $left,
                $basename . ' rolled back and left ' . self::inWords($left) . ' behind. A column a rollback keeps is a column the next '
                . 'release has to live with: either fix the migration\'s down(), or say here why it is kept.',
            );

            foreach (array_keys($added) as $table) {
                $this->assertTrue(
                    Schema::hasTable($table) || $added[$table] === ['<the table itself>'],
                    $basename . ' dropped ' . $table . ', which it did not make',
                );
            }

            $migration->up();

            $this->assertSame(
                $added,
                self::whatChanged($before, $this->shape()),
                $basename . ' did not bring back the same columns the second time, so a release that rolled it back could not go forward '
                . 'again',
            );

            $walked++;
        }

        $this->assertSame(count(self::REACHES_OUR_OWN_TABLES), $walked, 'the walk did not reach every migration it declares');
    }

    /** And a migration that cannot run here changed nothing of ours on its way past: a half-applied ALTER is the worst of both. */
    public function test_a_migration_that_cannot_run_here_changes_nothing_of_ours(): void
    {
        $walked = $this->walkTheAlters();

        $declared = array_merge(self::REACHES_OUR_OWN_TABLES, array_keys(self::CHANGES_A_TYPE_NOT_A_COLUMN), self::WIDENS_A_TYPE_FOR_GOOD);

        foreach ($walked as $basename => $result) {
            if (in_array($basename, $declared, true)) {
                continue;
            }

            $this->assertSame(
                [],
                $result['changed'],
                $basename . ' could not run here and still changed ' . self::inWords($result['changed']),
            );
        }

        $this->assertGreaterThan(
            count($declared),
            count($walked) - count($declared),
            'most of these migrations alter the installation\'s own tables, so most of them must be in this group',
        );
    }

    /**
     * The pair that widens a decimal: on an engine whose reported type carries the precision, the widening and its reversal are both
     * measured; on SQLite, which answers a bare `numeric`, this case records that the engine cannot tell rather than pretending it can.
     */
    public function test_the_pair_that_widens_a_decimal_narrows_it_again_where_the_engine_can_tell(): void
    {
        $this->applyTheCreateSet();

        $tellsPrecision = $this->theEngineReportsPrecision();

        foreach (array_keys(self::CHANGES_A_TYPE_NOT_A_COLUMN) as $basename) {
            $before = $this->shape();

            $migration = require database_path('migrations/' . $basename);
            $migration->up();

            $widened = self::whatChanged($before, $this->shape());

            if (!$tellsPrecision) {
                $this->assertSame([], $widened, $basename . ': this engine reports no precision, so nothing of it can be seen here');
                $migration->down();

                continue;
            }

            $this->assertNotSame([], $widened, $basename . ' widened no column on an engine that reports precision');

            $migration->down();

            $this->assertSame(
                [],
                self::whatChanged($before, $this->shape()),
                $basename . ' did not narrow back what it widened: ' . self::inWords(self::whatChanged($before, $this->shape())),
            );

            $migration->up();

            $this->assertSame($widened, self::whatChanged($before, $this->shape()), $basename . ' did not widen the same columns again');
        }

        $this->assertTrue(true);
    }

    /** A register is a list of reasons, so nobody can quiet a failure by adding a name to it. */
    public function test_each_migration_whose_change_is_a_type_says_what_it_changes(): void
    {
        foreach (self::CHANGES_A_TYPE_NOT_A_COLUMN as $basename => $reason) {
            $this->assertGreaterThan(80, strlen($reason), $basename . ' is registered without saying what it changes');
        }
    }
}
