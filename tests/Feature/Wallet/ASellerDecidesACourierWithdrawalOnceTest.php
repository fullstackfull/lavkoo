<?php

namespace Tests\Feature\Wallet;

use App\Contracts\Repositories\WithdrawRequestRepositoryInterface;
use App\Events\WithdrawStatusUpdateEvent;
use App\Http\Controllers\Vendor\DeliveryMan\DeliveryManWithdrawController as VendorCourierWithdrawController;
use App\Http\Requests\Vendor\DeliveryManWithdrawRequest;
use App\Models\Seller;
use App\Services\DeliveryManService;
use App\Services\DeliveryManWithdrawService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDeliveryManWithdrawSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The seller app decides one of its delivery men's withdrawals ONCE (E-12's third screen).
 *
 * A withdrawal request is a reservation: `pending_withdraw` holds the amount until someone decides. An approval turns it into money
 * withdrawn and takes it out of the balance; a denial releases it and leaves the balance alone. The admin panel and the vendor panel
 * were taught to claim that decision -- the request's row is written WHERE it is still pending, and nothing else happens unless that
 * update took exactly one row -- and `PUT api/v3/seller/delivery-man/withdraw/status-update` was not.
 *
 * What it did instead: read the wallet with nothing holding it, work the new totals out in PHP, write them back, and save the request
 * afterwards without ever asking what the request's status was. So the same decision posted twice moved the money twice -- the courier's
 * balance fell again for one payout, `total_withdraw` grew again and the reservation went negative, which RAISES the withdrawable
 * balance, because withdrawable is the balance less what is reserved. Anything the app sent that was not 1 took the denial branch and
 * was written as the status. The request did not even have to be a courier's: a seller's OWN payout request carries their `seller_id`
 * and no delivery man, and this endpoint would decide it. And the courier was told by push before anything was written.
 *
 * Every test here drives the real route through the real seller authentication. The RACE is not here: it is one settlement with the
 * other two screens, and `tests/Feature/Concurrency/DeliveryManWithdrawConcurrencyTest` races it on a real engine.
 */
class ASellerDecidesACourierWithdrawalOnceTest extends TestCase
{
    use BuildsDeliveryManWithdrawSchema;
    use RestoresLanguageFiles;

    private const SELLER = 3;

    private const ANOTHER_SELLER = 4;

    private const COURIER = 7;

    private const REQUEST = 10;

    private const AMOUNT = 200.0;

    private const BALANCE = 1000.0;

    private const TOKEN = 'seller-token-0123456789-0123456789';

    private const ANOTHER_TOKEN = 'other-seller-token-0123456789-0123';

    private const DECIDE = '/api/v3/seller/delivery-man/withdraw/status-update';

    private const APPROVE = 1;

    private const DENY = 2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        Event::fake();
        Cache::flush();
        $this->buildDeliveryManWithdrawSchema();
        $this->useSingleCurrency();
        $this->insertSeller(id: self::SELLER, token: self::TOKEN);
        $this->insertSeller(id: self::ANOTHER_SELLER, token: self::ANOTHER_TOKEN);
        DB::table('delivery_men')->insert([
            'id' => self::COURIER, 'seller_id' => self::SELLER, 'f_name' => 'Rider', 'email' => 'rider@example.test',
            'app_language' => 'ar', 'fcm_token' => 'courier-device-token', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** The courier has a balance and has asked for part of it, which is the state a decision is made in. */
    private function aPendingRequest(?int $courier = self::COURIER, int $seller = self::SELLER): void
    {
        if ($courier !== null) {
            DB::table('deliveryman_wallets')->insert([
                'delivery_man_id' => $courier, 'current_balance' => self::BALANCE, 'cash_in_hand' => 0,
                'pending_withdraw' => self::AMOUNT, 'total_withdraw' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        DB::table('withdraw_requests')->insert([
            'id' => self::REQUEST, 'delivery_man_id' => $courier, 'seller_id' => $seller, 'amount' => self::AMOUNT,
            'approved' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function decide(mixed $approved, string $token = self::TOKEN, mixed $id = self::REQUEST): TestResponse
    {
        return $this->withToken($token)->putJson(self::DECIDE, ['id' => $id, 'approved' => $approved, 'note' => 'decided']);
    }

    /** @return array<string, float> the three figures a decision moves */
    private function wallet(int $courier = self::COURIER): array
    {
        $row = DB::table('deliveryman_wallets')->where('delivery_man_id', $courier)->first();

        return [
            'current_balance' => (float) $row->current_balance,
            'pending_withdraw' => (float) $row->pending_withdraw,
            'total_withdraw' => (float) $row->total_withdraw,
        ];
    }

    private function statusOfTheRequest(): int
    {
        return (int) DB::table('withdraw_requests')->where('id', self::REQUEST)->value('approved');
    }

    public function test_an_approval_pays_the_courier_once(): void
    {
        $this->aPendingRequest();

        $this->decide(self::APPROVE)->assertOk();

        $this->assertSame(self::APPROVE, $this->statusOfTheRequest());
        $this->assertSame(
            ['current_balance' => 800.0, 'pending_withdraw' => 0.0, 'total_withdraw' => self::AMOUNT],
            $this->wallet(),
            'the amount left the balance and is recorded as withdrawn',
        );
    }

    public function test_a_second_approval_of_the_same_request_pays_nothing_more(): void
    {
        $this->aPendingRequest();

        $this->decide(self::APPROVE)->assertOk();
        $this->decide(self::APPROVE)->assertStatus(403);

        $this->assertSame(
            ['current_balance' => 800.0, 'pending_withdraw' => 0.0, 'total_withdraw' => self::AMOUNT],
            $this->wallet(),
            'one payout, one movement',
        );
    }

    public function test_a_denial_releases_the_reservation_and_leaves_the_balance_alone(): void
    {
        $this->aPendingRequest();

        $this->decide(self::DENY)->assertOk();

        $this->assertSame(self::DENY, $this->statusOfTheRequest());
        $this->assertSame(
            ['current_balance' => self::BALANCE, 'pending_withdraw' => 0.0, 'total_withdraw' => 0.0],
            $this->wallet(),
            'the courier may ask for it again; nothing was paid',
        );
    }

    /** A repeat denial used to release the reservation afresh, and withdrawable is the balance LESS the reservation. */
    public function test_a_second_denial_releases_nothing_more(): void
    {
        $this->aPendingRequest();

        $this->decide(self::DENY)->assertOk();
        $this->decide(self::DENY)->assertStatus(403);

        $this->assertSame(
            ['current_balance' => self::BALANCE, 'pending_withdraw' => 0.0, 'total_withdraw' => 0.0],
            $this->wallet(),
            'the reservation is released once, so the withdrawable balance cannot be grown by re-posting',
        );
    }

    /** @return array<string, array{mixed}> */
    public static function decisionsThatAreNeitherApprovalNorDenial(): array
    {
        return [
            'still pending' => [0],
            'a third status' => [3],
            'a word' => ['approved'],
            'nothing at all' => [null],
        ];
    }

    #[DataProvider('decisionsThatAreNeitherApprovalNorDenial')]
    public function test_a_decision_that_is_neither_an_approval_nor_a_denial_is_refused(mixed $approved): void
    {
        $this->aPendingRequest();

        $this->decide($approved)->assertStatus(403);

        $this->assertSame(0, $this->statusOfTheRequest(), 'the request is still pending');
        $this->assertSame(
            ['current_balance' => self::BALANCE, 'pending_withdraw' => self::AMOUNT, 'total_withdraw' => 0.0],
            $this->wallet(),
            'and nothing moved for [' . var_export($approved, true) . ']',
        );
    }

    public function test_another_sellers_courier_request_cannot_be_decided(): void
    {
        $this->aPendingRequest();

        $this->decide(self::APPROVE, token: self::ANOTHER_TOKEN)->assertStatus(403);

        $this->assertSame(0, $this->statusOfTheRequest(), 'the request is still pending');
        $this->assertSame(self::AMOUNT, $this->wallet()['pending_withdraw'], 'and still reserved');
    }

    /**
     * A seller's OWN payout request is not a courier's, and this endpoint does not decide it.
     *
     * The request carries the seller's `seller_id` and no delivery man, and nothing here asked for one: a seller could post their own
     * pending payout to this endpoint and have it approved on their own say-so.
     */
    public function test_a_sellers_own_payout_request_cannot_be_decided_here(): void
    {
        $this->aPendingRequest(courier: null);

        $this->decide(self::APPROVE)->assertStatus(403);

        $this->assertSame(0, $this->statusOfTheRequest(), 'the seller did not approve their own payout');
    }

    /** A request that names no row at all, and one that is not a number: neither decides anything. */
    public function test_an_id_that_names_no_request_of_this_seller_decides_nothing(): void
    {
        $this->aPendingRequest();

        $this->decide(self::APPROVE, id: 999)->assertStatus(403);
        $this->decide(self::APPROVE, id: 'tenth')->assertStatus(403);

        $this->assertSame(0, $this->statusOfTheRequest(), 'the real request is untouched');
    }

    /** A courier who has never been paid has no wallet row; the decision still lands, as it does on the admin screen. */
    public function test_a_courier_with_no_wallet_row_is_decided_without_failing(): void
    {
        $this->aPendingRequest(courier: self::COURIER);
        DB::table('deliveryman_wallets')->where('delivery_man_id', self::COURIER)->delete();

        $this->decide(self::DENY)->assertOk();

        $this->assertSame(self::DENY, $this->statusOfTheRequest());
        $this->assertSame(1, DB::table('deliveryman_wallets')->where('delivery_man_id', self::COURIER)->count(), 'a wallet row was made to decide against');
    }

    public function test_the_courier_is_told_in_their_own_language_once_the_decision_is_written(): void
    {
        $this->aPendingRequest();

        $this->decide(self::APPROVE)->assertOk();

        Event::assertDispatchedTimes(WithdrawStatusUpdateEvent::class, 1);
        Event::assertDispatched(WithdrawStatusUpdateEvent::class, static fn (WithdrawStatusUpdateEvent $event): bool => $event->lang === 'ar'
            && $event->type === 'delivery_man'
            && $event->fcmToken === 'courier-device-token'
            && (int) $event->status === self::APPROVE);
    }

    /** A push is not reversible, so a decision that decided nothing tells the courier nothing. */
    public function test_a_decision_that_decided_nothing_tells_the_courier_nothing(): void
    {
        $this->aPendingRequest();

        $this->decide(self::APPROVE)->assertOk();
        $this->decide(self::APPROVE)->assertStatus(403);

        Event::assertDispatchedTimes(WithdrawStatusUpdateEvent::class, 1);
    }

    /**
     * The vendor panel tells the courier in their own language too.
     *
     * Its push read `$withdraw->delivery_men?->app_language` -- no such relation, so the expression was always null and every courier
     * was told in the platform's default language however their app was set.
     */
    public function test_the_vendor_panel_tells_the_courier_in_their_own_language(): void
    {
        $this->aPendingRequest();
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER, 'f_name' => 'Shop']), 'seller');

        (new VendorCourierWithdrawController(
            app(WithdrawRequestRepositoryInterface::class),
            app(DeliveryManWithdrawService::class),
            app(DeliveryManService::class),
        ))->updateStatus(DeliveryManWithdrawRequest::create('/', 'POST', ['approved' => self::APPROVE, 'note' => 'decided']), self::REQUEST);

        Event::assertDispatched(WithdrawStatusUpdateEvent::class, static fn (WithdrawStatusUpdateEvent $event): bool => $event->lang === 'ar'
            && $event->fcmToken === 'courier-device-token');
    }
}
