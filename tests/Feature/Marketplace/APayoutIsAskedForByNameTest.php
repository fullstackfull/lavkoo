<?php

namespace Tests\Feature\Marketplace;

use App\Models\VendorLedgerEntry;
use App\Models\VendorPayoutRequest;
use App\Services\Marketplace\VendorLedger;
use Illuminate\Cache\Events\CacheFlushed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerLedgerWorld;
use Tests\Support\BuildsSellerWithdrawSchema;
use Tests\TestCase;

/**
 * The seller's app asks for a payout by the name of a balance, through its real route (E-17.2, e:415), and the withdrawals that can name none are refused to a
 * shop of two.
 */
class APayoutIsAskedForByNameTest extends TestCase
{
    use BuildsSellerLedgerWorld;
    use BuildsSellerWithdrawSchema;

    private const SELLER = 4;

    private const TOKEN = 'the-token-of-a-shop-that-sells-in-two-currencies';

    private const TABLES_OF_THE_BOOKS = ['vendor_ledger_entries', 'order_item_commissions', 'vendor_payout_requests', 'vendor_bank_change_logs'];

    private const PAYOUTS = '/api/v3/seller/seller-center/payouts';

    protected function setUp(): void
    {
        parent::setUp();

        Event::fakeExcept([CacheFlushed::class]);
        $this->buildSellerWithdrawSchema();
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'SAR', 'symbol' => 'SR', 'exchange_rate' => 1],
            ['id' => 2, 'code' => 'KWD', 'symbol' => 'KD', 'exchange_rate' => 0.082],
        ]);
        $this->setBusinessSetting('system_default_currency', '1');
        $this->useSingleCurrency();
        $this->insertSeller(id: self::SELLER, token: self::TOKEN);
        $this->insertWallet(sellerId: self::SELLER, totalEarning: 500, pendingWithdraw: 0);
        $this->insertWithdrawalMethod(id: 1, name: 'Bank');

        array_map(Schema::dropIfExists(...), self::TABLES_OF_THE_BOOKS);
        $this->createSellerLedgerTables();
        $this->createThePayoutRequestsTable();
        $this->sold(1, 'SAR', 400);
        $this->sold(2, 'KWD', 12.345);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        array_map(Schema::dropIfExists(...), self::TABLES_OF_THE_BOOKS);

        parent::tearDown();
    }

    public function test_the_app_is_told_each_balance_and_draws_on_the_one_it_names(): void
    {
        config(['gcc.ledgers.keyed_by_entity_and_currency' => true]);

        $this->ask('GET', self::PAYOUTS)->assertOk()
            ->assertJsonPath('accounts.*.key', ['KWD', 'SAR'])
            ->assertJsonPath('accounts.*.withdrawable', [12.345, 400])
            ->assertJsonPath('withdrawable', null);

        $this->ask('POST', self::PAYOUTS, ['amount' => 5])->assertForbidden()
            ->assertJsonPath('message', 'Choose the balance to be paid from.')
            ->assertJsonPath('accounts.*.withdrawable', [12.345, 400]);
        $this->ask('POST', self::PAYOUTS, ['amount' => 5, 'account' => 'AED'])->assertForbidden();
        $this->ask('POST', self::PAYOUTS, ['amount' => 5, 'account' => ['KWD']])->assertForbidden();
        $this->ask('POST', self::PAYOUTS, ['amount' => 12.346, 'account' => 'KWD'])->assertForbidden();
        $this->assertSame(0, VendorPayoutRequest::query()->count());

        $this->ask('POST', self::PAYOUTS, ['amount' => 5, 'account' => 'KWD'])->assertOk()->assertJsonPath('request.currency', 'KWD');

        $this->ask('GET', self::PAYOUTS)->assertJsonPath('accounts.*.withdrawable', [7.345, 400]);
    }

    public function test_as_shipped_the_answer_has_no_balances_to_name_and_a_name_changes_nothing(): void
    {
        $this->ask('GET', self::PAYOUTS)->assertOk()->assertJsonMissingPath('accounts');

        $this->ask('POST', self::PAYOUTS, ['amount' => 5, 'account' => 'KWD'])->assertOk()->assertJsonPath('request.currency', 'SAR');
    }

    /** The smallest payout is set in riyals. It holds for riyals, and is not read as a hundred dinars. */
    public function test_the_smallest_payout_of_the_platform_is_asked_of_its_own_currency(): void
    {
        config(['gcc.ledgers.keyed_by_entity_and_currency' => true]);
        $this->setBusinessSetting('payout_minimum_amount', '100');
        Cache::flush();

        $this->ask('POST', self::PAYOUTS, ['amount' => 99, 'account' => 'SAR'])->assertForbidden();
        $this->ask('POST', self::PAYOUTS, ['amount' => 5, 'account' => 'KWD'])->assertOk();
        $this->ask('POST', self::PAYOUTS, ['amount' => 100, 'account' => 'SAR'])->assertOk();
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function withdrawalsThatNameNoBalance(): iterable
    {
        yield 'the app' => ['/api/v3/seller/balance-withdraw', ['amount' => 5, 'withdraw_method_id' => 1]];
        yield 'an edit of it in the app' => ['/api/v3/seller/balance-withdraw-update', ['amount' => 5, 'withdraw_method_id' => 1, 'withdraw_request_id' => 9]];
        yield 'the app of before' => ['/api/v2/seller/balance-withdraw', ['amount' => 5]];
    }

    #[DataProvider('withdrawalsThatNameNoBalance')]
    public function test_a_withdrawal_that_can_name_no_balance_is_refused_to_a_shop_of_two(string $address, array $form): void
    {
        $this->insertRequest(id: 9, sellerId: self::SELLER, amount: 3, approved: 0);
        config(['gcc.ledgers.keyed_by_entity_and_currency' => true]);

        $this->ask('POST', $address, $form)->assertForbidden()
            ->assertJsonPath('message', 'This account holds more than one balance. Ask for a payout from one of them on the payouts page.');
        $this->assertEquals([3], DB::table('withdraw_requests')->pluck('amount')->all());

        config(['gcc.ledgers.keyed_by_entity_and_currency' => false]);
        $this->ask('POST', $address, $form)->assertOk();
    }

    private function ask(string $verb, string $address, array $form = []): TestResponse
    {
        app('auth')->forgetGuards();

        return $this->json($verb, $address, $form, ['Authorization' => 'Bearer ' . self::TOKEN]);
    }

    private function sold(int $line, string $currency, float $amount): void
    {
        $this->recordTheCommissionOf(self::SELLER, orderId: $line, orderLine: $line, currency: $currency, sale: $amount, commission: 0);
        app(VendorLedger::class)->record(
            sellerId: self::SELLER,
            entryType: VendorLedgerEntry::TYPE_ORDER_EARNING,
            credit: $amount,
            status: VendorLedgerEntry::STATUS_AVAILABLE,
            referenceType: 'order_details',
            referenceId: $line,
            currency: $currency,
        );
    }
}
