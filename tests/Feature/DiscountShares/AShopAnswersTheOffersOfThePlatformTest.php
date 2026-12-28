<?php

namespace Tests\Feature\DiscountShares;

use App\Http\Middleware\ActivationCheckMiddleware;
use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\MaintenanceModeMiddleware;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Coupon;
use App\Models\DiscountAgreement;
use App\Models\Seller;
use App\Services\CouponService;
use App\Services\DiscountShares\DecidedBy;
use App\Services\DiscountShares\DiscountAgreements;
use App\Services\DiscountShares\DiscountTerms;
use App\Services\DiscountShares\LetterToAShop;
use App\Services\Marketplace\SellerApiKeyService;
use App\Services\Marketplace\SellerPrincipal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsThePeopleOfAShop;
use Tests\Support\RestoresLanguageFiles;
use Tests\Support\SharesADiscountWithAShop;

/**
 * What the platform asks a shop to pay, as the shop reads it in its panel and in its app, and what its answer does to the next order. The answer of a shop is
 * the only door by which a discount of the platform's reaches its dues.
 */
class AShopAnswersTheOffersOfThePlatformTest extends ApiAddressTestCase
{
    use BuildsThePeopleOfAShop;
    use RestoresLanguageFiles;
    use SharesADiscountWithAShop;

    private const PANEL = 'panel';

    private const APP = 'app';

    /** @var list<int> */
    private array $products;

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
        $this->buildTheWorldOfSharedDiscounts();
        $this->openAnotherShop();
        $this->buildTheStaffTables();
        $this->products = [
            $this->aProductOf(null, self::SAUDI_PRODUCT, 501, 100),
            $this->aProductOf(self::TILL_SELLER, self::SAUDI_PRODUCT, 601, 60),
            $this->aProductOf(self::ANOTHER_SELLER, self::SAUDI_PRODUCT, 701, 40),
        ];
        View::getFinder()->prependLocation(base_path('tests/Support/panel-views'));
        $this->withoutMiddleware([AdminMiddleware::class, ModulePermissionMiddleware::class, ActivationCheckMiddleware::class, MaintenanceModeMiddleware::class]);
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();
        Carbon::setTestNow();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    /** @return iterable<string, array{string, string}> */
    public static function doors(): iterable
    {
        yield 'the panel' => [self::PANEL, 'vendor_panel'];
        yield 'the app' => [self::APP, 'seller_app'];
    }

    #[DataProvider('doors')]
    public function test_the_shop_pays_its_part_from_the_order_after_its_answer_and_no_longer_after_it_takes_it_back(string $door, string $through): void
    {
        $coupon = $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 40);
        $key = DiscountTerms::ofCoupon($coupon)->hash();
        $borneByTheShop = fn (): float => $this->sharesOf($this->sellTogether('SA', [$this->products[1]], coupon: $coupon->code)[self::TILL_SELLER])['coupon']['shop'];
        $this->assertSame('waiting', $this->offersInTheApp()[$key]['state']);
        $this->assertSame(0.0, $borneByTheShop());

        $this->answer($door, $key, 'accepted');

        $offer = $this->offersInTheApp()[$key];
        $this->assertSame(['agreed', true, 40, $through], [$offer['state'], $offer['shop_pays_now'], $offer['shop_percent'], $offer['answered']['through']]);
        $this->assertSame(4.0, $borneByTheShop());

        $this->answer($door, $key, 'refused');

        $this->assertSame('refused', $this->offersInTheApp()[$key]['state']);
        $this->assertSame(0.0, $borneByTheShop());
        $this->assertSame(['accepted', 'refused'], DiscountAgreement::query()->where('seller_id', self::TILL_SELLER)->orderBy('id')->pluck('decision')->all());
        $this->assertSame([$coupon->code, self::TILL_SELLER, 'seller'], array_values(DiscountAgreement::query()->first()->only(['reference', 'decided_by_id', 'decided_by_type'])));
    }

    #[DataProvider('doors')]
    public function test_an_answer_to_terms_that_changed_since_is_not_taken(string $door): void
    {
        $coupon = $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 40);
        $readByTheShop = DiscountTerms::ofCoupon($coupon)->hash();
        DB::table('coupons')->where('id', $coupon->id)->update(['shop_share_percent' => 80]);

        $answer = $this->answer($door, $readByTheShop, 'accepted', refused: true);

        $door === self::APP ? $answer->assertNotFound() : $answer->assertRedirect();
        $this->assertSame(0, DiscountAgreement::query()->count());
    }

    public function test_a_shop_reads_what_it_is_asked_for_and_nothing_of_another_shop(): void
    {
        $forAll = $this->aCouponOfThePlatform('SA', 'seller', attributes: ['seller_id' => 0]);
        $forTheOther = $this->aCouponOfThePlatform('SA', 'shared', shopShare: 20, attributes: ['seller_id' => self::ANOTHER_SELLER]);
        $this->aCouponOfThePlatform('SA', 'inhouse', attributes: ['seller_id' => 0]);
        $this->aCouponOfThePlatform('SA', 'seller', attributes: ['expire_date' => '2020-02-01']);
        $this->aCouponOfThePlatform('SA', 'seller', attributes: ['status' => 0]);
        $this->aCouponOfThePlatform('SA', 'seller', attributes: ['added_by' => 'seller']);
        $this->aSharedSet();

        $offers = $this->offersInTheApp();

        $this->assertEqualsCanonicalizing([['coupon', $forAll->code], ['set', null]], array_values(array_map(static fn (array $offer): array => [$offer['source'], $offer['code']], $offers)));
        $set = collect($offers)->firstWhere('source', 'set');
        $this->assertSame([['id' => $this->products[1], 'name' => DB::table('products')->where('id', $this->products[1])->value('name')]], $set['products']);
        $this->assertEquals([25, 10, 2.5], [$set['shop_percent'], $set['discount_percent'], $set['shop_pays_of_each_hundred_sold']]);

        $this->answer(self::APP, DiscountTerms::ofCoupon($forTheOther)->hash(), 'accepted', refused: true)->assertNotFound();
        $this->assertSame(0, DiscountAgreement::query()->count());

        $this->signedInToThePanel()->get(route('vendor.platform-offers.index'))->assertOk()
            ->assertSee($forAll->code)->assertDontSee($forTheOther->code)->assertSee('25%');
    }

    public function test_a_letter_says_what_the_offer_costs_and_who_pays_which_part_of_it(): void
    {
        $costsOf = static function (Coupon $coupon): array {
            $costs = LetterToAShop::costsOf(terms: DiscountTerms::ofCoupon($coupon), coupon: $coupon);

            return json_decode((string) preg_replace('/(?<=\d)[\s\x{A0}]+(?=[A-Z])/u', '', (string) json_encode([$costs['of'], array_column($costs['parts'], 'written', 'who'), $costs['most']], JSON_UNESCAPED_UNICODE)), true);
        };
        $percentage = ['discount_type' => 'percentage', 'max_discount' => 20];

        $this->assertSame(['an_amount', ['the_platform' => '22.50SAR', 'your_shop' => '15.00SAR'], null], $costsOf($this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 40)));
        $this->assertSame(['an_amount', ['your_shop' => '10.000KD'], null], $costsOf($this->aCouponOfThePlatform('KW', 'seller', discount: 10)));
        $this->assertSame(
            ['a_piece', ['the_customer' => '90', 'the_platform' => '6', 'your_shop' => '4'], '30.00SAR'],
            $costsOf($this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 40, attributes: $percentage)),
        );
        $this->assertSame(
            ['a_piece', ['the_customer' => '90', 'your_shop' => '10'], null],
            $costsOf($this->aCouponOfThePlatform('SA', 'seller', discount: 10, attributes: ['max_discount' => 0] + $percentage)),
        );
        $this->assertSame(
            ['a_delivery', ['the_platform' => '60%', 'your_shop' => '40%'], null],
            $costsOf($this->aCouponOfThePlatform('SA', 'shared', discount: 0, shopShare: 40, attributes: ['coupon_type' => 'free_delivery'])),
        );
    }

    public function test_the_page_of_the_shop_keeps_a_waiting_letter_open_an_answered_one_closed_and_the_contract_for_the_owner_alone(): void
    {
        $coupon = $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 40);
        $key = DiscountTerms::ofCoupon($coupon)->hash();
        $marketer = $this->staffWhoMay(permissions: ['promotions.manage'], name: 'marketer', sellerId: self::TILL_SELLER);
        $page = fn (?int $staff = null): TestResponse => $this->signedInToThePanel(staff: $staff)->get(route('vendor.platform-offers.index'))->assertOk();

        $page()->assertSee('class="k-letter"', false)->assertDontSee('k-post__envelopes', false)->assertSee('name="shop_percent_up_to"', false)->assertDontSee('name="_method"', false);

        $this->answer(self::PANEL, $key, 'accepted');
        $bounds = ['shop_percent_up_to' => 30, 'discount_percent_up_to' => 25, 'until' => today()->addMonth()->toDateString(), 'agree' => 1];
        $this->signedInToThePanel()->post(route('vendor.platform-offers.agree-beforehand'), $bounds)->assertSessionHasNoErrors();

        $page()->assertDontSee('class="k-letter"', false)->assertSee('k-post__envelopes', false)->assertSee('k-contract is-signed', false)->assertSee('name="_method"', false);
        $page($marketer['id'])->assertSee('k-contract is-signed', false)->assertDontSee('name="shop_percent_up_to"', false)->assertDontSee('name="_method"', false);

        $refused = $this->signedInToThePanel()->from(route('vendor.platform-offers.index'))
            ->followingRedirects()->post(route('vendor.platform-offers.agree-beforehand'), ['until' => '2020-01-01', 'shop_percent_up_to' => 45] + $bounds);
        $refused->assertOk()->assertSee('Choose a day from today until a year from now.')->assertSee('value="45"', false);
    }

    public function test_the_owner_agrees_beforehand_within_bounds_and_an_answer_to_one_offer_goes_before_it(): void
    {
        $within = $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 40, attributes: ['discount_type' => 'percentage', 'max_discount' => 100]);
        $tooMuch = $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 60, attributes: ['discount_type' => 'percentage', 'max_discount' => 100]);
        $anAmount = $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 40);
        $keyOf = static fn (Coupon $coupon): string => DiscountTerms::ofCoupon($coupon)->hash();

        $this->inTheApp('PUT', 'platform-offers/standing-agreement', ['shop_percent_up_to' => 50, 'discount_percent_up_to' => 15, 'until' => today()->addMonth()->toDateString()])
            ->assertOk()->assertJsonPath('agreed_beforehand.shop_percent_up_to', 50);

        $states = function () use ($keyOf, $within, $tooMuch, $anAmount): array {
            $offers = $this->offersInTheApp();

            return [$offers[$keyOf($within)]['state'], $offers[$keyOf($tooMuch)]['state'], $offers[$keyOf($anAmount)]['state']];
        };
        $this->assertSame(['agreed_beforehand', 'waiting', 'waiting'], $states());

        $this->answer(self::APP, $keyOf($within), 'refused');
        $this->assertSame(['refused', 'waiting', 'waiting'], $states());

        $this->signedInToThePanel()->delete(route('vendor.platform-offers.end-the-agreement'))->assertRedirect();
        $this->assertNull(app(DiscountAgreements::class)->standingOf(self::TILL_SELLER));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function boundsThatBindTooMuch(): iterable
    {
        yield 'more than the whole discount' => [['shop_percent_up_to' => 101]];
        yield 'without an end' => [['until' => '']];
        yield 'for more than a year' => [['until' => '2099-01-01']];
        yield 'that ended' => [['until' => '2020-01-01']];
    }

    /** @param array<string, mixed> $bounds */
    #[DataProvider('boundsThatBindTooMuch')]
    public function test_what_is_agreed_beforehand_has_bounds_and_an_end(array $bounds): void
    {
        $this->inTheApp('PUT', 'platform-offers/standing-agreement', $bounds + ['shop_percent_up_to' => 50, 'discount_percent_up_to' => 15, 'until' => today()->addMonth()->toDateString()])
            ->assertForbidden();

        $this->assertSame(0, DiscountAgreement::query()->count());
    }

    public function test_the_staff_answer_one_offer_where_they_manage_promotions_and_never_bind_the_shop_beforehand(): void
    {
        $coupon = $this->aCouponOfThePlatform('SA', 'seller');
        $key = DiscountTerms::ofCoupon($coupon)->hash();
        $bounds = ['shop_percent_up_to' => 50, 'discount_percent_up_to' => 15, 'until' => today()->addMonth()->toDateString(), 'agree' => 1];
        $cashier = $this->staffWhoMay(permissions: ['orders.view'], sellerId: self::TILL_SELLER);
        $marketer = $this->staffWhoMay(permissions: ['promotions.manage'], name: 'marketer', sellerId: self::TILL_SELLER);

        $this->inTheApp('GET', 'platform-offers', session: $cashier['session'])->assertForbidden();
        $this->inTheApp('POST', 'platform-offers/answer', ['offer' => $key, 'decision' => 'accepted'], session: $cashier['session'])->assertForbidden();
        $this->signedInToThePanel(staff: $cashier['id'])->post(route('vendor.platform-offers.answer'), ['offer' => $key, 'decision' => 'accepted']);
        $this->inTheApp('PUT', 'platform-offers/standing-agreement', $bounds, session: $marketer['session'])->assertForbidden();
        $this->signedInToThePanel(staff: $marketer['id'])->post(route('vendor.platform-offers.agree-beforehand'), $bounds)->assertForbidden();
        $this->assertSame(0, DiscountAgreement::query()->count());

        $this->inTheApp('POST', 'platform-offers/answer', ['offer' => $key, 'decision' => 'accepted'], session: $marketer['session'])->assertOk();
        $said = DiscountAgreement::query()->sole();
        $this->assertSame(['seller_staff', $marketer['id']], [$said->decided_by_type, $said->decided_by_id]);
        $this->assertStringStartsWith('marketer', $said->decided_by_name);
    }

    public function test_a_key_of_the_shops_programs_reads_but_never_agrees(): void
    {
        $coupon = $this->aCouponOfThePlatform('SA', 'seller');
        $key = app(SellerApiKeyService::class)->issue(principal: SellerPrincipal::owner(Seller::findOrFail(self::TILL_SELLER)), name: 'Stock program', scopes: ['promotions.manage'])['plaintext'];

        $this->inTheApp('GET', 'platform-offers', session: $key)->assertOk()->assertJsonCount(1, 'offers');
        $this->inTheApp('POST', 'platform-offers/answer', ['offer' => DiscountTerms::ofCoupon($coupon)->hash(), 'decision' => 'accepted'], session: $key)
            ->assertForbidden()->assertJsonPath('errors.0.code', 'person_only');

        $this->assertSame(0, DiscountAgreement::query()->count());
    }

    public function test_the_administration_reads_who_agreed_and_cannot_answer_for_a_shop(): void
    {
        $forAll = $this->aCouponOfThePlatform('SA', 'shared', shopShare: 35, attributes: ['seller_id' => 0]);
        $this->aSharedSet();
        $this->theShopSays(DiscountAgreement::ACCEPTED, DiscountTerms::ofCoupon($forAll));
        DB::table('shops')->where('seller_id', self::TILL_SELLER)->update(['name' => 'The first pharmacy']);
        DB::table('shops')->where('seller_id', self::ANOTHER_SELLER)->update(['name' => 'The second pharmacy']);

        $page = $this->get(route('admin.coupon.agreements'))->assertOk()->assertSee($forAll->code)->assertSee('35%');

        $waits = 'It has not answered. Until it agrees, the platform pays the whole discount.';
        $page->assertSeeInOrder(['The first pharmacy', $waits, 'The second pharmacy', $waits, $forAll->code, 'The first pharmacy', 'It agreed to pay its part.', 'Every other shop', $waits], false);
        $this->assertSame(['GET', 'HEAD'], app('router')->getRoutes()->getByName('admin.coupon.agreements')->methods());
    }

    public function test_the_form_of_a_coupon_keeps_the_share_and_only_of_a_shared_one(): void
    {
        $form = fn (array $answers): array => app(CouponService::class)->getAddData(request: request()->merge($answers + [
            'coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'shared', 'shop_share_percent' => '33.335', 'seller_id' => 0, 'customer_id' => 0, 'limit' => 1,
            'discount_type' => 'amount', 'discount' => 5, 'min_purchase' => 1, 'max_discount' => 0, 'title' => 'T', 'code' => 'C', 'start_date' => '2026-01-01', 'expire_date' => '2027-01-01',
        ]));
        $rules = static fn (array $answers): bool => validator($answers + ['coupon_type' => 'discount_on_purchase'], CouponService::whoPaysRules())->passes();

        $this->assertEqualsWithDelta(33.34, $form([])['shop_share_percent'], 1e-9);
        $this->assertNull($form(['coupon_bearer' => 'seller'])['shop_share_percent']);
        $this->assertSame([true, false, false, false, true, false], [
            $rules(['coupon_bearer' => 'shared', 'shop_share_percent' => 40]), $rules(['coupon_bearer' => 'shared']), $rules(['coupon_bearer' => 'shared', 'shop_share_percent' => 100]),
            $rules(['coupon_bearer' => 'nobody']), $rules(['coupon_bearer' => 'inhouse']), $rules([]),
        ]);
    }

    public function test_the_app_reads_the_history_of_its_own_shop_page_by_page_with_the_terms_that_were_answered(): void
    {
        $coupon = $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 40);
        $key = DiscountTerms::ofCoupon($coupon)->hash();
        $this->answer(self::APP, $key, 'accepted');
        $this->answer(self::PANEL, $key, 'refused');
        $until = today()->addMonth()->toDateString();
        $this->inTheApp('PUT', 'platform-offers/standing-agreement', ['shop_percent_up_to' => 50, 'discount_percent_up_to' => 15, 'until' => $until])->assertOk();
        app(DiscountAgreements::class)->decide(
            terms: DiscountTerms::ofCoupon($coupon), sellerId: self::ANOTHER_SELLER, decision: DiscountAgreement::ACCEPTED,
            by: DecidedBy::whoeverActs(principal: SellerPrincipal::owner(Seller::findOrFail(self::ANOTHER_SELLER)), through: DecidedBy::APP),
        );
        DB::table('coupons')->where('id', $coupon->id)->update(['shop_share_percent' => 80, 'status' => 0]);

        $first = $this->inTheApp('GET', 'platform-offers/history?limit=2')->assertOk()->json();
        $second = $this->inTheApp('GET', 'platform-offers/history?limit=2&offset=2')->assertOk()->json();

        $this->assertSame([3, 2, 1, 2], [$first['total_size'], $first['limit'], $first['offset'], $second['offset']]);
        $read = array_map(
            static fn (array $decision): array => [$decision['source'], $decision['code'], $decision['shop_percent'], $decision['until'], $decision['decision'], $decision['by_type'], $decision['through']],
            [...$first['history'], ...$second['history']],
        );
        $this->assertSame([
            ['standing', null, 50, $until, 'accepted', 'seller', 'seller_app'],
            ['coupon', $coupon->code, 40, null, 'refused', 'seller', 'vendor_panel'],
            ['coupon', $coupon->code, 40, null, 'accepted', 'seller', 'seller_app'],
        ], $read);

        $cashier = $this->staffWhoMay(permissions: ['orders.view'], sellerId: self::TILL_SELLER);
        $this->inTheApp('GET', 'platform-offers/history', session: $cashier['session'])->assertForbidden();
    }

    /** The app is set to one market's money and an offer can be of another, so the amounts come written. The default store counts in the platform's money. */
    public function test_the_amounts_of_a_coupon_come_written_in_the_money_of_its_market(): void
    {
        $terms = [
            'an amount' => $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 40),
            'an amount in dinars' => $this->aCouponOfThePlatform('KW', 'shared', discount: 10, shopShare: 40, attributes: ['max_discount' => 5]),
            'a percentage' => $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 40, attributes: ['discount_type' => 'percentage', 'max_discount' => 20]),
            'a percentage without a ceiling' => $this->aCouponOfThePlatform('SA', 'shared', discount: 10, shopShare: 40, attributes: ['discount_type' => 'percentage', 'max_discount' => 0]),
            'a free delivery' => $this->aCouponOfThePlatform('SA', 'shared', discount: 0, shopShare: 40, attributes: ['coupon_type' => 'free_delivery', 'max_discount' => 5]),
        ];
        $this->aSharedSet();

        $offers = $this->offersInTheApp();

        $this->assertSame([
            'an amount' => ['37.50SAR', null, '3.75SAR'],
            'an amount in dinars' => ['10.000KD', null, '1.000KD'],
            'a percentage' => [null, '75.00SAR', '3.75SAR'],
            'a percentage without a ceiling' => [null, null, '3.75SAR'],
            'a free delivery' => [null, null, '3.75SAR'],
        ], array_map(static fn (Coupon $coupon): array => array_values($offers[DiscountTerms::ofCoupon($coupon)->hash()]['amounts']), $terms));
        $this->assertNull(collect($offers)->firstWhere('source', 'set')['amounts']);
    }

    public function test_nothing_is_offered_while_the_shares_cannot_be_kept(): void
    {
        $this->aCouponOfThePlatform('SA', 'seller');
        Schema::drop('discount_agreements');

        $this->inTheApp('GET', 'platform-offers')->assertOk()->assertExactJson(['is_offered' => false, 'offers' => [], 'agreed_beforehand' => null]);
        $this->inTheApp('GET', 'platform-offers/history')->assertNotFound();
        $this->inTheApp('PUT', 'platform-offers/standing-agreement')->assertNotFound();
        $this->signedInToThePanel()->get(route('vendor.platform-offers.index'))->assertNotFound();
        $this->get(route('admin.coupon.agreements'))->assertNotFound();
        $this->assertFalse(validator(['coupon_type' => 'discount_on_purchase', 'coupon_bearer' => 'shared', 'shop_share_percent' => 40], CouponService::whoPaysRules())->passes());
        $this->assertArrayNotHasKey('shop_share_percent', app(CouponService::class)->getAddData(request: request()->merge([
            'coupon_type' => 'first_order', 'discount_type' => 'amount', 'discount' => 5, 'min_purchase' => 1, 'max_discount' => 0, 'title' => 'T', 'code' => 'C',
            'start_date' => '2026-01-01', 'expire_date' => '2027-01-01',
        ])));
    }

    private function aSharedSet(): void
    {
        $this->sellASet(productIds: $this->products, percent: 10, attributes: ['settings' => [
            'product_ids' => implode(',', $this->products), 'discount' => 10, 'who_pays' => 'shared', 'shop_share' => 25,
        ]]);
    }

    private function answer(string $door, string $key, string $decision, bool $refused = false): TestResponse
    {
        $answer = ['offer' => $key, 'decision' => $decision];
        $response = $door === self::APP
            ? $this->inTheApp('POST', 'platform-offers/answer', $answer)
            : $this->signedInToThePanel()->post(route('vendor.platform-offers.answer'), $answer);

        return $refused ? $response : ($door === self::APP ? $response->assertOk() : $response->assertRedirect()->assertSessionHasNoErrors());
    }

    /** @return array<string, array<string, mixed>> */
    private function offersInTheApp(): array
    {
        return collect($this->inTheApp('GET', 'platform-offers')->assertOk()->assertJsonPath('is_offered', true)->json('offers'))->keyBy('key')->all();
    }

    /** @param array<string, mixed> $data */
    private function inTheApp(string $method, string $uri, array $data = [], ?string $session = null): TestResponse
    {
        $this->app->forgetScopedInstances();
        $response = $this->inTheSellerApp($session ?? self::SELLER_APP_TOKEN, $method, $uri, $data);
        $this->flushHeaders();

        return $response;
    }

    private function signedInToThePanel(?int $staff = null): static
    {
        $this->app->forgetScopedInstances();
        $this->actingAs(Seller::findOrFail(self::TILL_SELLER), 'seller');

        return $this->withSession(['seller_staff_id' => $staff]);
    }
}
