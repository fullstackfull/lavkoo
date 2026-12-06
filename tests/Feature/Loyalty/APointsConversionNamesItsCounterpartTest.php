<?php

namespace Tests\Feature\Loyalty;

use App\Contracts\Repositories\LoyaltyPointTransactionRepositoryInterface;
use App\Http\Controllers\RestAPI\v1\UserLoyaltyController as ApiUserLoyaltyController;
use App\Http\Controllers\Web\UserLoyaltyController as WebUserLoyaltyController;
use App\Http\Requests\Web\LoyaltyExchangeCurrencyRequest;
use App\Models\User;
use App\Services\Loyalty\PointsToWalletConversion;
use App\Services\Storefront\LedgerAttribution;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Loyalty\LoyaltyTables;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\Wallet\WalletTables;
use Tests\TestCase;

/**
 * What the two rows of a points conversion say they are for (E-05), at both endpoints that make one.
 *
 * Moving points into the wallet writes two rows in one transaction: a wallet CREDIT and a points DEBIT. Neither had an order, a
 * payment or a refund behind it, so neither carried a source, and the only thing tying them together was that the points row put
 * the wallet row's uuid in its free-text `reference` -- one-way, in the column the platform also fills with literals such as
 * `order_refund`. Read from the wallet side, the credit came from nowhere. That is what an accountant reconciling the two ledgers
 * against each other has to be able to answer, and it is the last clause of the criterion the point-of-sale debits closed the rest
 * of.
 *
 * The three kinds of source the criterion names do not cover a conversion, because a conversion has none of them: it is the
 * customer moving their own money between two of their own balances. So the pair is given one id of its own, minted where the pair
 * is made, and BOTH rows name it -- `source_type` `conversion`, the same `source_id` -- which lets a reader walk from either row to
 * the other and tells two conversions apart. The decision is recorded in `docs/gcc/tracker/axis-e-wallets-loyalty-and-financial-records.md`.
 *
 * No actor: the customer is the account holder, not a staff member acting on the account, and `user_id` already says whose money it
 * is. Recording a staff actor here would be a false line in the audit trail.
 *
 * The `reference` the points row has always carried is untouched, so nothing that reads it changes, and nothing is written at all
 * before the ledger migration has run, which the last case pins.
 */
class APointsConversionNamesItsCounterpartTest extends TestCase
{
    use RestoresLanguageFiles;

    private const LEDGER_MIGRATION = 'migrations/2026_12_05_100000_add_attribution_to_wallet_and_loyalty_ledgers.php';

    private const CUSTOMER_ID = 1;

    private const POINTS = 60;

    /** @return array<string, array{string}> */
    public static function endpoints(): array
    {
        return ['the customer app' => ['api'], 'the website' => ['web']];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        LoyaltyTables::drop();
        WalletTables::drop();
        WalletTables::create();
        LoyaltyTables::create();
        WalletTables::setSetting('wallet_status', '1');
        WalletTables::setSetting('loyalty_point_minimum_point', '10');
        LoyaltyTables::enableLoyaltyPoints();
        WalletTables::seedCustomer(self::CUSTOMER_ID, 0.0);
        DB::table('users')->where('id', self::CUSTOMER_ID)->update(['loyalty_point' => 1000.0]);
        // The website's formula takes the credit back through the currency in force, so the session has to carry one: with no rate at
        // all `localToDefaultCurrency` divides by zero. One for one, because what a point is worth is LF-1's question and not this
        // test's -- what is read here is the two rows' attribution, which the figure does not touch.
        session(['currency_code' => 'USD', 'currency_exchange_rate' => 1]);
        Mail::fake();

        $this->runTheLedgerMigration();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();
        LoyaltyTables::drop();
        WalletTables::drop();

        parent::tearDown();
    }

    /** The shipped migration, so the columns the attribution writes are the columns the platform gets. */
    private function runTheLedgerMigration(): void
    {
        (require database_path(self::LEDGER_MIGRATION))->up();
        app(LedgerAttribution::class)->flush();
    }

    /** A conversion of 60 points, made at one of the two endpoints that make one, each through its own controller action. */
    private function convert(string $endpoint, int $points = self::POINTS): void
    {
        if ($endpoint === 'api') {
            $request = Request::create('/api/v1/customer/loyalty/loyalty-exchange-currency', 'POST', ['point' => $points]);
            $request->setUserResolver(fn (): ?User => User::query()->find(self::CUSTOMER_ID));
            app(ApiUserLoyaltyController::class)->loyalty_exchange_currency($request, app(PointsToWalletConversion::class));

            return;
        }

        $this->actingAs(User::query()->findOrFail(self::CUSTOMER_ID), 'customer');
        app(WebUserLoyaltyController::class)->getLoyaltyExchangeCurrency(
            LoyaltyExchangeCurrencyRequest::create('/loyalty-exchange-currency', 'POST', ['point' => $points]),
        );
    }

    /** @return array<string, mixed> the attribution of the one row of a ledger */
    private function theRecordOf(string $table): array
    {
        $row = (array) DB::table($table)->sole();

        return [
            'source_type' => $row['source_type'],
            'source_id' => $row['source_id'],
            'actor_type' => $row['actor_type'],
            'actor_id' => $row['actor_id'],
        ];
    }

    #[DataProvider('endpoints')]
    public function test_the_wallet_credit_and_the_points_debit_of_one_conversion_name_the_same_conversion(string $endpoint): void
    {
        $this->convert($endpoint);

        $wallet = $this->theRecordOf('wallet_transactions');
        $points = $this->theRecordOf('loyalty_point_transactions');

        $this->assertSame('conversion', $wallet['source_type'], 'the wallet credit still says it came from nowhere');
        $this->assertSame('conversion', $points['source_type'], 'the points debit still says it went nowhere');
        $this->assertNotNull($wallet['source_id']);
        $this->assertSame($wallet['source_id'], $points['source_id'], 'the two rows of one conversion do not name the same conversion');
    }

    /** The customer moved their own money, so no staff member is recorded as having moved it. */
    #[DataProvider('endpoints')]
    public function test_a_conversion_records_no_staff_actor(string $endpoint): void
    {
        $this->convert($endpoint);

        $this->assertSame([null, null], [$this->theRecordOf('wallet_transactions')['actor_type'], $this->theRecordOf('wallet_transactions')['actor_id']]);
        $this->assertSame([null, null], [$this->theRecordOf('loyalty_point_transactions')['actor_type'], $this->theRecordOf('loyalty_point_transactions')['actor_id']]);
    }

    /** Two conversions by one customer are two movements, and a reconciler has to be able to tell which credit belongs to which debit. */
    #[DataProvider('endpoints')]
    public function test_two_conversions_name_two_different_conversions(string $endpoint): void
    {
        $this->convert($endpoint);
        $this->convert($endpoint);

        $this->assertSame(2, DB::table('wallet_transactions')->count());
        $sources = DB::table('wallet_transactions')->orderBy('id')->pluck('source_id')->all();
        $this->assertCount(2, array_unique($sources), 'both conversions were given the same id');
        $this->assertSame($sources, DB::table('loyalty_point_transactions')->orderBy('id')->pluck('source_id')->all(), 'the pairs are crossed');
    }

    /** The free-text reference the points row has always carried is untouched: it still holds the wallet row's own id. */
    #[DataProvider('endpoints')]
    public function test_the_reference_the_points_row_has_always_carried_is_unchanged(string $endpoint): void
    {
        $this->convert($endpoint);

        $this->assertSame(
            (string) DB::table('wallet_transactions')->sole()->transaction_id,
            (string) DB::table('loyalty_point_transactions')->sole()->reference,
        );
    }

    /** A conversion whose points debit is refused writes neither row, so there is no half-named pair to read. */
    public function test_a_refused_conversion_writes_neither_row(): void
    {
        $this->mock(LoyaltyPointTransactionRepositoryInterface::class, function (MockInterface $mock): void {
            $mock->shouldReceive('addLoyaltyPointTransaction')->once()->andReturn(false);
        });

        $this->convert('api');

        $this->assertSame(0, DB::table('wallet_transactions')->count());
        $this->assertSame(0, DB::table('loyalty_point_transactions')->count());
        $this->assertSame(1000.0, LoyaltyTables::loyaltyPointsOf(self::CUSTOMER_ID));
    }

    /** Before the ledger migration has run there are no columns to fill, and the conversion moves the same money it moves today. */
    #[DataProvider('endpoints')]
    public function test_with_the_ledger_columns_absent_the_conversion_is_written_exactly_as_it_is_today(string $endpoint): void
    {
        (require database_path(self::LEDGER_MIGRATION))->down();
        app(LedgerAttribution::class)->flush();
        $this->assertFalse(Schema::hasColumn('wallet_transactions', 'source_type'), 'the pre-migration world');

        $this->convert($endpoint);

        $this->assertSame(940.0, LoyaltyTables::loyaltyPointsOf(self::CUSTOMER_ID));
        $this->assertSame(1, DB::table('wallet_transactions')->where('transaction_type', 'loyalty_point')->count());
        $this->assertSame(self::POINTS * 1.0, (float) DB::table('loyalty_point_transactions')->sole()->debit);
    }
}
