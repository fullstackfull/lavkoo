<?php

namespace Tests\Feature\Wallet;

use App\Enums\Wallet\CourierWithdrawalFiling;
use App\Services\DeliveryManWithdrawService;
use App\Traits\CommonTrait;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDeliveryManWithdrawSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * What a delivery man asks to be paid is reserved against their wallet, or nothing is written (E-12's filing half).
 *
 * Filing a withdrawal request is a RESERVATION: `pending_withdraw` is what stops the same balance being asked for twice, and an admin
 * later pays against the row. The courier app read the wallet, worked out the withdrawable balance, inserted the request row and only
 * then added the amount to `pending_withdraw` -- outside any transaction, with nothing locked -- so the reservation could be missed
 * while the request stood: a delivery man with no wallet row at all reached `$wallet->pending_withdraw` on null, which is a 500 AFTER
 * the request row was written, leaving a request nothing had reserved and a balance that could be asked for again.
 *
 * The amounts here are the wallet's own currency. The arithmetic is one rule, `DeliveryManWithdrawService::withdrawableOf()`, which
 * `CommonTrait::delivery_man_withdrawable_balance()` also asks: a guard that measured the balance differently from the reservation is
 * the defect this is about.
 *
 * The RACE is in `tests/Feature/Concurrency/CourierWithdrawFilingConcurrencyTest`, which needs a real engine; this file is the
 * behaviour one process can see.
 */
class ACourierWithdrawalIsReservedAgainstTheWalletTest extends TestCase
{
    use BuildsDeliveryManWithdrawSchema;
    use RestoresLanguageFiles;

    private const COURIER = 7;

    private const SELLER = 3;

    private const TOKEN = 'courier-token-0123456789-0123456789';

    private const FILE = '/api/v2/delivery-man/withdraw-request';

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Cache::flush();
        $this->buildDeliveryManWithdrawSchema();
        $this->useSingleCurrency();
        $this->insertSeller(id: self::SELLER, token: 'seller-token-0123456789-0123456789');
        DB::table('delivery_men')->insert([
            'id' => self::COURIER, 'seller_id' => self::SELLER, 'f_name' => 'Rider', 'email' => 'rider@example.test',
            'auth_token' => self::TOKEN, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function giveTheCourierAWallet(float $balance, float $cashInHand = 0, float $pendingWithdraw = 0): void
    {
        DB::table('deliveryman_wallets')->insert([
            'delivery_man_id' => self::COURIER, 'current_balance' => $balance, 'cash_in_hand' => $cashInHand,
            'pending_withdraw' => $pendingWithdraw, 'total_withdraw' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function file(mixed $amount, string $note = 'please pay me'): TestResponse
    {
        return $this->withHeader('Authorization', 'Bearer ' . self::TOKEN)
            ->postJson(self::FILE, ['amount' => $amount, 'note' => $note]);
    }

    /** @return array{requests: int, amount: float|null, reserved: float|null} */
    private function whatWasWritten(): array
    {
        $wallet = DB::table('deliveryman_wallets')->where('delivery_man_id', self::COURIER)->first();

        return [
            'requests' => DB::table('withdraw_requests')->where('delivery_man_id', self::COURIER)->count(),
            'amount' => (float) DB::table('withdraw_requests')->where('delivery_man_id', self::COURIER)->value('amount'),
            'reserved' => $wallet === null ? null : (float) $wallet->pending_withdraw,
        ];
    }

    public function test_a_request_the_balance_covers_is_filed_and_reserved_in_one_step(): void
    {
        $this->giveTheCourierAWallet(balance: 1000);

        $this->file(amount: 200)->assertOk();

        $this->assertSame(
            ['requests' => 1, 'amount' => 200.0, 'reserved' => 200.0],
            $this->whatWasWritten(),
            'the request and the reservation are both there',
        );
        $this->assertSame(
            [self::SELLER, 0],
            [(int) DB::table('withdraw_requests')->value('seller_id'), (int) DB::table('withdraw_requests')->value('approved')],
            'it is filed against the shop the courier works for, and pending',
        );
    }

    public function test_a_request_above_the_withdrawable_balance_reserves_nothing(): void
    {
        $this->giveTheCourierAWallet(balance: 1000);

        $this->file(amount: 1200)->assertStatus(403);

        $this->assertSame(['requests' => 0, 'amount' => 0.0, 'reserved' => 0.0], $this->whatWasWritten(), 'nothing was written');
    }

    /** Cash the courier is still holding, and what earlier requests reserved, are not theirs to withdraw. */
    public function test_cash_in_hand_and_an_earlier_reservation_are_not_withdrawable(): void
    {
        $this->giveTheCourierAWallet(balance: 1000, cashInHand: 300, pendingWithdraw: 200);

        $this->file(amount: 600)->assertStatus(403);
        $this->assertSame(['requests' => 0, 'amount' => 0.0, 'reserved' => 200.0], $this->whatWasWritten(), '600 of a withdrawable 500 is refused');

        $this->file(amount: 500)->assertOk();
        $this->assertSame(['requests' => 1, 'amount' => 500.0, 'reserved' => 700.0], $this->whatWasWritten(), 'and the whole of the 500 may be asked for');
    }

    public function test_the_same_balance_cannot_be_asked_for_twice(): void
    {
        $this->giveTheCourierAWallet(balance: 1000);

        $this->file(amount: 1000)->assertOk();
        $this->file(amount: 1000)->assertStatus(403);

        $this->assertSame(['requests' => 1, 'amount' => 1000.0, 'reserved' => 1000.0], $this->whatWasWritten(), 'one request, one reservation');
    }

    /** @return array<string, array{mixed}> */
    public static function amountsThatAreNotAnAmount(): array
    {
        return ['zero' => [0], 'negative' => [-50], 'not a number' => ['pay me'], 'nothing at all' => [null]];
    }

    #[DataProvider('amountsThatAreNotAnAmount')]
    public function test_an_amount_that_is_not_an_amount_is_refused(mixed $amount): void
    {
        $this->giveTheCourierAWallet(balance: 1000);

        $this->file(amount: $amount)->assertStatus(403);

        $this->assertSame(['requests' => 0, 'amount' => 0.0, 'reserved' => 0.0], $this->whatWasWritten(), 'nothing was written for [' . var_export($amount, true) . ']');
    }

    /** A courier with no wallet has nothing to reserve against: this used to be a 500 AFTER the request row was written. */
    public function test_a_courier_with_no_wallet_is_refused_and_no_request_is_written(): void
    {
        $this->file(amount: 50)->assertStatus(403);

        $this->assertSame(0, DB::table('withdraw_requests')->count(), 'no request was written');
        $this->assertSame(
            CourierWithdrawalFiling::BalanceDoesNotCover,
            app(DeliveryManWithdrawService::class)->file(deliveryManId: self::COURIER, parentId: self::SELLER, amount: 50, note: 'again'),
            'and the service says why rather than failing',
        );
    }

    /**
     * A store whose money cannot be converted is refused rather than filed at an invented rate.
     *
     * This is the rule the seller paths already apply through `WithdrawRequestService::getWithdrawAmountInWalletCurrency()`: under
     * multi-currency with no usable USD row, `Convert::usd()` falls back to 1:1, and the courier path used to store that figure.
     */
    public function test_a_store_that_cannot_convert_the_amount_files_nothing(): void
    {
        $this->giveTheCourierAWallet(balance: 1000);
        DB::table('currencies')->insert([
            ['id' => 1, 'code' => 'USD', 'exchange_rate' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'code' => 'SAR', 'exchange_rate' => 3.75, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->setBusinessSetting('system_default_currency', '2');
        $this->setBusinessSetting('currency_model', 'multi_currency');

        $this->file(amount: 200)->assertStatus(403);

        $this->assertSame(['requests' => 0, 'amount' => 0.0, 'reserved' => 0.0], $this->whatWasWritten(), 'nothing was written at a rate the store does not hold');
    }

    /** One rule: what the helper reports as withdrawable is what the filing will accept, down to the last unit. */
    public function test_the_helper_and_the_filing_measure_the_same_balance(): void
    {
        $this->giveTheCourierAWallet(balance: 1000, cashInHand: 125.5, pendingWithdraw: 74.5);

        $withdrawable = (float) CommonTrait::delivery_man_withdrawable_balance(self::COURIER);

        $this->assertSame(800.0, $withdrawable, 'the helper reports the balance less the cash and the reservation');
        $this->file(amount: $withdrawable)->assertOk();
        $this->assertSame(['requests' => 1, 'amount' => 800.0, 'reserved' => 874.5], $this->whatWasWritten(), 'and the filing accepts exactly that');
    }
}
