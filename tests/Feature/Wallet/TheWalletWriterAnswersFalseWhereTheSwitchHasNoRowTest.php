<?php

namespace Tests\Feature\Wallet;

use App\Services\Customer\CustomerWalletWriter;
use App\Services\Customer\WalletPosting;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsMarketAccountSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The one wallet writer's first line reads a setting row that an installation need not have.
 *
 * `CustomerWalletWriter::write()` opens with `BusinessSetting::where('type', 'wallet_status')->first()->value != 1`, and its own docblock
 * promises the method "answers false when the wallet is switched off". On an installation whose `wallet_status` row was never written,
 * `first()` is null and `->value` reads a property on null. PHP 8 makes that a WARNING rather than a fatal -- `Attempt to read property
 * "value" on null`, evaluating to null -- but Laravel's `HandleExceptions::handleError` raises it as an `ErrorException`, so the whole
 * movement is a 500 instead of the documented `false`. Measured with a `set_error_handler` probe on 2026-12-19: the bare read threw,
 * while `$null->value ?? 0` did not throw and gave 0.
 *
 * This is the money path of a family `RestAPI/v3/seller/POSController.php:712` already names in a comment of its own -- "was a 500
 * wherever the row is not installed, which is #245's family: `getWebConfig` answers null for a missing row, and null == 0 holds". The
 * same reasoning closes it here: `getWebConfig(name: 'wallet_status')` answers null for the absent row, `null != 1` holds, and the
 * writer refuses the movement rather than crashing on its own first line.
 *
 * Six callers come through this writer -- `CustomerTrait`, `CustomerManager`, `OrderManager`, `WalletTransactionRepository` and the two
 * storefront paths -- so the shape is reached from every surface that moves a customer's money, and the refusal it owes them is the one
 * its contract states.
 *
 * {@see MarketAnswersFromItsAccountTest}, which inserts the row deliberately and says in a comment of its own that this world "does not
 * set either way" -- which is why not inserting it is the whole of the arrangement here.
 */
class TheWalletWriterAnswersFalseWhereTheSwitchHasNoRowTest extends TestCase
{
    use BuildsMarketAccountSchema;
    use RestoresLanguageFiles;

    private const CUSTOMER = 1;

    private const BALANCE = 250.5;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildMarketAccountSchema();
        $this->runMarketAccountMigration();
        $this->seedCustomer(self::CUSTOMER, walletBalance: self::BALANCE);
        // Deliberately NOT inserting `wallet_status`: an installation whose settings were never seeded is what this measures.
        clearWebConfigCacheKeys();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_switch_row_really_is_absent(): void
    {
        $this->assertSame(
            0,
            DB::table('business_settings')->where('type', 'wallet_status')->count(),
            'the arrangement this test measures is an installation with no wallet_status row at all',
        );
    }

    public function test_a_credit_is_refused_rather_than_crashed_where_the_switch_has_no_row(): void
    {
        $answer = CustomerWalletWriter::write(
            self::CUSTOMER,
            WalletPosting::of(transactionType: 'add_fund_by_admin', amount: 25.0),
        );

        $this->assertFalse($answer, 'the writer promises false when the wallet is switched off, and an absent row is switched off');
    }

    public function test_a_debit_is_refused_rather_than_crashed_where_the_switch_has_no_row(): void
    {
        $answer = CustomerWalletWriter::write(
            self::CUSTOMER,
            WalletPosting::of(transactionType: 'order_place', amount: -10.0),
        );

        $this->assertFalse($answer);
    }

    public function test_a_refused_movement_leaves_the_balance_and_the_ledger_alone(): void
    {
        CustomerWalletWriter::write(
            self::CUSTOMER,
            WalletPosting::of(transactionType: 'add_fund_by_admin', amount: 25.0),
        );

        $this->assertSame(
            self::BALANCE,
            (float) DB::table('users')->where('id', self::CUSTOMER)->value('wallet_balance'),
        );
        $this->assertSame(0, DB::table('wallet_transactions')->count(), 'a refusal writes no ledger row');
    }
}
