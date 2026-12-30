<?php

namespace Tests\Feature\Notifications;

use App\Http\Middleware\EnsureSellerMayRegisterAPhone;
use App\Http\Middleware\SellerApiAuthMiddleware;
use App\Models\Order;
use App\Models\Seller;
use App\Models\SellerApiKey;
use App\Models\SellerDevice;
use App\Models\SellerInsight;
use App\Services\Marketplace\SellerPrincipal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every person of a shop is alerted on a phone of their own, and only of what their role and their markets let them read (K-17, sixth criterion).
 *
 * The phones are registered, and let go of, through the real routes of the seller API, with the push service faked at its HTTP boundary. Which of
 * them rings is read off the messages that would have left the server. While the setting is off nothing of this happens: that half is
 * {@see TheShopHasOnePhoneUntilTheSettingIsOnTest}.
 */
class EachPersonOfAShopHasTheirOwnPhoneTest extends ShopPhonesTestCase
{
    private const EVERYTHING_OF_THE_COUNTER = ['orders.view', 'orders.manage', 'products.view'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->giveEachPersonPhonesOfTheirOwn();
        $this->registerThePhone(self::OWNER, self::OWNERS_PHONE)->assertOk();
    }

    // ---- registering ----

    public function test_two_staff_phones_and_the_owners_ring_for_an_order_and_the_owners_is_not_replaced(): void
    {
        $this->registerThePhone($this->staffWhoMay(['orders.view'], 'packer')['session'], 'phone-of-the-packer')->assertOk();
        $this->registerThePhone($this->staffWhoMay(['orders.manage'], 'manager')['session'], 'phone-of-the-manager')->assertOk();

        $this->anOrderIsPlaced();

        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'phone-of-the-packer', 'phone-of-the-manager'], $this->whatRang());
        $this->assertSame(self::OWNERS_PHONE, DB::table('sellers')->where('id', self::SHOP)->value('cm_firebase_token'), 'a staff phone took the owner\'s place');
    }

    public function test_a_phone_is_kept_encrypted_beside_the_hash_that_finds_it_again(): void
    {
        $cashier = $this->staffWhoMay(['orders.view']);

        $this->registerThePhone($cashier['session'], 'phone-of-the-cashier', more: ['platform' => 'android'])->assertOk();
        $this->registerThePhone($cashier['session'], 'phone-of-the-cashier', more: ['platform' => 'android'])->assertOk();

        $row = DB::table('seller_devices')->where('staff_id', $cashier['id'])->sole();
        $this->assertSame([self::SHOP, SellerDevice::ANDROID, hash('sha256', 'phone-of-the-cashier')], [(int) $row->seller_id, $row->platform, $row->push_token_hash]);
        $this->assertStringNotContainsString('phone-of-the-cashier', $row->push_token);
        $this->assertNotNull($row->last_seen_at);
        $this->assertSame('phone-of-the-cashier', SellerDevice::where('staff_id', $cashier['id'])->sole()->pushToken());
    }

    /** The seller app says nothing about itself, and only the vendor panel registers a browser: whatever else is said is not taken for an answer. */
    public function test_a_phone_that_names_no_platform_of_a_phone_is_a_phone_all_the_same(): void
    {
        $cashier = $this->staffWhoMay(['orders.view']);

        foreach ([[], ['platform' => 'web'], ['platform' => ['android']]] as $more) {
            $this->registerThePhone($cashier['session'], 'phone-of-the-cashier', more: $more)->assertOk();
            $this->assertNull(DB::table('seller_devices')->where('staff_id', $cashier['id'])->sole()->platform);
        }
    }

    public function test_a_key_issued_to_an_integration_has_no_phone_to_register(): void
    {
        $key = 'sk_seller_abcdef-the-key-of-an-integration';
        DB::table('seller_api_keys')->insert([
            'seller_id' => self::SHOP, 'name' => 'ERP', 'prefix' => 'abcdef', 'token_hash' => bcrypt($key), 'scopes' => json_encode(['orders.view']),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->inTheSellerApp($key, 'POST', 'orders/list', ['limit' => 1, 'offset' => 1])->assertOk();

        $this->registerThePhone($key, 'phone-of-nobody')->assertForbidden();

        $this->assertSame(1, DB::table('seller_devices')->count());
        $this->assertSame(403, $this->theGateAnswersAKey()->getStatusCode(), 'the gate of the route refuses a key by itself, whatever the authentication lets by');
    }

    private function theGateAnswersAKey(): Response
    {
        $request = Request::create('/api/v3/seller/cm-firebase-token', 'PUT');
        $request->attributes->set(SellerApiAuthMiddleware::PRINCIPAL, SellerPrincipal::integration(Seller::findOrFail(self::SHOP), new SellerApiKey(), ['orders.view']));

        return app(EnsureSellerMayRegisterAPhone::class)->handle($request, static fn (): Response => new Response());
    }

    public function test_a_person_may_hold_more_than_one_phone(): void
    {
        $this->registerThePhone(self::OWNER, 'second-phone-of-the-owner')->assertOk();

        $this->anOrderIsPlaced();

        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'second-phone-of-the-owner'], $this->whatRang());
    }

    /** An owner who has not opened the app since the setting was turned on has no row yet, and is still told on the phone the shop's row names. */
    public function test_an_owner_whose_phone_only_the_shops_row_names_is_still_told(): void
    {
        DB::table('seller_devices')->delete();

        $this->anOrderIsPlaced();

        $this->assertSame([self::OWNERS_PHONE], $this->whatRang());
    }

    // ---- one phone rings once ----

    public function test_a_phone_handed_from_one_person_to_another_rings_once_for_the_new_person(): void
    {
        $packer = $this->staffWhoMay(['orders.view'], 'packer');
        $accountant = $this->staffWhoMay(['finance.view'], 'accountant');
        $this->registerThePhone($packer['session'], 'shared-phone')->assertOk();

        $this->registerThePhone($accountant['session'], 'shared-phone')->assertOk();

        $this->anOrderIsPlaced();
        $this->assertSame([self::OWNERS_PHONE], $this->whatRang(), 'the phone still rings for the person who handed it on');
        $this->aWithdrawalIsDecided();
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'shared-phone'], $this->whatRang());
        $this->assertSame([$accountant['id']], DB::table('seller_devices')->whereNotNull('staff_id')->pluck('staff_id')->map(intval(...))->all());
    }

    /** The shop's row is never emptied, so it goes on naming a phone the owner gave to somebody: what the phone's own row says is what counts. */
    public function test_the_owners_phone_handed_to_a_staff_member_rings_once_and_only_for_what_they_may_read(): void
    {
        $cashier = $this->staffWhoMay(['orders.view']);
        $this->registerThePhone($cashier['session'], self::OWNERS_PHONE)->assertOk();

        $this->anOrderIsPlaced();
        $this->assertSame([self::OWNERS_PHONE], $this->whatRang());
        $this->aWithdrawalIsDecided();

        $this->assertSame([], $this->whatRang(), 'a phone the owner gave away was told of a payout');
        $this->assertSame(self::OWNERS_PHONE, DB::table('sellers')->where('id', self::SHOP)->value('cm_firebase_token'));
    }

    public function test_a_phone_that_signs_in_at_another_shop_rings_for_that_shop_alone(): void
    {
        $this->registerThePhone(self::ANOTHER_OWNER, self::OWNERS_PHONE)->assertOk();

        $this->anOrderIsPlaced();
        $this->assertSame([], $this->whatRang());
        $this->anOrderIsPlaced(orderId: self::KW_ORDER, sellerId: self::ANOTHER_SHOP);

        $this->assertSame([self::OWNERS_PHONE], $this->whatRang());
    }

    // ---- asked at the moment of sending ----

    public function test_a_cashier_who_may_not_read_finance_hears_nothing_about_a_payout(): void
    {
        $this->registerThePhone($this->staffWhoMay(self::EVERYTHING_OF_THE_COUNTER)['session'], 'phone-of-the-cashier');
        $this->registerThePhone($this->staffWhoMay(['finance.view'], 'accountant')['session'], 'phone-of-the-accountant');

        $this->aWithdrawalIsDecided();

        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'phone-of-the-accountant'], $this->whatRang());
    }

    public function test_a_staff_member_of_the_saudi_market_hears_nothing_of_a_kuwaiti_order(): void
    {
        $this->useMarketGrants();
        $saudi = $this->staffWhoMay(['orders.view'], 'saudi');
        $kuwaiti = $this->staffWhoMay(['orders.view'], 'kuwaiti');
        $this->grantTheMarket('SA', staffId: $saudi['id']);
        $this->grantTheMarket('KW', staffId: $kuwaiti['id']);
        $this->registerThePhone($saudi['session'], 'phone-of-the-saudi')->assertOk();
        $this->registerThePhone($kuwaiti['session'], 'phone-of-the-kuwaiti')->assertOk();

        $this->anOrderIsPlaced(country: 'KW', orderId: self::KW_ORDER);
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'phone-of-the-kuwaiti'], $this->whatRang());

        $this->anOrderIsPlaced(country: 'SA', orderId: self::SA_ORDER);
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'phone-of-the-saudi'], $this->whatRang());
    }

    public function test_an_order_that_records_no_market_is_the_default_markets(): void
    {
        $this->useMarketGrants();
        foreach (['SA' => 'saudi', 'KW' => 'kuwaiti'] as $country => $name) {
            $person = $this->staffWhoMay(['orders.view'], $name);
            $this->grantTheMarket($country, staffId: $person['id']);
            $this->registerThePhone($person['session'], 'phone-of-the-' . $name);
        }
        $this->insertOrder(self::SA_ORDER, ['seller_id' => self::SHOP, 'seller_is' => 'seller']);

        $this->theShopIsToldOfTheOrder(Order::findOrFail(self::SA_ORDER));

        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'phone-of-the-saudi'], $this->whatRang());
    }

    /** The role that counts is the one the grant names for the market the order was sold in, not the one the member holds elsewhere. */
    public function test_a_role_that_holds_in_one_market_opens_no_other(): void
    {
        $this->useMarketGrants();
        $member = $this->staffWhoMay(['products.view'], 'gulf');
        $this->grantTheMarket('SA', staffId: $member['id']);
        $this->grantTheMarket('KW', staffId: $member['id'], roleId: $this->insertARole(['orders.view']));
        $this->registerThePhone($member['session'], 'phone-of-the-member')->assertOk();

        $this->anOrderIsPlaced(country: 'SA', orderId: self::SA_ORDER);
        $this->assertSame([self::OWNERS_PHONE], $this->whatRang());
        $this->anOrderIsPlaced(country: 'KW', orderId: self::KW_ORDER);
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'phone-of-the-member'], $this->whatRang());

        // A conversation names no market, so it is told to whoever may read orders in every market they hold.
        $this->aCustomerWrites();
        $this->assertSame([self::OWNERS_PHONE], $this->whatRang());
    }

    public function test_a_market_the_shop_does_not_hold_rings_nobody_of_it(): void
    {
        $this->useMarketGrants();
        $this->grantTheMarket('SA');

        $this->anOrderIsPlaced(country: 'KW', orderId: self::KW_ORDER);
        $this->assertSame([], $this->whatRang());
        $this->aCustomerWrites();
        $this->assertSame([self::OWNERS_PHONE], $this->whatRang(), 'what is about the shop as a whole is still its owner\'s to hear');
    }

    /** @return array<string, array{array<string, array<string, mixed>>}> what changes about a member, a role or the shop after the phone was registered */
    public static function whatSilencesAPhoneThatWasRegistered(): array
    {
        return [
            'the role no longer reads orders' => [['seller_roles' => ['permissions' => '["products.view"]']]],
            'the role was switched off' => [['seller_roles' => ['status' => 'inactive']]],
            'the member was switched off' => [['seller_staff' => ['status' => 'inactive']]],
            'the member has no session in the app' => [['seller_staff' => ['auth_token' => null]]],
        ];
    }

    /** @param array<string, array<string, mixed>> $changes */
    #[DataProvider('whatSilencesAPhoneThatWasRegistered')]
    public function test_a_person_is_asked_as_the_push_is_sent_and_not_when_the_phone_was_registered(array $changes): void
    {
        $this->registerThePhone($this->staffWhoMay(['orders.view'])['session'], 'phone-of-the-cashier')->assertOk();
        $this->anOrderIsPlaced(orderId: self::KW_ORDER);
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'phone-of-the-cashier'], $this->whatRang());

        foreach ($changes as $table => $change) {
            DB::table($table)->update($change);
        }
        $this->anOrderIsPlaced();

        $this->assertSame([self::OWNERS_PHONE], $this->whatRang());
    }

    public function test_a_shop_that_is_no_longer_approved_rings_nobody(): void
    {
        $this->registerThePhone($this->staffWhoMay(['orders.view'])['session'], 'phone-of-the-cashier')->assertOk();
        DB::table('sellers')->where('id', self::SHOP)->update(['status' => 'suspended']);

        $this->anOrderIsPlaced();

        $this->assertSame([], $this->whatRang());
    }

    // ---- every sender asks the same reader ----

    public function test_every_kind_of_news_reaches_the_people_who_may_read_it_and_nobody_else(): void
    {
        foreach (['orders.view', 'orders.manage', 'products.view', 'finance.view'] as $permission) {
            $this->registerThePhone($this->staffWhoMay([$permission], $permission)['session'], $permission)->assertOk();
        }
        $this->insertTheShopsProduct(requestStatus: 0);

        $order = $this->anOrderIsPlaced();
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'orders.view', 'orders.manage'], $this->whatRang(), 'a new order');
        $this->aRefundIsPaid($order);
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'orders.manage'], $this->whatRang(), 'a refund');
        $this->aCustomerWrites();
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'orders.view', 'orders.manage'], $this->whatRang(), 'a message of a customer');
        $this->theProductIsApproved();
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'products.view'], $this->whatRang(), 'an answer about a product');
        $this->aCustomerAsksForTheProductBack();
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'products.view'], $this->whatRang(), 'a restock request');
        $this->aWithdrawalIsDecided();
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'finance.view'], $this->whatRang(), 'a payout');
        $this->theShopsAreAddressed();
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'orders.view', 'products.view', 'finance.view'], $this->whatRang(), 'an announcement');
        $this->thePlatformNotices(type: 'LATE_ORDERS', category: SellerInsight::CATEGORY_ORDERS);
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'orders.view', 'orders.manage'], $this->whatRang(), 'late orders');
        $this->thePlatformNotices(type: 'LOW_STOCK', category: SellerInsight::CATEGORY_INVENTORY);
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'products.view'], $this->whatRang(), 'stock that runs out');
        $this->thePlatformNotices(type: 'SOMETHING_NEW', category: 'a_category_nobody_filed');
        $this->assertSame([self::OWNERS_PHONE], $this->whatRang(), 'what names no subject is the owner\'s alone');
    }

    public function test_a_product_and_a_notice_about_one_are_told_in_the_market_the_product_is_sold_in(): void
    {
        $this->useMarketGrants();
        foreach (['SA' => 'saudi', 'KW' => 'kuwaiti'] as $country => $name) {
            $person = $this->staffWhoMay(['products.view', 'orders.view'], $name);
            $this->grantTheMarket($country, staffId: $person['id']);
            $this->registerThePhone($person['session'], $name)->assertOk();
        }
        $this->insertTheShopsProduct(country: 'KW', requestStatus: 0);

        $this->theProductIsApproved();
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'kuwaiti'], $this->whatRang());
        $this->aCustomerAsksForTheProductBack(country: 'KW');
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'kuwaiti'], $this->whatRang());
        $this->thePlatformNotices(type: 'LOW_STOCK', category: SellerInsight::CATEGORY_INVENTORY, entityType: 'product', entityId: self::PRODUCT);
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'kuwaiti'], $this->whatRang());
        $notice = collect($this->pushesSent())->last()['message']['data'];
        $this->assertSame(['seller_operations', 'LOW_STOCK'], [$notice['type'], $notice['message_key']]);

        $this->sellOrderIn(country: 'SA', orderId: self::SA_ORDER, orderColumns: ['seller_id' => self::SHOP, 'seller_is' => 'seller']);
        $this->switchStorefrontsOn(withTheirOwnCurrency: false);
        $this->thePlatformNotices(type: 'LATE_ORDERS', category: SellerInsight::CATEGORY_ORDERS, entityType: 'order', entityId: self::SA_ORDER);
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'saudi'], $this->whatRang());
        $this->theShopsAreAddressed(markets: ['KW']);
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'kuwaiti'], $this->whatRang());
    }

    public function test_each_phone_gets_one_message_in_the_language_of_its_person(): void
    {
        $packer = $this->staffWhoMay(['orders.view'], 'packer');
        $this->registerThePhone($packer['session'], 'phone-of-the-packer', language: 'sa')->assertOk();

        $this->anOrderIsPlaced();
        $said = array_column($this->whatWasSaid(), null, 'phone');
        $this->assertCount(2, $said);
        $this->assertSame([self::TITLE_IN_ENGLISH, sprintf(self::NEW_ORDER_IN_ENGLISH, self::SA_ORDER)], [$said[self::OWNERS_PHONE]['title'], $said[self::OWNERS_PHONE]['body']]);
        $this->assertSame([self::TITLE_IN_ARABIC, sprintf(self::NEW_ORDER_IN_ARABIC, self::SA_ORDER)], [$said['phone-of-the-packer']['title'], $said['phone-of-the-packer']['body']]);

        // Changing it is for that person alone: the shop's row holds the language its owner reads.
        $this->inTheSellerApp($packer['session'], 'PUT', 'language-change', ['current_language' => 'en'], language: 'sa')->assertOk();
        $this->inTheSellerApp(self::OWNER, 'PUT', 'language-change', ['current_language' => 'sa'])->assertOk();
        $this->anOrderIsPlaced(orderId: self::KW_ORDER);

        $titles = array_column($this->whatWasSaid(), 'title', 'phone');
        ksort($titles);
        $this->assertSame([self::OWNERS_PHONE => self::TITLE_IN_ARABIC, 'phone-of-the-packer' => self::TITLE_IN_ENGLISH], $titles);
    }

    /** @return array<string, array{mixed}> */
    public static function languagesTheStoreHasNoTextsIn(): array
    {
        return ['one it does not know' => ['xx'], 'none' => [null], 'a list' => [['sa']], 'a sentence' => [str_repeat('a', 300)]];
    }

    #[DataProvider('languagesTheStoreHasNoTextsIn')]
    public function test_a_language_the_store_has_no_texts_in_leaves_the_person_with_the_one_they_were_answered_in(mixed $language): void
    {
        $packer = $this->staffWhoMay(['orders.view'], 'packer');
        $this->registerThePhone($packer['session'], 'phone-of-the-packer')->assertOk();

        $this->inTheSellerApp($packer['session'], 'PUT', 'language-change', ['current_language' => $language], language: 'sa')->assertOk();

        $this->assertSame('sa', DB::table('seller_devices')->where('staff_id', $packer['id'])->value('language'));
    }

    // ---- letting go ----

    public function test_signing_out_silences_one_phone_and_no_other(): void
    {
        $packer = $this->staffWhoMay(['orders.view'], 'packer');
        $this->registerThePhone($packer['session'], 'phone-of-the-packer')->assertOk();
        $this->registerThePhone($this->staffWhoMay(['orders.view'], 'manager')['session'], 'phone-of-the-manager')->assertOk();

        $this->inTheSellerApp($packer['session'], 'POST', 'auth/logout')->assertOk();

        $this->assertSame(0, DB::table('seller_devices')->where('staff_id', $packer['id'])->count());
        $this->anOrderIsPlaced();
        $this->assertEqualsCanonicalizing([self::OWNERS_PHONE, 'phone-of-the-manager'], $this->whatRang());
    }

    public function test_an_owner_who_signs_out_is_silent_until_they_sign_in_again_and_the_shops_row_is_not_emptied(): void
    {
        $this->inTheSellerApp(self::OWNER, 'POST', 'auth/logout')->assertOk();
        // Signed in again on another phone: the first one stays silent although the shop's row still names it.
        DB::table('sellers')->where('id', self::SHOP)->update(['auth_token' => self::OWNER]);

        $this->assertSame(self::OWNERS_PHONE, DB::table('sellers')->where('id', self::SHOP)->value('cm_firebase_token'));
        $this->assertNull(DB::table('seller_devices')->sole()->push_token, 'the token of a phone nobody holds was kept');
        $this->anOrderIsPlaced();
        $this->assertSame([], $this->whatRang());

        $this->registerThePhone(self::OWNER, self::OWNERS_PHONE)->assertOk();
        $this->anOrderIsPlaced(orderId: self::KW_ORDER);
        $this->assertSame([self::OWNERS_PHONE], $this->whatRang());
    }

    /** @return array<string, array{string, string, array<string, mixed>}> */
    public static function howTheOwnerEndsAMembersPhones(): array
    {
        return [
            'signing them out' => ['POST', 'seller-center/security/staff/%d/sign-out', []],
            'switching them off' => ['PUT', 'seller-center/security/staff/%d', ['status' => 'inactive']],
            'giving them a new password' => ['PUT', 'seller-center/security/staff/%d', ['password' => 'Another-Pass-1!']],
            'removing them' => ['DELETE', 'seller-center/security/staff/%d', []],
        ];
    }

    /** @param array<string, mixed> $more */
    #[DataProvider('howTheOwnerEndsAMembersPhones')]
    public function test_a_member_the_owner_puts_out_has_no_phone_left(string $method, string $uri, array $more): void
    {
        $packer = $this->staffWhoMay(['orders.view'], 'packer');
        $this->registerThePhone($packer['session'], 'phone-of-the-packer')->assertOk();
        $role = DB::table('seller_staff')->where('id', $packer['id'])->value('seller_role_id');
        $member = $method === 'PUT' ? $more + ['name' => 'packer', 'email' => 'packer1@example.test', 'seller_role_id' => $role, 'status' => 'active'] : $more;

        $this->inTheSellerApp(self::OWNER, $method, sprintf($uri, $packer['id']), $member)->assertSuccessful();

        $this->assertSame([null], DB::table('seller_devices')->pluck('staff_id')->all(), 'the phone of a member who was put out was kept');
        $this->anOrderIsPlaced();
        $this->assertSame([self::OWNERS_PHONE], $this->whatRang());
    }

    /** Only a change of what a member may do about signing in ends their phones: a new name does not. */
    public function test_a_member_whose_name_is_corrected_keeps_their_phone(): void
    {
        $packer = $this->staffWhoMay(['orders.view'], 'packer');
        $this->registerThePhone($packer['session'], 'phone-of-the-packer')->assertOk();

        $this->inTheSellerApp(self::OWNER, 'PUT', 'seller-center/security/staff/' . $packer['id'], [
            'name' => 'Packer', 'email' => 'packer1@example.test', 'status' => 'active', 'seller_role_id' => DB::table('seller_staff')->value('seller_role_id'),
        ])->assertSuccessful();

        $this->assertSame(1, DB::table('seller_devices')->where('staff_id', $packer['id'])->count());
    }

    public function test_an_owner_who_changes_the_password_has_no_phone_left_until_the_app_is_opened_again(): void
    {
        $this->registerThePhone($this->staffWhoMay(['orders.view'], 'packer')['session'], 'phone-of-the-packer')->assertOk();

        DB::table('sellers')->where('id', self::SHOP)->update(['password' => bcrypt('The-present-one-1!')]);
        $this->inTheSellerApp(self::OWNER, 'PUT', 'seller-update', ['f_name' => 'Owner', 'l_name' => 'One', 'phone' => '0550000001', 'password' => 'Another-Pass-1!', 'current_password' => 'The-present-one-1!'])->assertOk();

        DB::table('sellers')->where('id', self::SHOP)->update(['auth_token' => self::OWNER]);
        $this->anOrderIsPlaced();
        $this->assertSame(['phone-of-the-packer'], $this->whatRang());
    }

    public function test_a_shop_that_closes_keeps_nobodys_phone(): void
    {
        $this->registerThePhone($this->staffWhoMay(['orders.view'], 'packer')['session'], 'phone-of-the-packer')->assertOk();
        $this->registerThePhone(self::ANOTHER_OWNER, 'phone-of-the-other-shop')->assertOk();

        $this->inTheSellerApp(self::OWNER, 'GET', 'account-delete')->assertOk();

        $this->assertNotNull(DB::table('sellers')->where('id', self::SHOP)->value('deleted_at'));
        $this->assertSame([self::ANOTHER_SHOP], DB::table('seller_devices')->pluck('seller_id')->map(intval(...))->all());
    }

    // ---- a token whose app is gone ----

    public function test_a_phone_firebase_says_is_gone_is_let_go_of_and_the_others_still_ring(): void
    {
        $this->registerThePhone($this->staffWhoMay(['orders.view'], 'packer')['session'], 'phone-of-the-packer')->assertOk();
        $this->thePushServiceRefuses(phone: 'phone-of-the-packer', status: 404, code: 'UNREGISTERED');

        $this->anOrderIsPlaced();
        $this->whatRang();

        $this->assertSame([null], DB::table('seller_devices')->pluck('staff_id')->all());
        $this->anOrderIsPlaced(orderId: self::KW_ORDER);
        $this->assertSame([self::OWNERS_PHONE], $this->whatRang());
    }

    public function test_a_dead_phone_only_the_shops_row_names_is_not_rung_again(): void
    {
        DB::table('seller_devices')->delete();
        $this->thePushServiceRefuses(phone: self::OWNERS_PHONE, status: 404, code: 'UNREGISTERED');

        $this->anOrderIsPlaced();
        $this->assertContains(self::OWNERS_PHONE, $this->whatRang());
        $this->anOrderIsPlaced(orderId: self::KW_ORDER);

        $this->assertSame([], $this->whatRang());
        $this->assertSame(self::OWNERS_PHONE, DB::table('sellers')->where('id', self::SHOP)->value('cm_firebase_token'));
    }

    /** @return array<string, array{int, string}> */
    public static function refusalsThatAreNotAboutThePhone(): array
    {
        return ['a message it could not read' => [400, 'INVALID_ARGUMENT'], 'a sender it does not know' => [403, 'SENDER_ID_MISMATCH'], 'a project it cannot find' => [404, 'NOT_FOUND']];
    }

    #[DataProvider('refusalsThatAreNotAboutThePhone')]
    public function test_a_refusal_that_is_not_about_the_phone_ends_no_phone(int $status, string $code): void
    {
        $this->thePushServiceRefuses(phone: self::OWNERS_PHONE, status: $status, code: $code);

        $this->anOrderIsPlaced();

        $this->assertNotNull(DB::table('seller_devices')->sole()->push_token);
    }

    // ---- a push token is personal ----

    public function test_a_push_token_is_in_no_answer_no_log_and_no_line_of_the_trail(): void
    {
        $logged = '';
        Log::listen(static function ($line) use (&$logged): void {
            $logged .= $line->message . json_encode($line->context);
        });
        $packer = $this->staffWhoMay(['orders.view'], 'packer');

        $answers = $this->registerThePhone($packer['session'], 'phone-of-the-packer')->getContent();
        foreach (['staff', 'access', 'audit'] as $page) {
            $answers .= $this->inTheSellerApp(self::OWNER, 'GET', 'seller-center/security/' . $page)->assertOk()->getContent();
        }
        $answers .= $this->inTheSellerApp($packer['session'], 'GET', 'seller-info')->getContent();
        $this->thePushServiceRefuses(phone: 'phone-of-the-packer', status: 404, code: 'UNREGISTERED');
        $this->anOrderIsPlaced();
        $answers .= $this->inTheSellerApp(self::OWNER, 'DELETE', 'seller-center/security/staff/' . $packer['id'])->assertSuccessful()->getContent();
        $trail = json_encode(DB::table('audit_logs')->get());

        $this->assertStringContainsString('seller.staff_removed', $trail, 'the trail was not written, so nothing was proved about it');
        foreach (['phone-of-the-packer', hash('sha256', 'phone-of-the-packer'), self::OWNERS_PHONE] as $token) {
            $this->assertStringNotContainsString($token, $answers);
            $this->assertStringNotContainsString($token, $logged);
            $this->assertStringNotContainsString($token, $trail);
        }
        $this->assertStringNotContainsString(self::OWNERS_PHONE, SellerDevice::where('seller_id', self::SHOP)->get()->toJson());
    }

    // ---- the setting, turned off again ----

    public function test_turning_the_setting_off_again_rings_the_owners_one_phone(): void
    {
        $packer = $this->staffWhoMay(['orders.view'], 'packer');
        $this->registerThePhone($packer['session'], 'phone-of-the-packer')->assertOk();
        $this->registerThePhone(self::OWNER, 'newest-phone-of-the-owner')->assertOk();

        config(['gcc.seller.staff_phones' => false]);

        $this->anOrderIsPlaced();
        $this->assertSame(['newest-phone-of-the-owner'], $this->whatRang());
        $this->registerThePhone($packer['session'], 'phone-of-the-packer')->assertForbidden();
    }

    // ---- the table ----

    public function test_the_migration_runs_twice_and_refuses_to_throw_registered_phones_away(): void
    {
        $migration = require database_path(self::DEVICES_MIGRATION);
        $migration->up();
        $this->assertSame(1, DB::table('seller_devices')->count(), 'a second run emptied the table');

        try {
            $migration->down();
            $this->fail('the phones people registered were dropped');
        } catch (RuntimeException) {
            $this->assertTrue(Schema::hasTable('seller_devices'));
        }

        DB::table('seller_devices')->delete();
        $migration->down();
        $this->assertFalse(Schema::hasTable('seller_devices'));
    }
}
