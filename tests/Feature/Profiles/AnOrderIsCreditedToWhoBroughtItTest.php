<?php

namespace Tests\Feature\Profiles;

use App\Models\PaymentRequest;
use App\Models\Profile\ProfileLink;
use App\Models\Profile\ProfileSettingSheet;
use App\Models\Profile\ProfileType;
use App\Models\Profile\PublicProfile;
use App\Models\User;
use App\Services\Analytics\Support\PrivacyGate;
use App\Services\Profiles\Credit\CreditFigures;
use App\Services\Profiles\Credit\OpenedLink;
use App\Services\Profiles\Credit\OrderCredit;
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
use Tests\Support\CountsQueries;
use Tests\Support\DrivesTheWebsitesPaymentPage;
use Tests\Support\KeepsOrderDebugLogClean;
use Tests\Support\PaysAtAnHonestGateway;

/** An order says who brought it, once, for as long as the shop wants it to, and is in every other way the order it would have been. */
class AnOrderIsCreditedToWhoBroughtItTest extends ApiAddressTestCase
{
    use BuildsAuditLogTable;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontCouponWorld;
    use BuildsStorefrontMoneyWorld;
    use CountsQueries;
    use DrivesTheWebsitesPaymentPage;
    use KeepsOrderDebugLogClean;
    use PaysAtAnHonestGateway {
        BuildsStorefrontMoneyWorld::inStorefront insteadof PaysAtAnHonestGateway;
    }

    private const TABLES = [
        'profile_order_credits', 'profile_coupons', 'profile_links', 'profile_change_requests', 'profile_members', 'profile_collection_products', 'profile_collections', 'profile_names',
        'profile_setting_revisions', 'profile_setting_sheets', 'profile_addresses', 'profile_type_links', 'public_profiles', 'profile_types',
    ];

    private const MIGRATIONS = [
        '2027_05_01_100100_create_the_public_profiles', '2027_05_01_100200_create_the_settings_and_names_of_the_profiles', '2027_05_01_100300_create_what_a_profile_recommends',
        '2027_05_02_100000_let_a_person_look_after_their_own_page', '2027_05_03_100000_give_people_links_and_the_credit_for_an_order',
    ];

    private const ON = ['system.on' => true, 'links.on' => true, 'links.coupons' => true];

    private User $customer;

    private PublicProfile $noor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberOrderDebugLog();
        $this->buildSixStorefrontCheckoutWorld();
        $this->buildTheCouponsOfTheCheckout();
        $this->setSetting('decimal_point_settings', '2');
        $this->setSetting('shipping_method', 'inhouse_shipping');
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        $this->openTheGateways();
        (require database_path('migrations/2027_04_02_100000_create_payment_follow_ups_table.php'))->up();

        $this->buildAuditLogTable();
        $this->dropTheTables();
        foreach (self::MIGRATIONS as $migration) {
            (require database_path("migrations/$migration.php"))->up();
        }
        Schema::create('refund_requests', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_details_id');
            $table->string('status');
        });
        foreach (array_diff(['email', 'phone'], Schema::getColumnListing('sellers')) as $column) {
            Schema::table('sellers', static fn (Blueprint $table) => $table->string($column)->nullable());
        }
        config(['analytics.privacy.require_consent' => true]);
        $this->customer = $this->makeCustomer();
        $this->noor = $this->person('noor');
        $this->shopSays(self::ON);
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();
        $this->dropTheTables();
        app(ProfileSettings::class)->forget();

        parent::tearDown();
    }

    public function test_an_order_after_a_link_is_credited_and_says_nothing_of_the_customer(): void
    {
        $this->freezeSecond();
        $link = $this->linkOf($this->noor);
        $order = $this->orders(opened: $link);

        $this->assertSame([
            'order_id' => $order, 'profile_id' => $this->noor->id, 'basis' => 'link', 'link_id' => $link->id, 'coupon_id' => null, 'touched_at' => now()->toDateTimeString(), 'days' => 30,
        ], $this->creditOf($order));
        $this->assertSame(['id', 'order_id', 'profile_id', 'basis', 'link_id', 'coupon_id', 'touched_at', 'days', 'created_at'], Schema::getColumnListing('profile_order_credits'));
    }

    public function test_while_it_is_off_an_order_is_what_it_was_and_asks_the_database_as_often(): void
    {
        $link = $this->linkOf($this->noor);
        $coupon = $this->couponOf($this->noor);
        $orders = [];
        $asked = [];
        $this->orders(coupon: 'NOOR');
        foreach (['off, no link' => [], 'off' => ['system.on' => true], 'on' => self::ON] as $when => $says) {
            $this->shopSays($says);
            app(ProfileSettings::class)->get('system.on');
            DB::enableQueryLog();
            $orders[$when] = $this->orders(opened: $when === 'off, no link' ? null : $link, coupon: 'NOOR');
            // The customer of a test stays one object, whose invitation is read once more for every order they made before: a question counts once.
            $asked[$when] = array_values(array_unique(array_map(static fn (string $sql): string => preg_replace('/\d+/', '#', $sql), array_column(DB::getQueryLog(), 'query'))));
            DB::flushQueryLog();
            DB::disableQueryLog();
        }

        $this->assertNull($this->creditOf($orders['off']));
        $this->assertSame($coupon, $this->creditOf($orders['on'])['coupon_id']);
        $this->assertSame($asked['off, no link'], $asked['off']);
        $this->assertSame([], preg_grep('/profile_|public_profiles/', $asked['off']));
        $this->assertNotSame([], preg_grep('/profile_order_credits/', $asked['on']));
        // The books of the orders are the same to the last figure.
        $this->assertEquals($this->booksOf($orders['off, no link']), $this->booksOf($orders['on']));

        // Without a link and a coupon it is not even asked whether the shop has it on, and while it is off a link and a coupon change nothing.
        $this->shopSays(['system.on' => true]);
        request()->headers->remove(OpenedLink::HEADER);
        $plain = $this->queriesOf(fn () => app(OrderCredit::class)->write(orderId: $orders['off'], couponCode: null));
        request()->headers->set(OpenedLink::HEADER, OpenedLink::word($link));
        app(ProfileSettings::class)->get('system.on');
        $this->assertSame([0, 0], [$plain, $this->queriesOf(fn () => app(OrderCredit::class)->write(orderId: $orders['off'], couponCode: 'NOOR'))]);
        $this->assertSame([], app(OrderCredit::class)->toKeep(request(), 'NOOR'));
    }

    public function test_the_coupon_wins_over_the_link_unless_the_shop_says_otherwise(): void
    {
        $this->couponOf($this->noor);
        $link = $this->linkOf($this->person('huda'));

        $this->assertSame('code', $this->creditOf($this->orders(opened: $link, coupon: 'NOOR'))['basis']);
        $this->shopSays(self::ON + ['links.wins' => 'link']);
        $this->assertSame($link->profile_id, $this->creditOf($this->orders(opened: $link, coupon: 'NOOR'))['profile_id']);
        $this->shopSays(['links.coupons' => false] + self::ON);
        $this->assertNull($this->creditOf($this->orders(coupon: 'NOOR')));
    }

    public function test_a_link_holds_for_its_days_and_nobody_makes_one_or_gives_it_another_day(): void
    {
        $link = $this->linkOf($this->noor);
        $this->freezeSecond();
        $word = OpenedLink::word($link);
        $this->travel(30)->days();
        $this->assertNotNull($this->creditOf($this->orders(word: $word)));
        $this->travel(2)->seconds();
        $this->assertNull($this->creditOf($this->orders(word: $word)));

        [, , $sign] = explode('.', $word);
        foreach (["$link->id." . now()->getTimestamp() . ".$sign", "$link->id." . now()->getTimestamp(), 'x', str_repeat('9', 400)] as $made) {
            $this->assertNull($this->creditOf($this->orders(word: $made)));
        }
    }

    public function test_nobody_is_credited_without_a_yes_for_a_stopped_link_or_for_a_stopped_person(): void
    {
        $link = $this->linkOf($this->noor);
        $word = OpenedLink::word($link);
        $this->assertNull($this->creditOf($this->orders(word: $word, consent: null)));
        $this->assertNull($this->creditOf($this->orders(word: $word, consent: PrivacyGate::REFUSED_BY_AN_APP)));

        // An entered coupon needs no consent: the customer said it, and nothing is kept on the device.
        $this->couponOf($this->noor);
        $this->assertNotNull($this->creditOf($this->orders(coupon: 'NOOR', consent: null)));

        $link->update(['is_active' => false]);
        $this->assertNull($this->creditOf($this->orders(word: $word)));
        $link->update(['is_active' => true]);
        $this->noor->update(['status' => PublicProfile::SUSPENDED]);
        $this->assertNull($this->creditOf($this->orders(word: $word, coupon: 'NOOR')));
    }

    public function test_what_somebody_buys_for_themselves_is_credited_to_nobody(): void
    {
        $link = $this->linkOf($this->noor);
        DB::table('sellers')->insert(['id' => 90, 'f_name' => 'Noor', 'email' => 'somebody-else@example.com', 'phone' => '+966 50 000 9999', 'status' => 'member']);
        DB::table('profile_members')->insert(['seller_id' => 90, 'profile_id' => $this->noor->id, 'abilities' => '[]', 'state' => 'active']);
        $this->assertNotNull($this->creditOf($this->orders(opened: $link)));

        DB::table('users')->where('id', $this->customer->id)->update(['phone' => '0500009999']);
        $this->customer->refresh();
        $this->assertNull($this->creditOf($this->orders(opened: $link)));

        DB::table('users')->where('id', $this->customer->id)->update(['phone' => '0512345678']);
        DB::table('sellers')->where('id', 90)->update(['email' => Str::upper($this->customer->email)]);
        $this->customer->refresh();
        $this->assertNull($this->creditOf($this->orders(opened: $link)));
    }

    public function test_an_order_is_placed_whatever_happens_to_its_credit(): void
    {
        $link = $this->linkOf($this->noor);
        $before = $this->booksOf($this->orders());
        Schema::rename('profile_order_credits', 'profile_order_credits_away');
        $this->assertEquals($before, $this->booksOf($this->orders(opened: $link)));
        Schema::rename('profile_links', 'profile_links_away');
        $this->assertEquals($before, $this->booksOf($this->orders(opened: $link)));
        Schema::rename('profile_order_credits_away', 'profile_order_credits');
        Schema::rename('profile_links_away', 'profile_links');
        $this->assertSame(0, DB::table('profile_order_credits')->count());
    }

    public function test_a_payment_keeps_who_brought_it_and_the_gateways_report_says_nothing(): void
    {
        $link = $this->linkOf($this->noor);
        $this->fillTheCartFrom(customer: $this->customer, country: 'SA', productId: 1);
        $page = (string) $this->withHeaders([OpenedLink::HEADER => OpenedLink::word($link), PrivacyGate::APP_HEADER => PrivacyGate::ACCEPTED])->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS)->assertOk()->json('redirect_link');
        $this->assertSame($link->id, json_decode((string) PaymentRequest::query()->sole()->additional_data, true)[OrderCredit::KEPT_WITH_A_PAYMENT_AS]['link_id']);

        // Two days later the time of the link is over, the shop turned it off, and the report comes in the browser of somebody who opened another link.
        $this->flushHeaders();
        auth()->forgetGuards();
        $another = OpenedLink::word($this->linkOf($this->person('huda')));
        $this->get($page);
        $this->travel(40)->days();
        $this->withHeaders([OpenedLink::HEADER => $another, PrivacyGate::APP_HEADER => PrivacyGate::ACCEPTED]);
        $payment = PaymentRequest::query()->sole();
        $payment->update(['is_paid' => 1, 'transaction_id' => 'T-1']);
        foreach ([1, 2] as $report) {
            digital_payment_success($payment->fresh());
        }
        $order = DB::table('orders')->sole()->id;
        $this->assertSame([$this->noor->id, 'link', 1], [$this->creditOf($order)['profile_id'], $this->creditOf($order)['basis'], DB::table('profile_order_credits')->count()]);
    }

    public function test_a_payment_that_kept_nobody_is_credited_to_nobody(): void
    {
        $this->fillTheCartFrom(customer: $this->customer, country: 'SA', productId: 1);
        $this->theAppStartsAPayment($this->customer, 'SA', self::PAYTABS)->assertOk();
        $payment = PaymentRequest::query()->sole();
        $this->assertArrayNotHasKey(OrderCredit::KEPT_WITH_A_PAYMENT_AS, json_decode((string) $payment->additional_data, true));
        request()->headers->set(OpenedLink::HEADER, OpenedLink::word($this->linkOf($this->noor)));
        request()->headers->set(PrivacyGate::APP_HEADER, PrivacyGate::ACCEPTED);
        $payment->update(['is_paid' => 1, 'transaction_id' => 'T-2']);
        digital_payment_success($payment->fresh());
        $this->assertNull($this->creditOf(DB::table('orders')->sole()->id));
    }

    public function test_the_figures_are_true_and_take_off_what_was_cancelled_and_given_back(): void
    {
        $figures = app(CreditFigures::class);
        $this->assertSame([null, 0, []], array_values(array_intersect_key($figures->of($this->noor, 30), ['since' => 0, 'orders' => 0, 'sales' => 0])));

        $link = $this->linkOf($this->noor);
        $this->couponOf($this->noor);
        $orders = array_map(fn (int $turn): int => $this->orders(opened: $link, coupon: $turn > 4 ? 'NOOR' : null), range(1, 6));
        $worth = fn (int $order): float => (float) DB::table('order_details')->where('order_id', $order)->selectRaw('sum(price * qty - discount) as goods')->value('goods') - (float) DB::table('orders')->where('id', $order)->value('discount_amount');
        $all = $figures->of($this->noor, 30);
        $this->assertSame([6, 0, ['link' => 4, 'code' => 2]], [$all['orders'], $all['lost'], $all['by']]);
        $this->assertEqualsWithDelta(array_sum(array_map($worth, $orders)), $all['sales'][0]['amount'], 0.0001);
        $this->assertSame([6, 4], [$figures->shownTo($this->noor, 30)['orders'], $all['links'][$link->id]['orders']]);
        $this->assertSame('few', $figures->shownTo($this->noor, 30)['links'][$link->id]['orders']);

        DB::table('orders')->where('id', $orders[0])->update(['order_status' => 'canceled']);
        $line = DB::table('order_details')->where('order_id', $orders[1])->first();
        $this->aProductCameBack($line);
        $all = $figures->of($this->noor, 30);
        $this->assertSame([4, 2], [$all['orders'], $all['lost']]);
        $this->assertEqualsWithDelta(array_sum(array_map($worth, array_slice($orders, 2))), $all['sales'][0]['amount'], 0.0001);
        $shown = $figures->shownTo($this->noor, 30);
        $this->assertSame(['few', []], [$shown['orders'], $shown['sales']]);
        $this->assertSame(['since', 'least', 'orders', 'openings', 'sales', 'links', 'coupons'], array_keys($shown));
    }

    private function aProductCameBack(object $line): void
    {
        DB::table('refund_requests')->insert(['order_id' => $line->order_id, 'order_details_id' => $line->id, 'status' => 'refunded']);
    }

    /** The customer places what is in the basket, in the app, and pays at the door. */
    private function orders(?ProfileLink $opened = null, ?string $coupon = null, ?string $word = null, ?string $consent = PrivacyGate::ACCEPTED): int
    {
        DB::table('carts')->delete();
        $this->flushHeaders();
        app(PrivacyGate::class)->forget();
        $this->fillTheCartFrom(customer: $this->customer, country: 'SA', productId: 1);
        $last = (int) DB::table('orders')->max('id');
        $this->asCustomer($this->customer)->withHeaders(array_filter([
            'X-Storefront' => 'SA', OpenedLink::HEADER => $opened === null ? $word : OpenedLink::word($opened), PrivacyGate::APP_HEADER => $consent,
        ]))->getJson('/api/v1/customer/order/place' . ($coupon === null ? '' : "?coupon_code=$coupon"))->assertOk();
        $order = (int) DB::table('orders')->max('id');
        $this->assertGreaterThan($last, $order);

        return $order;
    }

    /** @return array<string, mixed>|null */
    private function creditOf(int $order): ?array
    {
        $row = DB::table('profile_order_credits')->where('order_id', $order)->first();

        return $row === null ? null : array_diff_key((array) $row, ['id' => 0, 'created_at' => 0]);
    }

    /** @return array<string, mixed> every amount of an order, its lines and what its seller is owed */
    private function booksOf(int $order): array
    {
        $without = ['id' => 0, 'order_id' => 0, 'order_group_id' => 0, 'created_at' => 0, 'updated_at' => 0, 'verification_code' => 0, 'order_details_id' => 0, 'transaction_id' => 0, 'product_details' => 0];
        $rows = static fn (string $table, string $key): array => !Schema::hasTable($table) ? [] : DB::table($table)->where($key, $order)->get()->map(static fn (object $row): array => array_diff_key((array) $row, $without))->all();

        return [$rows('orders', 'id'), $rows('order_details', 'order_id'), $rows('order_transactions', 'order_id'), $rows('order_item_commissions', 'order_id')];
    }

    private function linkOf(PublicProfile $profile): ProfileLink
    {
        return ProfileLink::query()->create(['profile_id' => $profile->id, 'campaign_id' => $profile->id, 'code' => 'code' . $profile->id, 'opens' => ProfileLink::PAGE, 'opens_id' => 0, 'is_active' => true]);
    }

    private function couponOf(PublicProfile $profile): int
    {
        $coupon = $this->giveCoupon('NOOR', 'SA', ['limit' => 100, 'added_by' => 'admin', 'seller_id' => 0, 'coupon_bearer' => 'inhouse', 'customer_id' => 0, 'status' => 1]);
        $profile->coupons()->create(['coupon_id' => $coupon]);

        return $coupon;
    }

    private function person(string $slug): PublicProfile
    {
        return PublicProfile::query()->create(['uuid' => (string) Str::uuid(), 'type_id' => ProfileType::query()->where('key', 'influencer')->value('id'), 'slug' => $slug, 'name' => $slug, 'status' => PublicProfile::ACTIVE]);
    }

    /** @param array<string, mixed> $values */
    private function shopSays(array $values): void
    {
        ProfileSettingSheet::query()->updateOrCreate(['scope' => 'store', 'scope_id' => 0, 'storefront_country' => ''], ['live' => $values]);
        app(ProfileSettings::class)->forget();
    }

    private function dropTheTables(): void
    {
        foreach (['refund_requests', ...self::TABLES] as $table) {
            Schema::dropIfExists($table);
        }
    }
}
