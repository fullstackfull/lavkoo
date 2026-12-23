<?php

namespace Tests\Support;

use App\Models\SalesChannelAccount;
use App\Services\Storefront\PaymentStorefront;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The four ledgers a sale leaves rows in -- orders, wallet movements, points and payments -- as they stood before any of them could name a
 * market, with the shipped migrations that add the columns run over them, the journal of the backfill, and the channel tables a marketplace
 * order is traced through. For the tests that run the backfill's own command over them.
 */
trait BuildsTheMarketBackfillWorld
{
    use BuildsLedgerTables;
    use BuildsPaymentRequestsTable;
    use BuildsSalesChannelSchema;

    protected const PAYMENTS_MIGRATION = 'migrations/2027_03_09_110000_add_storefront_country_to_payment_requests_table.php';

    protected const JOURNAL_MIGRATION = 'migrations/2027_02_07_100000_create_storefront_backfill_journal_table.php';

    protected const JOURNAL_ROWS_MIGRATION = 'migrations/2027_03_09_110100_let_the_storefront_backfill_journal_name_its_rows.php';

    protected function buildTheMarketBackfillWorld(): void
    {
        $this->buildSalesChannelSchema();
        $this->migrate('migrations/2027_01_22_100000_add_storefront_and_entity_to_sales_channel_accounts.php');
        $this->createWalletAndLoyaltyLedgers();
        $this->createPaymentRequestsTable(fresh: true);

        // From the installation dump, like the rest of `orders`; widened to 100 by 2026_11_30_120000.
        Schema::table('orders', fn (Blueprint $table) => $table->string('transaction_ref', 100)->nullable()->index());

        $this->migrate('migrations/2026_11_26_100000_add_storefront_snapshot_to_orders_table.php');
        $this->ledgerMigration()->up();
        $this->migrate(self::PAYMENTS_MIGRATION);
        $this->migrate(self::JOURNAL_MIGRATION);
        $this->migrate(self::JOURNAL_ROWS_MIGRATION);
    }

    protected function migrate(string $migration): void
    {
        (require database_path($migration))->up();
    }

    /** @param array<string, mixed> $facts */
    protected function anOldOrder(int $id, array $facts = []): int
    {
        DB::table('orders')->insert($facts + ['id' => $id, 'customer_id' => 1, 'order_amount' => 100, 'payment_method' => 'cash_on_delivery']);

        return $id;
    }

    /** @param int $count orders numbered from $first on, each one naming nothing */
    protected function oldOrders(int $count, int $first = 1): void
    {
        foreach (array_chunk(range($first, $first + $count - 1), 500) as $ids) {
            DB::table('orders')->insert(array_map(
                static fn (int $id): array => ['id' => $id, 'customer_id' => 1, 'order_amount' => 100, 'payment_method' => 'cash_on_delivery'],
                $ids,
            ));
        }
    }

    protected function oldMovements(string $ledger, int $count): void
    {
        foreach (array_chunk(range(1, $count), 500) as $numbers) {
            DB::table($ledger)->insert(array_map(static fn (int $number): array => [
                'user_id' => 1, 'transaction_id' => (string) Str::uuid(), 'credit' => '10.125', 'debit' => 0, 'balance' => '10.125',
                'transaction_type' => 'add_fund', 'created_at' => '2025-01-01 10:00:00', 'updated_at' => '2025-01-01 10:00:00',
            ], $numbers));
        }
    }

    /** @param array<string, mixed> $facts */
    protected function anOldPayment(array $facts = []): string
    {
        $id = (string) Str::uuid();
        DB::table('payment_requests')->insert($facts + [
            'id' => $id, 'payment_amount' => 100, 'currency_code' => 'SAR', 'is_paid' => 1, 'additional_data' => '{}',
        ]);

        return $id;
    }

    protected function oldPayments(int $count): void
    {
        foreach (array_chunk(range(1, $count), 500) as $numbers) {
            DB::table('payment_requests')->insert(array_map(static fn (int $number): array => [
                'id' => (string) Str::uuid(), 'payment_amount' => 100, 'currency_code' => 'SAR', 'is_paid' => 0, 'additional_data' => null,
            ], $numbers));
        }
    }

    protected function aPaymentThatNames(string $market): string
    {
        return $this->anOldPayment(['additional_data' => json_encode([PaymentStorefront::KEY => $market])]);
    }

    /** An account of a marketplace that says which country it sells in, and an order the marketplace sold through it. */
    protected function aNoonAccountOf(string $country): int
    {
        $account = new SalesChannelAccount();
        $account->forceFill([
            'channel' => 'noon', 'name' => 'noon ' . $country, 'external_account_id' => 'partner-' . $country, 'seller_id' => 1,
            'environment' => 'production', 'currency' => 'SAR', 'settings' => ['country_code' => $country],
        ])->save();

        return (int) $account->id;
    }

    protected function aMarketplaceOrder(int $id, string $external, ?int $account, bool $namesItsOrder = true): int
    {
        $this->anOldOrder($id, ['customer_id' => 0, 'payment_method' => 'marketplace_prepaid', 'transaction_ref' => $external]);

        if ($account !== null) {
            DB::table('external_order_mappings')->insert($this->mappingOf(account: $account, external: $external) + [
                'order_id' => $namesItsOrder ? $id : null,
            ]);
        }

        return $id;
    }

    /** @return array<string, mixed> */
    private function mappingOf(int $account, string $external): array
    {
        return ['account_id' => $account, 'sales_channel' => 'noon', 'external_order_id' => $external, 'created_at' => now(), 'updated_at' => now()];
    }
}
