<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Models\Seller;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsCouponOwnershipWorld;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The seller app's coupon routes (/api/v3/seller/coupon/*), called with a bearer token through the real middleware (seller_api_auth, seller_can).
 *
 * list: a search term broke the shop filter, because the orWhere conditions of the search were not grouped with it, so a vendor who typed any
 * word saw every other vendor's coupons and the platform's. The search is now one group inside the filter and is otherwise what it was: for the
 * vendor's own coupons every answer, several words included, is the old one.
 * update and status-update: a coupon addressed to every vendor (seller_id 0) was editable and switchable by any vendor, because the lookup took
 * seller_id 0 as "mine". The vendor panel never did (VendorPanelCouponOwnershipTest): on the eight kinds of coupon in the shared world the two
 * surfaces now decide alike, so a coupon the admin made is the admin's on both, even when it is addressed to this vendor alone. The ninth kind,
 * OWNHOUSE, is where they differ and always did: the panel edits it, the app refuses it.
 * delete: unchanged by the fixes and pinned here, REPOINTED included: that vendor-added coupon, addressed to every vendor by the admin, is still
 * deletable by any vendor. Tightening that is a decision for the owner, not an accident of a later change.
 * check-coupon: how often the customer has used the code, which is the one thing this route reads about the customer. It counted by `customer_id`
 * alone and counted order ROWS, so a stranger's guest order spent the customer's allowance and one checkout of several vendors spent several uses;
 * both are the one rule's business now (A2-10, I1-14), and the two cases at the end are what hold it.
 * store, update and check-coupon, for WHOM: while `gcc.seller.customers_served_only` is on, a coupon names everybody or a customer this shop may
 * serve, and a code is checked for nobody else (A2-10). The panel's form is in VendorPanelShowsOnlyTheShopsOwnCustomersTest.
 *
 * A staff member or an API key reaches these routes with the same shop id; only the owner's token is built here.
 */
class SellerAppCouponOwnershipTest extends TestCase
{
    use BuildsCouponOwnershipWorld;
    use BuildsFulfillmentSchema;
    use RestoresLanguageFiles;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildCouponOwnershipWorld();
        $this->withoutTheShellMiddleware();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function asVendor(string $token = self::VENDOR_TOKEN): static
    {
        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    private function listCoupons(?string $search = null): TestResponse
    {
        return $this->asVendor()->getJson('/api/v3/seller/coupon/list?' . http_build_query(data: ['limit' => 50, 'offset' => 1] + ($search === null ? [] : ['search' => $search])));
    }

    private function updateCoupon(string $code, string $token = self::VENDOR_TOKEN): TestResponse
    {
        return $this->asVendor($token)->putJson('/api/v3/seller/coupon/update/' . $this->couponId($code), $this->editOf($code));
    }

    private function switchCoupon(string $code, int $status, string $token = self::VENDOR_TOKEN): TestResponse
    {
        return $this->asVendor($token)->putJson('/api/v3/seller/coupon/status-update/' . $this->couponId($code), ['status' => $status]);
    }

    private function deleteCoupon(string $code): TestResponse
    {
        return $this->asVendor()->deleteJson('/api/v3/seller/coupon/delete/' . $this->couponId($code));
    }

    private function assertCouponNotFound(TestResponse $response): void
    {
        $response->assertStatus(403)->assertExactJson(['message' => translate('coupon_not_found')]);
    }

    /** @return array<string, array{string, list<string>}> */
    public static function searchesThatReachForOtherShops(): array
    {
        return [
            'another vendor\'s code' => ['THEIRS', []],
            'the platform\'s code' => ['PLATFORM', []],
            'a word every coupon has (its discount type)' => ['amount', self::LISTED_TO_THE_VENDOR],
            'a word only titles have' => ['offer', self::LISTED_TO_THE_VENDOR],
            'the vendor\'s own code' => ['MINE', ['MINE']],
            'two codes, one of them another vendor\'s' => ['MINE THEIRS', ['MINE']],
            'two codes, both of other shops' => ['THEIRS PLATFORM', []],
        ];
    }

    #[DataProvider('searchesThatReachForOtherShops')]
    public function test_a_search_term_never_widens_the_list_beyond_the_vendors_shop(string $search, array $expectedCodes): void
    {
        $response = $this->listCoupons(search: $search)->assertOk();

        $this->assertSame(expected: $expectedCodes, actual: $this->codesOf($response->json('coupons')));
        $this->assertSame(expected: count(value: $expectedCodes), actual: $response->json('total_size'));
    }

    /**
     * The conditions of each word are chained inside the group exactly as they were: a later word counts by its title only when the word before it
     * matched the discount type, so the order of the words matters. These pin that reading for the vendor's own coupons; the shop filter is what changed.
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function searchesOfSeveralWordsOverTheVendorsOwnCoupons(): array
    {
        return [
            'a word nothing matches, then a title word' => ['zzz offer', []],
            'a title word, then a word nothing matches' => ['offer zzz', self::LISTED_TO_THE_VENDOR],
            'a discount type, then the one title it narrows to' => ['amount special', ['ADMINFORME']],
        ];
    }

    #[DataProvider('searchesOfSeveralWordsOverTheVendorsOwnCoupons')]
    public function test_a_search_of_several_words_keeps_its_reading_for_the_vendors_own_coupons(string $search, array $expectedCodes): void
    {
        $response = $this->listCoupons(search: $search)->assertOk();

        $this->assertSame(expected: $expectedCodes, actual: $this->codesOf($response->json('coupons')));
        $this->assertSame(expected: count(value: $expectedCodes), actual: $response->json('total_size'));
    }

    public function test_the_list_without_a_search_term_shows_the_vendors_own_coupons_and_the_ones_made_for_every_vendor(): void
    {
        $response = $this->listCoupons()->assertOk();

        $this->assertSame(expected: self::LISTED_TO_THE_VENDOR, actual: $this->codesOf($response->json('coupons')));
        $this->assertSame(expected: count(value: self::LISTED_TO_THE_VENDOR), actual: $response->json('total_size'));
    }

    public function test_a_search_that_matches_the_vendors_own_coupons_keeps_the_answer_shape(): void
    {
        $this->listCoupons(search: 'MINE')->assertOk()
            ->assertJsonStructure(['total_size', 'limit', 'offset', 'coupons' => ['*' => ['id', 'code', 'title', 'seller_id', 'coupon_bearer', 'status', 'order_count']]])
            ->assertJsonPath('limit', '50')
            ->assertJsonPath('offset', '1')
            ->assertJsonPath('total_size', 1)
            ->assertJsonPath('coupons.0.code', 'MINE');
    }

    public function test_a_search_made_of_nothing_but_spaces_is_the_plain_list(): void
    {
        $this->assertSame(expected: self::LISTED_TO_THE_VENDOR, actual: $this->codesOf($this->listCoupons(search: '   ')->assertOk()->json('coupons')));
    }

    #[DataProvider('couponsTheAppMayNotChange')]
    public function test_a_coupon_that_is_not_the_vendors_own_is_not_edited(string $code): void
    {
        $before = $this->storedCoupons();

        $this->assertCouponNotFound($this->updateCoupon(code: $code));

        $this->assertSame(expected: $before, actual: $this->storedCoupons());
    }

    #[DataProvider('couponsTheAppMayNotChange')]
    public function test_a_coupon_that_is_not_the_vendors_own_is_not_switched(string $code): void
    {
        $before = $this->storedCoupons();

        $this->assertCouponNotFound($this->switchCoupon(code: $code, status: 0));

        $this->assertSame(expected: $before, actual: $this->storedCoupons());
    }

    #[DataProvider('couponsTheVendorMayNotDelete')]
    public function test_a_coupon_that_is_not_the_vendors_own_is_not_deleted(string $code): void
    {
        $before = $this->storedCoupons();

        $this->assertCouponNotFound($this->deleteCoupon(code: $code));

        $this->assertSame(expected: $before, actual: $this->storedCoupons());
    }

    public function test_the_refusal_is_the_answer_a_coupon_that_does_not_exist_gets(): void
    {
        $missing = $this->asVendor()->putJson('/api/v3/seller/coupon/update/' . self::MISSING_COUPON, $this->editOf('MISSING'));
        $missingSwitch = $this->asVendor()->putJson('/api/v3/seller/coupon/status-update/' . self::MISSING_COUPON, ['status' => 0]);

        $this->assertCouponNotFound($missing);
        $this->assertCouponNotFound($missingSwitch);
        foreach (self::NOT_THE_APPS_TO_CHANGE as $code) {
            $this->assertSame(expected: $missing->getContent(), actual: $this->updateCoupon(code: $code)->getContent(), message: "{$code}: edit");
            $this->assertSame(expected: $missingSwitch->getContent(), actual: $this->switchCoupon(code: $code, status: 0)->getContent(), message: "{$code}: switch");
        }
    }

    /**
     * The vendor panel is the reference: whatever it lets the vendor edit or switch, the app does, and nothing more. Each answer is read from a
     * real request of each surface for the same coupon, so a change of the panel's rule shows here as a difference between the two. This holds
     * for the eight kinds listed; OWNHOUSE is left out because the panel edits it and the app does not (both refuse to switch it), as before the fixes.
     */
    #[DataProvider('couponsBothSurfacesDecideAlike')]
    public function test_the_app_edits_and_switches_exactly_the_coupons_the_vendor_panel_does(string $code): void
    {
        $this->withoutMiddleware(MaintenanceModeMiddleware::class);
        $this->actingAs(Seller::findOrFail(self::VENDOR), 'seller');
        $couponId = $this->couponId($code);

        $this->post(route('vendor.coupon.update', ['id' => $couponId]), $this->editOf($code));
        $panelEdits = $this->toastTypes() === ['success'];
        $panelSwitches = $this->post(route('vendor.coupon.update-status', ['id' => $couponId, 'status' => 0]))->getStatusCode() === 200;
        $appEdits = $this->updateCoupon(code: $code)->getStatusCode() === 200;
        $appSwitches = $this->switchCoupon(code: $code, status: 0)->getStatusCode() === 200;

        $this->assertSame(expected: $code === 'MINE', actual: $panelEdits, message: "the panel's answer for {$code} is not the one this test is built on");
        $this->assertSame(expected: $panelEdits, actual: $appEdits, message: "{$code}: the app and the panel disagree on editing");
        $this->assertSame(expected: $panelSwitches, actual: $appSwitches, message: "{$code}: the app and the panel disagree on switching");
        $this->assertSame(expected: $panelEdits, actual: $panelSwitches, message: "{$code}: the panel edits and switches the same coupons");
    }

    public function test_the_vendor_still_edits_its_own_coupon_and_nothing_else_changes(): void
    {
        $before = $this->storedCoupons();

        $this->updateCoupon(code: 'MINE')->assertOk()->assertExactJson(['message' => translate('coupon_updated_successfully')]);

        $after = $this->storedCoupons();
        $this->assertSame(
            expected: [self::EDITED_TITLE, 7, 25.0, 90.0],
            actual: [$after['MINE']['title'], (int) $after['MINE']['limit'], (float) $after['MINE']['discount'], (float) $after['MINE']['min_purchase']],
        );
        $this->assertSame(expected: $this->withoutCode(coupons: $before, code: 'MINE'), actual: $this->withoutCode(coupons: $after, code: 'MINE'), message: 'an edit of one coupon touched another');
    }

    public function test_the_vendor_still_switches_its_own_coupon_off_and_on(): void
    {
        $before = $this->storedCoupons();

        $this->switchCoupon(code: 'MINE', status: 0)->assertOk()->assertExactJson(['message' => translate('coupon_status_updated')]);
        $this->assertSame(expected: 0, actual: (int) DB::table('coupons')->where('code', 'MINE')->value('status'));

        $this->switchCoupon(code: 'MINE', status: 1)->assertOk();
        $this->assertSame(expected: 1, actual: (int) DB::table('coupons')->where('code', 'MINE')->value('status'));
        $this->assertSame(expected: $this->withoutCode(coupons: $before, code: 'MINE'), actual: $this->withoutCode(coupons: $this->storedCoupons(), code: 'MINE'), message: 'a switch of one coupon touched another');
    }

    public function test_the_vendor_still_deletes_its_own_coupon_and_nothing_else(): void
    {
        $before = $this->storedCoupons();

        $this->deleteCoupon(code: 'MINE')->assertOk()->assertExactJson(['message' => translate('Coupon_deleted_successfully')]);

        $this->assertSame(expected: $this->withoutCode(coupons: $before, code: 'MINE'), actual: $this->storedCoupons());
    }

    public function test_a_coupon_a_vendor_added_and_the_admin_addressed_to_every_vendor_stays_deletable_as_before(): void
    {
        $before = $this->storedCoupons();

        $this->deleteCoupon(code: 'REPOINTED')->assertOk()->assertExactJson(['message' => translate('Coupon_deleted_successfully')]);

        $this->assertSame(expected: $this->withoutCode(coupons: $before, code: 'REPOINTED'), actual: $this->storedCoupons());
    }

    public function test_another_vendors_token_does_not_reach_the_coupon_either(): void
    {
        $before = $this->storedCoupons();

        $this->assertCouponNotFound($this->updateCoupon(code: 'MINE', token: self::OTHER_VENDOR_TOKEN));
        $this->assertCouponNotFound($this->switchCoupon(code: 'MINE', status: 0, token: self::OTHER_VENDOR_TOKEN));

        $this->assertSame(expected: $before, actual: $this->storedCoupons());
    }

    // ---- the usage count behind check-coupon ----------------------------------------------------------------------------------------
    //
    // `orders.customer_id` holds an id from `guest_users`' own auto-increment counter for a guest checkout, and that counter starts at 1
    // exactly as the customers' does, so the same integer names a registered customer and a guest. `is_guest` is the only column telling
    // them apart, and `customer_type` -- which this route used to filter on -- is written 'customer' for both.

    private function checkCoupon(string $code, int $customerId, float $orderAmount = 100.0): TestResponse
    {
        return $this->asVendor()->postJson('/api/v3/seller/coupon/check-coupon', ['code' => $code, 'user_id' => $customerId, 'order_amount' => $orderAmount]);
    }

    private function assertCouponInvalid(TestResponse $response): void
    {
        $response->assertStatus(202)->assertExactJson(['message' => translate('coupon_invalid')]);
    }

    /** An order as a checkout writes it: `customer_type` is 'customer' whether or not the buyer was one, and the orders of one checkout share a group. */
    private function anOrderCarrying(string $code, int $customerId, string $group, bool $isGuest = false): void
    {
        DB::table('orders')->insert([
            'id' => (int) DB::table('orders')->max('id') + 1, 'customer_id' => $customerId, 'is_guest' => $isGuest, 'customer_type' => 'customer',
            'coupon_code' => $code, 'order_group_id' => $group, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The world's coupons carry a limit of 100; a case about the limit needs one it can reach. */
    private function allowTheCoupon(string $code, int $uses): void
    {
        DB::table('coupons')->where('code', $code)->update(['limit' => $uses]);
    }

    public function test_a_guests_order_filed_under_the_customers_id_does_not_spend_the_customers_use_of_the_coupon(): void
    {
        $this->allowTheCoupon(code: 'MINE', uses: 1);
        $this->anOrderCarrying(code: 'MINE', customerId: 1, group: 'a-guests-checkout', isGuest: true);

        $this->checkCoupon(code: 'MINE', customerId: 1)->assertOk()->assertExactJson(['coupon_discount_amount' => 10]);

        // And the count still has its teeth: the customer's OWN order spends the one use.
        $this->anOrderCarrying(code: 'MINE', customerId: 1, group: 'the-customers-checkout');
        $this->assertCouponInvalid($this->checkCoupon(code: 'MINE', customerId: 1));
    }

    public function test_one_checkout_of_two_vendors_spends_one_of_the_customers_uses_and_not_two(): void
    {
        $this->allowTheCoupon(code: 'MINE', uses: 2);
        $this->anOrderCarrying(code: 'MINE', customerId: 1, group: 'one-checkout');
        $this->anOrderCarrying(code: 'MINE', customerId: 1, group: 'one-checkout');

        $this->checkCoupon(code: 'MINE', customerId: 1)->assertOk()->assertExactJson(['coupon_discount_amount' => 10]);

        $this->anOrderCarrying(code: 'MINE', customerId: 1, group: 'another-checkout');
        $this->assertCouponInvalid($this->checkCoupon(code: 'MINE', customerId: 1));
    }

    // ---- whom a coupon may name -----------------------------------------------------------------------------------------------------

    private const OWN_CUSTOMER = 1;

    private const STRANGER = 2;

    /** Customer 1 has an order of their own in this shop, and customer 2 in the other vendor's. */
    private function eachVendorHasServedOneCustomer(): void
    {
        DB::table('users')->insert(['id' => self::STRANGER, 'f_name' => 'Dana', 'l_name' => 'Khalil', 'phone' => '0500000001']);
        foreach ([self::OWN_CUSTOMER => self::VENDOR, self::STRANGER => self::OTHER_VENDOR] as $customer => $vendor) {
            DB::table('orders')->insert([
                'id' => $customer, 'customer_id' => $customer, 'is_guest' => 0, 'seller_is' => 'seller', 'seller_id' => $vendor,
            ]);
        }
    }

    private function onlyCustomersTheShopMayServe(): void
    {
        config()->set('gcc.seller.customers_served_only', true);
    }

    private function storeACouponFor(int $customer): TestResponse
    {
        $aCoupon = ['customer_id' => $customer, 'code' => 'FOR' . $customer] + $this->editOf('ANY');

        return $this->asVendor()->postJson('/api/v3/seller/coupon/store', $aCoupon);
    }

    private function editMineToName(int $customer): TestResponse
    {
        $edited = ['customer_id' => $customer] + $this->editOf('MINE');

        return $this->asVendor()->putJson('/api/v3/seller/coupon/update/' . $this->couponId('MINE'), $edited);
    }

    private function customerOf(string $code): ?int
    {
        return DB::table('coupons')->where('code', $code)->value('customer_id');
    }

    private function assertNoSuchCustomer(TestResponse $response): void
    {
        $response->assertStatus(403)->assertExactJson(['message' => translate('no_customer_found')]);
    }

    public function test_a_new_coupon_names_everybody_or_a_customer_of_the_shop(): void
    {
        $this->eachVendorHasServedOneCustomer();
        $this->onlyCustomersTheShopMayServe();

        foreach ([self::STRANGER, 999] as $notACustomerOfTheShop) {
            $this->assertNoSuchCustomer($this->storeACouponFor($notACustomerOfTheShop));
            $this->assertNull($this->customerOf('FOR' . $notACustomerOfTheShop));
        }
        foreach ([0, self::OWN_CUSTOMER] as $named) {
            $this->storeACouponFor($named)->assertOk();
            $this->assertSame($named, $this->customerOf('FOR' . $named));
        }
    }

    public function test_an_edited_coupon_takes_no_stranger_and_keeps_the_customer_it_names_already(): void
    {
        $this->eachVendorHasServedOneCustomer();
        $this->onlyCustomersTheShopMayServe();

        $this->assertNoSuchCustomer($this->editMineToName(self::STRANGER));
        $this->assertSame(0, $this->customerOf('MINE'));
        $this->editMineToName(self::OWN_CUSTOMER)->assertOk();
        $this->assertSame(self::OWN_CUSTOMER, $this->customerOf('MINE'));

        DB::table('coupons')->where('code', 'MINE')->update(['customer_id' => self::STRANGER]);
        $this->editMineToName(self::STRANGER)->assertOk();
        $this->assertSame(self::STRANGER, $this->customerOf('MINE'), 'a coupon that names somebody from before the switch may be saved again');
    }

    public function test_a_code_is_checked_for_the_walk_in_and_for_a_customer_of_the_shop_alone(): void
    {
        $this->eachVendorHasServedOneCustomer();
        $this->onlyCustomersTheShopMayServe();

        foreach ([0, self::OWN_CUSTOMER] as $atTheCounter) {
            $this->checkCoupon(code: 'MINE', customerId: $atTheCounter)->assertOk()->assertExactJson(['coupon_discount_amount' => 10]);
        }
        $this->assertCouponInvalid($this->checkCoupon(code: 'MINE', customerId: self::STRANGER));
    }

    public function test_with_the_switch_off_a_coupon_names_and_a_code_is_checked_for_whoever_is_posted(): void
    {
        $this->eachVendorHasServedOneCustomer();

        $this->storeACouponFor(self::STRANGER)->assertOk();
        $this->editMineToName(self::STRANGER)->assertOk();
        $this->assertSame([self::STRANGER, self::STRANGER], [$this->customerOf('FOR' . self::STRANGER), $this->customerOf('MINE')]);
        $this->checkCoupon(code: 'MINE', customerId: self::STRANGER)->assertOk();
    }

    // ---- the two routes axis-i:259 names as driven by nothing: the coupon a vendor creates, and the code it checks ----------------
    //
    // The row lists them among the limits of its evidence rather than the clauses of its criterion: "creating a coupon (panel add, app
    // store), the panel export and the app's check-coupon and customers routes have no test". The usage count behind check-coupon was
    // driven in round 15 -- the two cases above -- but no case ever held the OWNERSHIP bound of either route, which is what this
    // criterion is about. Both bounds are in the code already; what was missing was a case that fails if one is taken out.

    /**
     * @param array<string, mixed> $ownership
     * @return array<string, mixed> a complete, valid new coupon, with the owner fields a caller might try to set for itself
     */
    private function aNewCouponClaiming(array $ownership): array
    {
        return $this->editOf('BRANDNEW') + $ownership;
    }

    /**
     * The coupon a vendor creates is the vendor's own, and the request cannot say otherwise.
     *
     * `store` builds the row field by field and takes `seller_id` from `$request->seller`, the shop the bearer token resolved, so a
     * posted `seller_id` reaches nothing at all. This drives that: the body claims the OTHER vendor's id, the admin as the author and
     * the platform as the bearer, and the stored row carries this vendor, 'seller' and 'seller'.
     */
    public function test_the_coupon_a_vendor_creates_is_its_own_whatever_the_request_claims(): void
    {
        $response = $this->asVendor()->postJson('/api/v3/seller/coupon/store', $this->aNewCouponClaiming([
            'seller_id' => self::OTHER_VENDOR, 'added_by' => 'admin', 'coupon_bearer' => 'inhouse',
        ]));

        $response->assertOk()->assertExactJson(['message' => translate('coupon_added_successfully')]);

        $stored = DB::table('coupons')->where('code', 'BRANDNEW')->first();
        $this->assertNotNull($stored, 'the coupon was not stored at all, so this case would prove nothing about whose it is');
        $this->assertSame(expected: [self::VENDOR, 'seller', 'seller'],
            actual: [(int) $stored->seller_id, $stored->added_by, $stored->coupon_bearer]);
    }

    /** And the new coupon is in this vendor's own list and in no other vendor's, which is the same bound read back through the list. */
    public function test_the_coupon_a_vendor_creates_is_listed_to_it_and_to_no_other_vendor(): void
    {
        $this->asVendor()->postJson('/api/v3/seller/coupon/store', $this->aNewCouponClaiming([]))->assertOk();

        $this->assertSame(expected: ['ADMINFORME', 'ALLHOUSE', 'ALLVENDORS', 'BRANDNEW', 'MINE', 'OWNHOUSE', 'REPOINTED'],
            actual: $this->codesOf($this->listCoupons()->assertOk()->json('coupons')));

        $otherVendorsCodes = $this->codesOf($this->asVendor(self::OTHER_VENDOR_TOKEN)
            ->getJson('/api/v3/seller/coupon/list?' . http_build_query(data: ['limit' => 50, 'offset' => 1]))
            ->assertOk()->json('coupons'));
        $this->assertNotContains(needle: 'BRANDNEW', haystack: $otherVendorsCodes);
    }

    /**
     * check-coupon answers for a code this vendor may offer and refuses every other, with the body a code that does not exist gets.
     *
     * The lookup is by code alone -- bearer 'seller' and the dates, with no shop clause -- and the ownership question is asked
     * afterwards, of the row that came back: `seller_id == '0' || seller_id == $seller->id`. So the nine kinds of the shared world
     * divide three ways, and one table holds all of them: this vendor's own and the two addressed to every vendor answer; a coupon the
     * platform bears is not found at all, because the lookup asks for bearer 'seller'; and another vendor's, the platform's and the one
     * the admin took from a vendor are found and then refused. The platform's carries NULL in `seller_id`, and PHP 8 does not read
     * `null` as equal to the string '0', so it falls through the first half of that line rather than passing it.
     */
    public function test_check_coupon_answers_only_for_the_codes_this_vendor_may_offer(): void
    {
        $answers = [];

        foreach ([...self::DECIDED_ALIKE_BY_BOTH_SURFACES, 'OWNHOUSE', 'NOSUCHCODE'] as $code) {
            $answers[$code] = $this->checkCoupon(code: $code, customerId: 0)->status();
        }

        $this->assertSame(expected: [
            'MINE' => 200, 'THEIRS' => 202, 'PLATFORM' => 202, 'ALLVENDORS' => 200, 'ALLHOUSE' => 202,
            'ADMINFORME' => 200, 'REPOINTED' => 200, 'ORPHANED' => 202, 'OWNHOUSE' => 202, 'NOSUCHCODE' => 202,
        ], actual: $answers);

        // The refusal of another shop's code is word for word the refusal of a code nobody wrote, so the route tells a vendor nothing
        // about whether a code exists somewhere else on the platform.
        $this->assertCouponInvalid($this->checkCoupon(code: 'THEIRS', customerId: 0));
        $this->assertCouponInvalid($this->checkCoupon(code: 'PLATFORM', customerId: 0));
        $this->assertCouponInvalid($this->checkCoupon(code: 'NOSUCHCODE', customerId: 0));

        // And the discount a code it may offer answers with is the coupon's own figure, so the 200s above are real answers.
        $this->checkCoupon(code: 'MINE', customerId: 0)->assertOk()->assertExactJson(['coupon_discount_amount' => 10]);
    }
}
