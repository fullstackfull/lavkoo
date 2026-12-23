<?php

namespace Tests\Feature\Wallet;

use App\Models\Seller;
use App\Services\Marketplace\VendorWithdrawalMethod;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSellerWithdrawSchema;
use Tests\Support\GrantsSellerMarkets;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * A withdrawal request may only name a withdrawal method the platform offers vendors (G-14, E-05).
 *
 * A withdrawal method is `is_active` -- an admin may switch one off -- and `vendor_status` -- an admin decides which of them vendors are
 * offered at all. Both listings of the seller app read that pair. Neither write path read either: the seller API looked the id up and
 * checked only that a row existed, and the vendor panel validated `withdraw_method` as `required` and nothing more. The request keeps the
 * named method's `method_name` and field set, and that is what an admin later approves and pays against.
 *
 * `VendorWithdrawalMethod` is the one reader now, and `OFFERED_TO_VENDORS` is the same rule as a filter, so a screen that lists and a path
 * that writes cannot disagree. Every test here drives the real route through the real seller authentication -- the v3 bearer token with its
 * payout permission, and the vendor panel's seller guard -- and every refusal asserts that neither the request nor the wallet moved.
 */
class AWithdrawalNamesAMethodVendorsAreOfferedTest extends TestCase
{
    use BuildsSellerWithdrawSchema;
    use GrantsSellerMarkets;
    use RestoresLanguageFiles;

    private const SELLER_ID = 1;

    private const TOKEN = 'seller-token-0123456789-0123456789-0123456789';

    private const OFFERED = 1;

    private const SWITCHED_OFF = 2;

    private const KEPT_FROM_VENDORS = 3;

    private const OF_KUWAIT = 4;

    private const PENDING = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        Http::preventStrayRequests();
        $this->buildSellerWithdrawSchema();
        $this->useSingleCurrency();

        $this->insertSeller(self::SELLER_ID, self::TOKEN);
        $this->insertWallet(self::SELLER_ID, totalEarning: 1000, pendingWithdraw: 0);
        $this->insertWithdrawalMethod(self::OFFERED, 'Bank');
        $this->insertWithdrawalMethod(self::SWITCHED_OFF, 'Retired bank', isActive: 0);
        $this->insertWithdrawalMethod(self::KEPT_FROM_VENDORS, 'Admin only', vendorStatus: 0);
    }

    protected function tearDown(): void
    {
        $this->dropTheMarketGrantTable();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_the_app_files_a_request_against_an_offered_method(): void
    {
        $response = $this->appFiles(method: self::OFFERED, amount: 200);

        $response->assertStatus(200);
        $this->assertSame(['seller_id' => self::SELLER_ID, 'amount' => 200.0, 'approved' => self::PENDING], $this->request(1));
        $this->assertSame(self::OFFERED, $this->methodOfRequest(1));
        $this->assertSame(['total_earning' => 800.0, 'pending_withdraw' => 200.0], $this->wallet(self::SELLER_ID));
    }

    public function test_the_panel_files_a_request_against_an_offered_method(): void
    {
        $response = $this->panelFiles(method: self::OFFERED, amount: 200);

        $response->assertRedirect();
        $this->assertContains('success', $this->toastTypes());
        $this->assertSame(self::OFFERED, $this->methodOfRequest(1));
        $this->assertSame(['total_earning' => 800.0, 'pending_withdraw' => 200.0], $this->wallet(self::SELLER_ID));
    }

    public function test_the_app_refuses_a_method_an_admin_switched_off(): void
    {
        $response = $this->appFiles(method: self::SWITCHED_OFF, amount: 200);

        $response->assertStatus(403);
        $this->assertNothingMoved();
    }

    public function test_the_panel_refuses_a_method_an_admin_switched_off(): void
    {
        $response = $this->panelFiles(method: self::SWITCHED_OFF, amount: 200);

        $response->assertRedirect();
        $this->assertContains('error', $this->toastTypes());
        $this->assertNotContains('success', $this->toastTypes());
        $this->assertNothingMoved();
    }

    public function test_the_app_refuses_a_method_vendors_are_not_offered(): void
    {
        $response = $this->appFiles(method: self::KEPT_FROM_VENDORS, amount: 200);

        $response->assertStatus(403);
        $this->assertNothingMoved();
    }

    /** The panel's own two withdraw screens read `is_active` alone, so this method was offered here and refused by the seller app. */
    public function test_the_panel_refuses_a_method_vendors_are_not_offered(): void
    {
        $response = $this->panelFiles(method: self::KEPT_FROM_VENDORS, amount: 200);

        $response->assertRedirect();
        $this->assertContains('error', $this->toastTypes());
        $this->assertNotContains('success', $this->toastTypes());
        $this->assertNothingMoved();
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function idsThatNameNoOfferedMethod(): array
    {
        return [
            'a method that does not exist' => [404],
            'zero' => [0],
            'a negative number' => [-1],
            'the switched-off one as a string' => ['2'],
            'a number with a leading zero' => ['01'],
            'a number with a trailing clause' => ['1 OR 1=1'],
            'a word' => ['bank'],
            'nothing at all' => [null],
        ];
    }

    #[DataProvider('idsThatNameNoOfferedMethod')]
    public function test_the_app_refuses_an_id_that_names_no_offered_method(mixed $methodId): void
    {
        $response = $this->appFiles(method: $methodId, amount: 200);

        $response->assertStatus(403);
        $this->assertNothingMoved();
    }

    /** Before the one reader, an id naming no row at all reached `getWithdrawRequestData()`'s `object` parameter and was a 500. */
    #[DataProvider('idsThatNameNoOfferedMethod')]
    public function test_the_panel_refuses_an_id_that_names_no_offered_method(mixed $methodId): void
    {
        $response = $this->panelFiles(method: $methodId, amount: 200);

        $response->assertRedirect();
        $this->assertTheVendorWasToldNo();
        $this->assertNothingMoved();
    }

    public function test_the_app_refuses_to_move_a_pending_request_onto_a_method_vendors_are_not_offered(): void
    {
        $this->insertRequest(10, self::SELLER_ID, amount: 200, approved: self::PENDING, methodId: self::OFFERED);
        $this->setWallet(self::SELLER_ID, totalEarning: 800, pendingWithdraw: 200);

        $response = $this->appChanges(requestId: 10, method: self::KEPT_FROM_VENDORS, amount: 50);

        $response->assertStatus(403);
        $this->assertSame(self::OFFERED, $this->methodOfRequest(10));
        $this->assertSame(['seller_id' => self::SELLER_ID, 'amount' => 200.0, 'approved' => self::PENDING], $this->request(10));
        $this->assertSame(['total_earning' => 800.0, 'pending_withdraw' => 200.0], $this->wallet(self::SELLER_ID));
    }

    public function test_the_panel_refuses_to_move_a_pending_request_onto_a_method_an_admin_switched_off(): void
    {
        $this->insertRequest(10, self::SELLER_ID, amount: 200, approved: self::PENDING, methodId: self::OFFERED);
        $this->setWallet(self::SELLER_ID, totalEarning: 800, pendingWithdraw: 200);

        $response = $this->panelChanges(requestId: 10, method: self::SWITCHED_OFF, amount: 50);

        $response->assertRedirect();
        $this->assertContains('error', $this->toastTypes());
        $this->assertSame(self::OFFERED, $this->methodOfRequest(10));
        $this->assertSame(['seller_id' => self::SELLER_ID, 'amount' => 200.0, 'approved' => self::PENDING], $this->request(10));
        $this->assertSame(['total_earning' => 800.0, 'pending_withdraw' => 200.0], $this->wallet(self::SELLER_ID));
    }

    /** The row names the method the platform resolved, not the characters the device sent, so two spellings cannot file two things. */
    public function test_the_request_names_the_resolved_method_whichever_way_its_id_was_written(): void
    {
        $response = $this->appFiles(method: (string) self::OFFERED, amount: 200);

        $response->assertStatus(200);
        $this->assertSame(self::OFFERED, $this->methodOfRequest(1));
    }

    /** One rule: what the app is offered is what a request may name, and nothing else is. */
    public function test_the_list_the_app_is_offered_is_the_list_a_request_may_name(): void
    {
        $listed = $this->withToken(self::TOKEN)->getJson('/api/v3/seller/withdraw-method-list');

        $listed->assertStatus(200);
        $this->assertSame([self::OFFERED], array_column($listed->json(), 'id'));

        $reader = app(VendorWithdrawalMethod::class);
        $this->assertNotNull($reader->offeredToVendors(self::OFFERED));
        $this->assertNull($reader->offeredToVendors(self::SWITCHED_OFF));
        $this->assertNull($reader->offeredToVendors(self::KEPT_FROM_VENDORS));
    }

    /** The panel's own lookup screen answers the same question, so it cannot show a method the write path will refuse. */
    public function test_the_panels_lookup_answers_only_a_method_a_request_may_name(): void
    {
        $this->actingAs(Seller::query()->findOrFail(self::SELLER_ID), 'seller');

        $offered = $this->getJson(route('vendor.dashboard.method-list', ['method_id' => self::OFFERED]));
        $keptFromVendors = $this->getJson(route('vendor.dashboard.method-list', ['method_id' => self::KEPT_FROM_VENDORS]));

        $this->assertSame(self::OFFERED, $offered->json('content.id'));
        $this->assertNull($keptFromVendors->json('content'));
    }

    /** A request already filed is untouched: what the platform owes a vendor does not lapse because an admin retired the method. */
    public function test_a_request_already_filed_against_a_retired_method_is_left_alone(): void
    {
        $this->insertRequest(10, self::SELLER_ID, amount: 200, approved: self::PENDING, methodId: self::SWITCHED_OFF);
        $this->setWallet(self::SELLER_ID, totalEarning: 800, pendingWithdraw: 200);

        $response = $this->appChanges(requestId: 10, method: self::OFFERED, amount: 50);

        $response->assertStatus(200);
        $this->assertSame(self::OFFERED, $this->methodOfRequest(10));
        $this->assertSame(['total_earning' => 950.0, 'pending_withdraw' => 50.0], $this->wallet(self::SELLER_ID));
    }

    /** Each company pays through its own bank, so a shop is offered the methods of the country that owes it, and a request may name no other (A1-10). */
    public function test_a_request_may_only_name_a_method_of_the_country_that_pays_the_shop(): void
    {
        $this->giveTheMethodsAMarket();
        $this->insertWithdrawalMethod(self::OF_KUWAIT, 'Kuwaiti bank');
        DB::table('withdrawal_methods')->where('id', self::OF_KUWAIT)->update(['storefront_country' => 'KW']);

        $this->appFiles(method: self::OF_KUWAIT, amount: 200)->assertStatus(403);
        $this->panelFiles(method: self::OF_KUWAIT, amount: 200);
        $this->assertNotContains('success', $this->toastTypes());
        $this->assertNothingMoved();

        $this->appFiles(method: self::OFFERED, amount: 200)->assertStatus(200);
        $this->assertSame(self::OFFERED, $this->methodOfRequest(1));
    }

    /** The other way round: a shop that sells in Kuwait alone is paid by the Kuwaiti company. */
    public function test_a_shop_of_another_country_is_paid_through_that_countrys_bank(): void
    {
        $this->giveTheMethodsAMarket();
        $this->insertWithdrawalMethod(self::OF_KUWAIT, 'Kuwaiti bank');
        DB::table('withdrawal_methods')->where('id', self::OF_KUWAIT)->update(['storefront_country' => 'KW']);
        $this->createTheMarketGrantTable();
        $this->grantMarket(self::SELLER_ID, 'KW');
        $this->switchMarketScopesOn();

        $listed = $this->withToken(self::TOKEN)->getJson('/api/v3/seller/withdraw-method-list')->assertStatus(200);
        $this->assertSame([self::OF_KUWAIT], array_column($listed->json(), 'id'));

        $this->appFiles(method: self::OFFERED, amount: 200)->assertStatus(403);
        $this->assertNothingMoved();

        $this->appFiles(method: self::OF_KUWAIT, amount: 200)->assertStatus(200);
        $this->assertSame(self::OF_KUWAIT, $this->methodOfRequest(1));
    }

    private function giveTheMethodsAMarket(): void
    {
        Schema::table('withdrawal_methods', static fn (Blueprint $table) => $table->char('storefront_country', 2)->nullable());
        $this->switchStorefrontsOn();
    }

    private function switchStorefrontsOn(): void
    {
        config(['gcc.storefronts.enabled' => true, 'gcc.storefronts.countries.KW.active' => true]);
    }

    private function appFiles(mixed $method, float $amount): TestResponse
    {
        return $this->withToken(self::TOKEN)->postJson('/api/v3/seller/balance-withdraw', [
            'withdraw_method_id' => $method, 'amount' => $amount, 'account' => 'SA00',
        ]);
    }

    private function appChanges(int $requestId, mixed $method, float $amount): TestResponse
    {
        return $this->withToken(self::TOKEN)->postJson('/api/v3/seller/balance-withdraw-update', [
            'withdraw_request_id' => $requestId, 'withdraw_method_id' => $method, 'amount' => $amount, 'account' => 'SA00',
        ]);
    }

    private function panelFiles(mixed $method, float $amount): TestResponse
    {
        $this->actingAs(Seller::query()->findOrFail(self::SELLER_ID), 'seller');

        return $this->from('/vendor/dashboard')->post(route('vendor.dashboard.withdraw-request'), [
            'withdraw_method' => $method, 'amount' => $amount, 'method_info' => ['account' => 'SA00'],
        ]);
    }

    private function panelChanges(int $requestId, mixed $method, float $amount): TestResponse
    {
        $this->actingAs(Seller::query()->findOrFail(self::SELLER_ID), 'seller');

        return $this->from('/vendor/dashboard')->post(route('vendor.dashboard.withdraw-request-update'), [
            'withdraw_request_id' => $requestId, 'withdraw_method' => $method, 'amount' => $amount, 'method_info' => ['account' => 'SA00'],
        ]);
    }

    private function methodOfRequest(int $id): ?int
    {
        $row = DB::table('withdraw_requests')->where('id', $id)->first();

        return $row === null ? null : (int) $row->withdrawal_method_id;
    }

    /**
     * The vendor is told no, by whichever of the two refusals the id reaches first: the form request refuses an absent
     * `withdraw_method` before the controller runs, and the controller's own refusal is a toast.
     */
    private function assertTheVendorWasToldNo(): void
    {
        $this->assertNotContains('success', $this->toastTypes());
        $validationErrors = session('errors');
        $this->assertTrue(
            in_array('error', $this->toastTypes(), true) || ($validationErrors !== null && $validationErrors->has('withdraw_method')),
            'the vendor is shown either the error toast or the form refusal'
        );
    }

    private function assertNothingMoved(): void
    {
        $this->assertNull($this->request(1));
        $this->assertSame(['total_earning' => 1000.0, 'pending_withdraw' => 0.0], $this->wallet(self::SELLER_ID));
    }
}
