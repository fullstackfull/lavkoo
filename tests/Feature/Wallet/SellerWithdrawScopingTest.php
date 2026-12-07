<?php

namespace Tests\Feature\Wallet;

use App\Models\Seller;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsSellerWithdrawSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A seller may only update or close their own withdraw request, and only while it is still pending.
 *
 * Every request goes through the real route and its real seller authentication: the v3 bearer-token middleware with its payout permission,
 * the v2 token lookup, and the vendor panel's seller guard. Each refusal asserts that neither the request nor either wallet moved.
 */
class SellerWithdrawScopingTest extends TestCase
{
    use BuildsSellerWithdrawSchema;
    use RestoresLanguageFiles;

    private const OWNER_ID = 1;

    private const OTHER_ID = 2;

    private const OWNER_TOKEN = 'owner-token-0123456789-0123456789-0123456789';

    private const OTHER_TOKEN = 'other-token-0123456789-0123456789-0123456789';

    private const METHOD_ID = 1;

    private const PENDING = 0;

    private const APPROVED = 1;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildSellerWithdrawSchema();
        $this->useSingleCurrency();

        $this->insertSeller(self::OWNER_ID, self::OWNER_TOKEN);
        $this->insertSeller(self::OTHER_ID, self::OTHER_TOKEN);
        $this->insertWallet(self::OWNER_ID, totalEarning: 1000, pendingWithdraw: 0);
        $this->insertWallet(self::OTHER_ID, totalEarning: 500, pendingWithdraw: 200);
        $this->insertWithdrawalMethod(self::METHOD_ID, 'Bank');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_v3_update_of_another_sellers_pending_request_is_refused_and_moves_nothing(): void
    {
        $this->insertRequest(10, self::OTHER_ID, amount: 200, approved: self::PENDING);
        $before = $this->snapshot(10);

        $response = $this->v3Update(self::OWNER_TOKEN, requestId: 10, amount: 50);

        $response->assertStatus(403);
        $this->assertSame($before, $this->snapshot(10));
    }

    public function test_v3_close_of_another_sellers_pending_request_is_refused_and_the_request_survives(): void
    {
        $this->insertRequest(10, self::OTHER_ID, amount: 200, approved: self::PENDING);
        $before = $this->snapshot(10);

        $response = $this->v3Close(self::OWNER_TOKEN, requestId: 10);

        $response->assertStatus(403);
        $this->assertSame($before, $this->snapshot(10));
    }

    public function test_v2_close_of_another_sellers_pending_request_is_refused_and_the_request_survives(): void
    {
        $this->insertRequest(10, self::OTHER_ID, amount: 200, approved: self::PENDING);
        $before = $this->snapshot(10);

        $response = $this->v2Close(self::OWNER_TOKEN, requestId: 10, amount: 200);

        $response->assertStatus(400);
        $this->assertSame($before, $this->snapshot(10));
    }

    public function test_vendor_update_of_another_sellers_request_is_refused_and_moves_nothing(): void
    {
        $this->insertRequest(10, self::OTHER_ID, amount: 200, approved: self::PENDING);
        $before = $this->snapshot(10);

        $response = $this->vendorUpdate(self::OWNER_ID, requestId: 10, amount: 50);

        $response->assertRedirect();
        $this->assertContains('error', $this->toastTypes());
        $this->assertNotContains('success', $this->toastTypes());
        $this->assertSame($before, $this->snapshot(10));
    }

    public function test_v3_update_of_the_sellers_own_decided_request_is_refused_and_moves_nothing(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::APPROVED);
        $before = $this->snapshot(10);

        $response = $this->v3Update(self::OWNER_TOKEN, requestId: 10, amount: 50);

        $response->assertStatus(403);
        $this->assertSame($before, $this->snapshot(10));
    }

    public function test_vendor_update_of_the_sellers_own_decided_request_is_refused_and_moves_nothing(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::APPROVED);
        $before = $this->snapshot(10);

        $response = $this->vendorUpdate(self::OWNER_ID, requestId: 10, amount: 50);

        $response->assertRedirect();
        $this->assertContains('error', $this->toastTypes());
        $this->assertNotContains('success', $this->toastTypes());
        $this->assertSame($before, $this->snapshot(10));
    }

    public function test_v3_update_of_a_request_approved_after_it_was_read_is_refused_and_moves_nothing(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);
        $this->approveRequestRightAfterItIsRead(10);
        $expectedRequest = ['seller_id' => self::OWNER_ID, 'amount' => 200.0, 'approved' => self::APPROVED];
        $expectedWallets = ['owner' => $this->wallet(self::OWNER_ID), 'other' => $this->wallet(self::OTHER_ID)];

        $response = $this->v3Update(self::OWNER_TOKEN, requestId: 10, amount: 50);

        $response->assertStatus(403);
        $this->assertSame(['request' => $expectedRequest] + $expectedWallets, $this->snapshot(10));
    }

    public function test_vendor_update_of_a_request_approved_after_it_was_read_is_refused_and_moves_nothing(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);
        $this->approveRequestRightAfterItIsRead(10);
        $expectedRequest = ['seller_id' => self::OWNER_ID, 'amount' => 200.0, 'approved' => self::APPROVED];
        $expectedWallets = ['owner' => $this->wallet(self::OWNER_ID), 'other' => $this->wallet(self::OTHER_ID)];

        $response = $this->vendorUpdate(self::OWNER_ID, requestId: 10, amount: 50);

        $response->assertRedirect();
        $this->assertContains('error', $this->toastTypes());
        $this->assertNotContains('success', $this->toastTypes());
        $this->assertSame(['request' => $expectedRequest] + $expectedWallets, $this->snapshot(10));
    }

    public function test_vendor_update_of_a_request_moved_to_another_seller_after_it_was_read_is_refused_and_moves_nothing(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);
        $this->changeRequestRightAfterItIsRead(10, ['seller_id' => self::OTHER_ID]);
        $expectedRequest = ['seller_id' => self::OTHER_ID, 'amount' => 200.0, 'approved' => self::PENDING];
        $expectedWallets = ['owner' => $this->wallet(self::OWNER_ID), 'other' => $this->wallet(self::OTHER_ID)];

        $response = $this->vendorUpdate(self::OWNER_ID, requestId: 10, amount: 50);

        $response->assertRedirect();
        $this->assertContains('error', $this->toastTypes());
        $this->assertNotContains('success', $this->toastTypes());
        $this->assertSame(['request' => $expectedRequest] + $expectedWallets, $this->snapshot(10));
    }

    public function test_v3_close_of_a_request_approved_after_it_was_read_is_refused_and_the_request_survives(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);
        $this->approveRequestRightAfterItIsRead(10);
        $expectedRequest = ['seller_id' => self::OWNER_ID, 'amount' => 200.0, 'approved' => self::APPROVED];
        $expectedWallets = ['owner' => $this->wallet(self::OWNER_ID), 'other' => $this->wallet(self::OTHER_ID)];

        $response = $this->v3Close(self::OWNER_TOKEN, requestId: 10);

        $response->assertStatus(403);
        $this->assertSame(['request' => $expectedRequest] + $expectedWallets, $this->snapshot(10));
    }

    public function test_v2_close_of_a_request_approved_after_it_was_read_is_refused_and_the_request_survives(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);
        $this->approveRequestRightAfterItIsRead(10);
        $expectedRequest = ['seller_id' => self::OWNER_ID, 'amount' => 200.0, 'approved' => self::APPROVED];
        $expectedWallets = ['owner' => $this->wallet(self::OWNER_ID), 'other' => $this->wallet(self::OTHER_ID)];

        $response = $this->v2Close(self::OWNER_TOKEN, requestId: 10, amount: 200);

        $response->assertStatus(400);
        $this->assertSame(['request' => $expectedRequest] + $expectedWallets, $this->snapshot(10));
    }

    public function test_vendor_close_of_a_request_approved_after_it_was_read_is_refused_and_the_request_survives(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);
        $this->approveRequestRightAfterItIsRead(10);
        $expectedRequest = ['seller_id' => self::OWNER_ID, 'amount' => 200.0, 'approved' => self::APPROVED];
        $expectedWallets = ['owner' => $this->wallet(self::OWNER_ID), 'other' => $this->wallet(self::OTHER_ID)];

        $response = $this->vendorClose(self::OWNER_ID, requestId: 10);

        $response->assertRedirect();
        $this->assertContains('error', $this->toastTypes());
        $this->assertNotContains('success', $this->toastTypes());
        $this->assertSame(['request' => $expectedRequest] + $expectedWallets, $this->snapshot(10));
    }

    public function test_vendor_close_of_the_sellers_own_pending_request_returns_the_amount_to_the_wallet(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);
        $otherWallet = $this->wallet(self::OTHER_ID);

        $response = $this->vendorClose(self::OWNER_ID, requestId: 10);

        $response->assertRedirect();
        $this->assertContains('success', $this->toastTypes());
        $this->assertSame(
            ['request' => null, 'owner' => ['total_earning' => 1000.0, 'pending_withdraw' => 0.0], 'other' => $otherWallet],
            $this->snapshot(10)
        );
    }

    public function test_v3_update_of_the_sellers_own_pending_request_moves_the_difference_between_the_wallet_columns(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);
        $otherWallet = $this->wallet(self::OTHER_ID);

        $response = $this->v3Update(self::OWNER_TOKEN, requestId: 10, amount: 50);

        $response->assertStatus(200);
        $this->assertSame('Withdraw request update successfully!', $response->json());
        $this->assertSame(['total_earning' => 950.0, 'pending_withdraw' => 50.0], $this->wallet(self::OWNER_ID));
        $this->assertSame($otherWallet, $this->wallet(self::OTHER_ID));
        $this->assertSame(['seller_id' => self::OWNER_ID, 'amount' => 50.0, 'approved' => self::PENDING], $this->request(10));
    }

    public function test_vendor_update_of_the_sellers_own_pending_request_moves_the_difference_between_the_wallet_columns(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);
        $otherWallet = $this->wallet(self::OTHER_ID);

        $response = $this->vendorUpdate(self::OWNER_ID, requestId: 10, amount: 50);

        $response->assertRedirect();
        $this->assertContains('success', $this->toastTypes());
        $this->assertSame(['total_earning' => 950.0, 'pending_withdraw' => 50.0], $this->wallet(self::OWNER_ID));
        $this->assertSame($otherWallet, $this->wallet(self::OTHER_ID));
        $this->assertSame(['seller_id' => self::OWNER_ID, 'amount' => 50.0, 'approved' => self::PENDING], $this->request(10));
    }

    public function test_v3_close_of_the_sellers_own_pending_request_returns_the_amount_to_the_wallet(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);
        $otherWallet = $this->wallet(self::OTHER_ID);

        $response = $this->v3Close(self::OWNER_TOKEN, requestId: 10);

        $response->assertStatus(200);
        $this->assertSame('Withdraw request has been closed successfully!', $response->json());
        $this->assertSame(['total_earning' => 1000.0, 'pending_withdraw' => 0.0], $this->wallet(self::OWNER_ID));
        $this->assertSame($otherWallet, $this->wallet(self::OTHER_ID));
        $this->assertNull($this->request(10));
    }

    public function test_v2_close_of_the_sellers_own_pending_request_returns_the_amount_to_the_wallet(): void
    {
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);

        $response = $this->v2Close(self::OWNER_TOKEN, requestId: 10, amount: 200);

        $response->assertStatus(200);
        $this->assertSame(['total_earning' => 1000.0, 'pending_withdraw' => 0.0], $this->wallet(self::OWNER_ID));
        $this->assertNull($this->request(10));
    }

    /**
     * The stored amount of a request is already in the base currency and the posted amount is not trusted (the stage 1 hotfix of the security
     * set), so a close hands back exactly what the request holds, at any rate. Before it, the stored amount was converted again on the credit
     * (200 / 4 = 50) and pending dropped by the posted amount converted (40 / 4 = 10).
     */
    public function test_v2_close_returns_the_stored_amount_whatever_the_rate_and_the_posted_amount(): void
    {
        $this->useMultiCurrency(defaultRate: 4.0);
        $this->insertRequest(10, self::OWNER_ID, amount: 200, approved: self::PENDING);
        $this->setWallet(self::OWNER_ID, totalEarning: 800, pendingWithdraw: 200);

        $response = $this->v2Close(self::OWNER_TOKEN, requestId: 10, amount: 40);

        $response->assertStatus(200);
        $this->assertSame(['total_earning' => 1000.0, 'pending_withdraw' => 0.0], $this->wallet(self::OWNER_ID));
        $this->assertNull($this->request(10));
    }

    private function approveRequestRightAfterItIsRead(int $requestId): void
    {
        $this->changeRequestRightAfterItIsRead($requestId, ['approved' => self::APPROVED]);
    }

    /** @param array<string, int> $changes */
    private function changeRequestRightAfterItIsRead(int $requestId, array $changes): void
    {
        $hasChanged = false;
        DB::listen(static function (QueryExecuted $query) use (&$hasChanged, $requestId, $changes): void {
            if ($hasChanged || !str_starts_with(strtolower($query->sql), 'select') || !str_contains($query->sql, 'withdraw_requests')) {
                return;
            }
            $hasChanged = true;
            DB::table('withdraw_requests')->where('id', $requestId)->update($changes);
        });
    }

    private function v3Update(string $token, int $requestId, float $amount): TestResponse
    {
        return $this->withToken($token)->postJson('/api/v3/seller/balance-withdraw-update', [
            'withdraw_request_id' => $requestId, 'withdraw_method_id' => self::METHOD_ID, 'amount' => $amount, 'account' => 'SA00',
        ]);
    }

    private function v3Close(string $token, int $requestId): TestResponse
    {
        return $this->withToken($token)->deleteJson('/api/v3/seller/close-withdraw-request', ['id' => $requestId]);
    }

    private function v2Close(string $token, int $requestId, float $amount): TestResponse
    {
        return $this->withToken($token)->deleteJson('/api/v2/seller/close-withdraw-request', ['id' => $requestId, 'amount' => $amount]);
    }

    private function vendorUpdate(int $sellerId, int $requestId, float $amount): TestResponse
    {
        $this->actingAs(Seller::query()->findOrFail($sellerId), 'seller');

        return $this->from('/vendor/dashboard')->post(route('vendor.dashboard.withdraw-request-update'), [
            'withdraw_request_id' => $requestId, 'withdraw_method' => self::METHOD_ID, 'amount' => $amount, 'method_info' => ['account' => 'SA00'],
        ]);
    }

    private function vendorClose(int $sellerId, int $requestId): TestResponse
    {
        $this->actingAs(Seller::query()->findOrFail($sellerId), 'seller');

        return $this->from('/vendor/dashboard')->post(route('vendor.business-settings.withdraw.close', ['id' => $requestId]));
    }

    /** @return array{request: array<string, mixed>|null, owner: array<string, float>, other: array<string, float>} */
    private function snapshot(int $requestId): array
    {
        return ['request' => $this->request($requestId), 'owner' => $this->wallet(self::OWNER_ID), 'other' => $this->wallet(self::OTHER_ID)];
    }
}
