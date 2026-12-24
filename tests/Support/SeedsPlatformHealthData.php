<?php

namespace Tests\Support;

use App\Models\OdooPosting;
use App\Services\Accounting\Odoo\OdooPostingKey;
use App\Services\Marketplace\SellerMarketScope;
use App\Services\Storefront\PaymentStorefront;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What stands behind the operational health of a market, one method per figure: payments that never came back, integrations that stopped, costs nobody
 * settled, entries the books refused, and shops with something open.
 *
 * Shared because three tests ask about the same rows: `HealthTest`, which counts them, and the two that follow an alert to what it counted. A second
 * copy of these rows would be a second answer to "what is broken", and the alert and the health answer agree about the figure on purpose.
 */
trait SeedsPlatformHealthData
{
    use BuildsPaymentRequestsTable;
    use BuildsSellerIssueTables;

    /** The shop granted Saudi Arabia alone, so everything of its own is counted there. */
    protected const SAUDI_SHOP = 501;

    /** The shop granted Kuwait alone. */
    protected const KUWAITI_SHOP = 502;

    /** The shop granted nothing, which is not narrowed at all and so belongs to no market. */
    protected const UNSCOPED_SHOP = 503;

    /**
     * Four orders in three states of market, four stuck payment attempts, one attempt that is not old enough, one paid, one wallet top-up, and two
     * sales-channel accounts whose sync resources are failing, late and healthy.
     */
    protected function buildHealthWorld(): void
    {
        $this->createPaymentRequestsTable();
        $this->createSalesChannelTables();
        $this->makeOrdersWithMarkets();
        $this->makePaymentAttempts();
        $this->makeChannelAccounts();
    }

    /** The sales-channel and provider-fulfilment tables have migrations of their own; the platform-admin world does not run them. */
    protected function createSalesChannelTables(): void
    {
        if (!Schema::hasTable('sales_channel_accounts')) {
            (require database_path('migrations/2026_11_07_100100_create_sales_channel_tables.php'))->up();
        }

        if (!Schema::hasTable('provider_sync_states')) {
            (require database_path('migrations/2026_11_05_100000_create_provider_fulfillment_tables.php'))->up();
        }
    }

    protected function makeOrdersWithMarkets(): void
    {
        if (!Schema::hasColumn('orders', 'storefront_country')) {
            (require database_path('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php'))->up();
        }

        foreach ([[901, 'SA'], [902, 'SA'], [903, 'SA'], [904, 'KW'], [905, null]] as [$id, $market]) {
            DB::table('orders')->updateOrInsert(
                ['id' => $id],
                ['customer_id' => 1, 'order_status' => 'pending', 'payment_status' => 'unpaid', 'storefront_country' => $market, 'order_amount' => 100, 'created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    /**
     * Started payments as their writers leave them: `attribute_id` is the moment a payment was started, whatever it is for, and a checkout keeps the
     * storefront it was started in. Two Saudi checkouts, a Kuwaiti one and one that records no storefront are old enough to be stuck; a third Saudi one
     * is not, and a top-up of a wallet is for no sale at all.
     */
    protected function makePaymentAttempts(): void
    {
        $old = now()->subHours(2);

        $this->startedPayment(id: 'sa-old-1', attribute: 'order', about: [PaymentStorefront::KEY => 'SA'], at: $old);
        $this->startedPayment(id: 'sa-old-2', attribute: 'order', about: [PaymentStorefront::KEY => 'SA'], at: $old);
        $this->startedPayment(id: 'sa-new-1', attribute: 'order', about: [PaymentStorefront::KEY => 'SA'], at: now()->subMinute());
        $this->startedPayment(id: 'kw-old-1', attribute: 'order', about: [PaymentStorefront::KEY => 'KW'], at: $old);
        $this->startedPayment(id: 'no-market-1', attribute: 'order', about: [], at: $old);
        $this->startedPayment(id: 'wallet-1', attribute: 'add_funds_to_wallet', about: [PaymentStorefront::KEY => 'SA'], at: $old);
    }

    /** The payment somebody started for what an edited order still owes: it names that order, and the storefront of whoever pays it. */
    protected function startedPaymentOfAnEditedOrder(string $id, int $orderId, ?CarbonInterface $at = null, bool $paid = false): void
    {
        $this->startedPayment(
            id: $id,
            attribute: 'customer_order_edit_pay_due_amount',
            about: ['order_id' => $orderId, PaymentStorefront::KEY => 'SA'],
            at: $at ?? now()->subHours(2),
            paid: $paid,
        );
    }

    /** @param array<string, mixed> $about what the payment records of itself, beside how it is paid */
    protected function startedPayment(string $id, string $attribute, array $about, CarbonInterface $at, bool $paid = false): void
    {
        DB::table('payment_requests')->updateOrInsert(
            ['id' => $id],
            [
                'attribute' => $attribute, 'attribute_id' => (string) $at->getTimestamp(), 'is_paid' => $paid,
                'additional_data' => json_encode(['payment_mode' => 'web'] + $about),
                'payment_amount' => 199.50, 'currency_code' => 'SAR', 'payment_method' => 'Visa',
                'transaction_id' => 'txn-' . $id, 'created_at' => $at, 'updated_at' => $at,
            ],
        );
    }

    /**
     * Four unsettled reconciliations and one settled: two of a Saudi order, one of a Kuwaiti channel account, one of a cost that names neither.
     *
     * The cost entry tables have migrations of their own, which the platform-admin world does not run.
     */
    protected function giveReconciliations(): void
    {
        if (!Schema::hasTable('operational_cost_entries')) {
            (require database_path('migrations/2026_11_07_100000_create_operational_cost_tables.php'))->up();
            (require database_path('migrations/2026_11_09_100300_add_basis_to_operational_cost_reconciliations.php'))->up();
        }

        $kuwaitiAccount = (int) DB::table('sales_channel_accounts')->where('market', 'KW')->value('id');

        $entries = [];

        foreach ([
            ['account_id' => null, 'order_id' => 901],
            ['account_id' => null, 'order_id' => 902],
            ['account_id' => $kuwaitiAccount, 'order_id' => null],
            ['account_id' => null, 'order_id' => null],
        ] as $index => $link) {
            $entries[] = DB::table('operational_cost_entries')->insertGetId($link + [
                'seller_id' => 0,
                'dedupe_key' => 'entry-' . $index,
                'slot_key' => 'slot',
                'subject_type' => 'order',
                'subject_id' => 1,
                'variant_key' => '',
                'period_date' => now()->toDateString(),
                'cost_component' => 'shipping',
                'cost_class' => 'direct',
                'state' => 'estimated',
                'currency' => 'SAR',
                'source' => 'estimate',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        foreach ([
            [$entries[0], 'variance'],
            [$entries[1], 'unmatched_invoice'],
            [$entries[2], 'unmatched_estimate'],
            [$entries[3], 'variance'],
        ] as $index => [$entryId, $status]) {
            DB::table('operational_cost_reconciliations')->insert([
                'invoice_item_id' => $index + 1,
                'estimated_entry_id' => $entryId,
                'status' => $status,
                'currency' => 'SAR',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Six postings: three of a Saudi order's cost, one of a Kuwaiti channel account's, one of a cost that names neither, one that is not for
     * a cost at all. The accounting tables have migrations of their own, which the platform-admin world does not run.
     */
    protected function givePostings(): void
    {
        $this->giveReconciliations();

        if (!Schema::hasTable('odoo_posting_queue')) {
            (require database_path('migrations/2026_11_15_100000_create_odoo_accounting_tables.php'))->up();
        }

        $entries = DB::table('operational_cost_entries')->orderBy('id')->pluck('id')->all();

        foreach ([
            // state, the entry it is for (null = not a cost at all), available_at, posted_at
            [OdooPosting::PENDING, $entries[0], now()->subHour(), null],
            [OdooPosting::MAY_HAVE_POSTED, $entries[0], null, null],
            [OdooPosting::NEEDS_REVIEW, $entries[1], null, null],
            [OdooPosting::POSTED, $entries[1], null, '2026-11-24 09:00:00'],
            [OdooPosting::DEAD, $entries[2], null, null],
            [OdooPosting::PENDING, null, now()->subHour(), null],
        ] as $index => [$state, $entryId, $availableAt, $postedAt]) {
            DB::table('odoo_posting_queue')->insert([
                'seller_id' => 0,
                'source_type' => $entryId === null ? 'something_else' : OdooPostingKey::SOURCE_COST_ENTRY,
                'source_id' => $entryId ?? 999,
                'source_version' => 'v' . $index,
                'odoo_ref' => 'REF-' . $index,
                'state' => $state,
                'attempts' => 0,
                'available_at' => $availableAt,
                'posted_at' => $postedAt,
                'created_at' => now()->subDays(40),
                'updated_at' => now()->subDays(40),
            ]);
        }
    }

    /** The selling company of two of the six markets; the other four have none recorded. */
    protected function giveLegalEntities(): void
    {
        if (!Schema::hasTable('legal_entities')) {
            (require database_path('migrations/2026_11_27_100000_create_legal_entities_table.php'))->up();
        }

        foreach ([['SA', 'Lavkoo Trading Company'], ['KW', 'Lavkoo Kuwait']] as [$country, $name]) {
            DB::table('legal_entities')->insert([
                'country' => $country,
                'legal_name' => $name,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Three open seller issues and one cleared: two against the Saudi shop, one against the Kuwaiti one, one against the shop with no grant.
     *
     * The grants are switched ON here, because a shop has a market only through `seller_market_scopes` and that table is dormant by default --
     * which is why a one-market installation reads every one of these figures as unattributed, and is the truth about it.
     */
    protected function giveSellerIssues(): void
    {
        $this->createSellerSlaBreachesTable();
        $this->grantShopMarkets();

        foreach ([
            [self::SAUDI_SHOP, 'late_dispatch', 'open'],
            [self::SAUDI_SHOP, 'cancellation_rate', 'open'],
            [self::KUWAITI_SHOP, 'late_dispatch', 'open'],
            [self::UNSCOPED_SHOP, 'late_dispatch', 'open'],
            [self::KUWAITI_SHOP, 'cancellation_rate', 'cleared'],
        ] as [$shop, $metric, $status]) {
            DB::table('seller_sla_breaches')->insert([
                'seller_id' => $shop,
                'metric' => $metric,
                'threshold' => 2,
                'actual_value' => 5,
                'status' => $status,
                'cleared_at' => $status === 'cleared' ? now() : null,
                'created_at' => now()->subDays(40),
                'updated_at' => now()->subDays(40),
            ]);
        }
    }

    /** Three pending approvals -- one asked by the Saudi shop, one by the Kuwaiti one, one by nobody this platform can name -- and one decided. */
    protected function giveApprovalRequests(): void
    {
        $this->createApprovalRequestsTable();
        $this->grantShopMarkets();

        foreach ([
            ['APR-1', 'payout', 'seller', self::SAUDI_SHOP, 'pending'],
            ['APR-2', 'payout', 'seller', self::KUWAITI_SHOP, 'pending'],
            // An ADMIN asked for this one, and the id they happen to carry is the Saudi shop's. Admin ids and seller ids are separate
            // sequences, so that collision is ordinary: reading the id without reading `requested_by_type` would put this request in Saudi
            // Arabia, which is the market of a shop that had nothing to do with it.
            ['APR-3', 'settings', 'admin', self::SAUDI_SHOP, 'pending'],
            ['APR-4', 'payout', 'seller', self::SAUDI_SHOP, 'approved'],
        ] as [$reference, $workflow, $byType, $by, $status]) {
            DB::table('approval_requests')->insert([
                'reference' => $reference,
                'workflow' => $workflow,
                'subject_type' => 'payout',
                'subject_id' => 1,
                'status' => $status,
                'amount' => 45.000,
                'currency' => 'SAR',
                'required_approvals' => 2,
                'approvals_count' => $status === 'approved' ? 2 : 0,
                'requested_by_type' => $byType,
                'requested_by' => $by,
                'decided_at' => $status === 'approved' ? now() : null,
                'created_at' => now()->subDays(40),
                'updated_at' => now()->subDays(40),
            ]);
        }
    }

    /** One market each for two of the three shops; the third is given none on purpose. */
    protected function grantShopMarkets(): void
    {
        if (!Schema::hasTable(SellerMarketScope::TABLE)) {
            (require database_path('migrations/2026_12_10_100000_create_seller_market_scopes_table.php'))->up();
        }

        config([SellerMarketScope::SWITCH => true]);

        foreach ([[self::SAUDI_SHOP, 'SA'], [self::KUWAITI_SHOP, 'KW']] as [$shop, $market]) {
            DB::table(SellerMarketScope::TABLE)->updateOrInsert(
                ['seller_id' => $shop, 'staff_id' => 0, 'country' => $market],
                ['created_at' => now(), 'updated_at' => now()],
            );
        }
    }

    protected function makeChannelAccounts(): void
    {
        $saudi = DB::table('sales_channel_accounts')->insertGetId([
            'channel' => 'amazon', 'name' => 'Amazon SA', 'market' => 'SA', 'enabled' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $kuwait = DB::table('sales_channel_accounts')->insertGetId([
            'channel' => 'noon', 'name' => 'Noon KW', 'market' => 'KW', 'enabled' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('sales_channel_sync_states')->insert([
            ['account_id' => $saudi, 'resource' => 'orders', 'consecutive_failures' => 3, 'last_success_at' => now()->subHour(), 'last_failure_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['account_id' => $kuwait, 'resource' => 'orders', 'consecutive_failures' => 0, 'last_success_at' => now()->subYear(), 'last_failure_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }
}
