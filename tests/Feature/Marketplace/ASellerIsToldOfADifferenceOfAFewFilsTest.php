<?php

namespace Tests\Feature\Marketplace;

use App\Services\Marketplace\SellerReconciliationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\TestCase;

/**
 * What a seller is told about their own money (m:882): that it reconciles, only when what was recorded and what was credited are the same to the smallest coin
 * of the currency they sold in, with the decimals that currency has.
 */
class ASellerIsToldOfADifferenceOfAFewFilsTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use BuildsSellerLedgerWorld;

    private const SELLER = 5;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildCoreSchema();
        $this->createSellerLedgerTables();
        Schema::hasColumn('orders', 'currency_code') || Schema::table('orders', static fn (Blueprint $table) => $table->string('currency_code', 10)->nullable());
        DB::table('currencies')->insert(['id' => 1, 'code' => 'SAR', 'symbol' => 'SAR', 'exchange_rate' => 1]);
        DB::table('business_settings')->insert(['type' => 'system_default_currency', 'value' => '1']);
        $this->aDeliveredLineOf(net: 10.125, commission: 1.125);
    }

    public function test_dinars_that_all_reached_the_balance_reconcile(): void
    {
        $told = $this->told();

        $this->assertTrue($told['reconciles']);
        $this->assertSame(10.125, $told['delivered']['gross'], 'a sale keeps the three decimals a dinar has');
        $this->assertSame(1.125, $told['recorded']['commission']);
    }

    public function test_five_fils_that_did_not_reach_the_balance_do_not_reconcile(): void
    {
        DB::table('vendor_ledger_entries')->where('entry_type', 'order_earning')->decrement('credit', 0.005);

        $told = $this->told();

        $this->assertFalse($told['reconciles']);
        $this->assertSame(9.0, $told['recorded']['net']);
        $this->assertSame(8.995, $told['credited']['amount']);
    }

    private function aDeliveredLineOf(float $net, float $commission): void
    {
        $times = ['created_at' => now(), 'updated_at' => now()];
        $seller = ['seller_is' => 'seller', 'seller_id' => self::SELLER];
        $entry = $seller + $times + ['currency' => 'KWD', 'reference_type' => 'order_details', 'reference_id' => '1', 'available_at' => now()];

        DB::table('orders')->insert($seller + $times + ['id' => 1, 'order_amount' => $net, 'currency_code' => 'KWD']);
        DB::table('order_details')->insert($times + ['id' => 1, 'order_id' => 1, 'price' => $net, 'qty' => 1, 'delivery_status' => 'delivered']);
        DB::table('order_item_commissions')->insert($seller + $times + [
            'order_id' => 1, 'order_details_id' => 1, 'currency' => 'KWD', 'commissionable_amount' => $net, 'commission_amount' => $commission, 'seller_net_amount' => $net - $commission,
        ]);
        DB::table('vendor_ledger_entries')->insert($entry + ['entry_type' => 'order_earning', 'credit' => $net, 'balance_after' => $net]);
        DB::table('vendor_ledger_entries')->insert($entry + ['entry_type' => 'commission_charge', 'debit' => $commission, 'balance_after' => $net - $commission]);
    }

    /** @return array<string, mixed> */
    private function told(): array
    {
        return app(SellerReconciliationService::class)->forSeller(sellerId: self::SELLER);
    }
}
