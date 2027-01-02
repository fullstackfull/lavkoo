<?php

namespace Tests\Feature\Fulfillment\Decision;

use App\Models\Profile\ProfileLink;
use App\Models\Profile\ProfileSettingSheet;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Models\User;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Fulfillment\Decision\Contracts\DecidesWhoShips;
use App\Services\Fulfillment\Decision\Data\ParcelAsked;
use App\Services\Fulfillment\Decision\Data\WhoShips;
use App\Services\Profiles\Credit\OpenedLink;
use App\Services\Profiles\ProfileSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontCouponWorld;
use Tests\Support\BuildsStorefrontMoneyWorld;
use Tests\Support\DrivesTheWebsitesPaymentPage;
use Tests\Support\Fulfillment\AsksWhoShips;
use Tests\Support\Fulfillment\OpensCarrierAccounts;
use Tests\Support\KeepsOrderDebugLogClean;

/** What a rule is asked about a basket before the customer pays is what it is asked about the order a moment later, through the door of the app. */
class TheBasketIsAskedAsItsOrderTest extends ApiAddressTestCase
{
    use AsksWhoShips;
    use BuildsAuditLogTable;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontCouponWorld;
    use BuildsStorefrontMoneyWorld;
    use DrivesTheWebsitesPaymentPage;
    use KeepsOrderDebugLogClean;
    use OpensCarrierAccounts;

    private const PROFILES = ['2027_05_01_100100_create_the_public_profiles', '2027_05_01_100200_create_the_settings_and_names_of_the_profiles', '2027_05_02_100000_let_a_person_look_after_their_own_page', '2027_05_03_100000_give_people_links_and_the_credit_for_an_order'];

    private User $customer;

    private PublicProfile $noor;

    /** @var object{parcels: list<ParcelAsked>} */
    private object $asked;

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberOrderDebugLog();
        $this->buildSixStorefrontCheckoutWorld();
        $this->buildTheCouponsOfTheCheckout();
        $this->setSetting('decimal_point_settings', '2');
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        $this->buildAuditLogTable();
        foreach (self::PROFILES as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }
        foreach (array_diff(['email', 'phone'], Schema::getColumnListing('sellers')) as $column) {
            Schema::table('sellers', static fn (Blueprint $table) => $table->string($column)->nullable());
        }
        $this->carrierAccountTables();
        $this->customer = $this->makeCustomer();
        $this->noor = PublicProfile::query()->create(['uuid' => (string) Str::uuid(), 'type_id' => ProfileType::query()->where('key', 'influencer')->value('id'), 'slug' => 'noor', 'name' => 'Noor', 'status' => PublicProfile::ACTIVE]);
        ProfileSettingSheet::query()->updateOrCreate(['scope' => 'store', 'scope_id' => 0, 'storefront_country' => ''], ['live' => ['system.on' => true, 'links.on' => true, 'links.coupons' => true]]);
        app(ProfileSettings::class)->forget();
        $this->rulesAreOn();
        $this->listensToWhatIsAsked();
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();
        app(ProfileSettings::class)->forget();
        parent::tearDown();
    }

    public function test_cash_at_the_door_is_what_the_order_will_ask_for_less_its_coupon(): void
    {
        $this->giveCoupon('TEN', 'SA', ['limit' => 100, 'added_by' => 'admin', 'seller_id' => 0, 'coupon_bearer' => 'inhouse', 'customer_id' => 0, 'status' => 1]);

        [$plainBasket, $plainOrder] = $this->orders();
        [$basket, $order] = $this->orders(coupon: 'TEN');

        $this->assertSame($plainOrder->payment->cash, $plainBasket->payment->cash);
        $this->assertSame($order->payment->cash, $basket->payment->cash);
        $this->assertEquals(DB::table('orders')->orderByDesc('id')->value('order_amount'), (float) $order->payment->cash);
        $this->assertLessThan((float) $plainBasket->payment->cash, (float) $basket->payment->cash);
    }

    public function test_the_basket_is_brought_by_whoever_its_order_is_credited_to(): void
    {
        [$basket, $order] = $this->orders(opened: $this->link());

        $this->assertSame([$this->noor->id, $this->noor->id], [$basket->seller->influencerShopId, $order->seller->influencerShopId]);
    }

    public function test_someone_who_comes_by_their_own_link_was_brought_by_nobody(): void
    {
        DB::table('sellers')->insert(['id' => 77, 'email' => strtoupper((string) $this->customer->email), 'phone' => null]);
        $this->noor->forceFill(['seller_id' => 77])->save();

        [$basket, $order] = $this->orders(opened: $this->link());

        $this->assertSame([0, 0], [$basket->seller->influencerShopId, $order->seller->influencerShopId]);
    }

    private function link(): ProfileLink
    {
        return ProfileLink::query()->create(['profile_id' => $this->noor->id, 'campaign_id' => 1, 'code' => 'noor1', 'opens' => ProfileLink::PAGE, 'opens_id' => 0, 'is_active' => true]);
    }

    /** @return array{0: ParcelAsked, 1: ParcelAsked} as the basket was asked about, and as its order was */
    private function orders(?ProfileLink $opened = null, ?string $coupon = null): array
    {
        $this->asked->parcels = [];
        DB::table('carts')->delete();
        app(PrivacyGate::class)->forget();
        $this->fillTheCartFrom(customer: $this->customer, country: 'SA', productId: 1);
        $this->asCustomer($this->customer)->withHeaders(array_filter([
            'X-Storefront' => 'SA', OpenedLink::HEADER => $opened === null ? null : OpenedLink::word($opened), PrivacyGate::APP_HEADER => PrivacyGate::ACCEPTED,
        ]))->getJson('/api/v1/customer/order/place' . ($coupon === null ? '' : "?coupon_code=$coupon"))->assertOk();

        $this->assertNull($this->asked->parcels[0]->reference);
        $this->assertNotNull(end($this->asked->parcels)->reference);

        return [$this->asked->parcels[0], end($this->asked->parcels)];
    }

    private function listensToWhatIsAsked(): void
    {
        $this->asked = $asked = (object) ['parcels' => []];
        $this->app->extend(DecidesWhoShips::class, static fn (DecidesWhoShips $decides): DecidesWhoShips => new class($decides, $asked) implements DecidesWhoShips {
            public function __construct(private DecidesWhoShips $decides, private object $asked)
            {
            }

            public function decide(ParcelAsked $parcel): WhoShips
            {
                $this->asked->parcels[] = $parcel;

                return $this->decides->decide($parcel);
            }
        });
    }
}
