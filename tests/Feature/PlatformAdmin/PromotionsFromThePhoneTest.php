<?php

namespace Tests\Feature\PlatformAdmin;

use App\Models\Coupon;
use App\Models\ExperienceCampaign;
use App\Models\User;
use App\Services\PlatformAdmin\Management\PlatformBanners;
use App\Services\PlatformAdmin\Management\PlatformCampaignDrafts;
use App\Services\PlatformAdmin\Management\PlatformCouponDrafts;
use App\Services\Storefront\StorefrontResolver;
use App\Services\Storefront\StorefrontVisibility;
use App\Services\Theme\ThemeBannerLink;
use App\Utils\OrderManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsDailyManagementWorld;
use Tests\Support\DoesDailyManagement;

/**
 * Banners, coupon drafts and campaign drafts from the phone (F-036).
 *
 * Three rules are held here. A banner that also runs in a market this operator does not see is read and not changed. A coupon made here is switched off
 * and gives no discount to anybody until somebody at the panel switches it on. A campaign made here is a draft that changes no page.
 */
class PromotionsFromThePhoneTest extends PlatformAdminTestCase
{
    use BuildsDailyManagementWorld;
    use DoesDailyManagement;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->buildDailyManagementWorld();
        DB::table('coupons')->where('id', self::COUPON)->delete();
        $this->token = $this->operator()['token'];
    }

    public function test_the_banners_of_a_market_are_its_own_and_the_ones_of_every_market_without_the_pictures_of_a_theme(): void
    {
        $this->giveBanner(id: 71, markets: ['SA']);
        $this->giveBanner(id: 72, markets: []);
        $this->giveBanner(id: 73, markets: ['KW'], type: ThemeBannerLink::THEME_BANNER_TYPE);

        $answer = $this->read(token: $this->token, path: 'banners')->assertOk();

        $this->assertSame([72 => false, self::BANNER => true], array_column($answer->json('data'), 'may_change', 'id'));
        $this->assertContains('Main Banner', $answer->json('meta.places'));
        $this->assertNotContains(ThemeBannerLink::THEME_BANNER_TYPE, $answer->json('meta.places'));
        foreach ([71, 73] as $notOfThisList) {
            $this->send(token: $this->token, path: "banners/{$notOfThisList}/words", body: ['title' => 'Mine'])->assertNotFound()->assertJsonPath('errors.0.code', 'banner_not_found');
        }
    }

    public function test_a_banner_that_also_runs_in_a_market_the_operator_does_not_see_is_not_changed_and_an_operator_of_both_changes_it(): void
    {
        $this->giveBanner(id: 74, markets: ['KW', 'SA']);
        $both = $this->operator(countries: ['KW', 'SA'])['token'];

        foreach (['words' => ['title' => 'Other words'], 'visibility' => ['state' => 'shown']] as $act => $body) {
            $this->send(token: $this->token, path: "banners/74/{$act}", body: $body)->assertConflict()->assertJsonPath('errors.0.reason', PlatformBanners::ALSO_ELSEWHERE);
        }
        $this->assertSame(['Banner 74', 0], [DB::table('banners')->where('id', 74)->value('title'), (int) DB::table('banners')->where('id', 74)->value('published')]);

        $this->send(token: $both, path: 'banners/74/words', body: ['title' => 'Other words'])->assertOk();
        $this->assertSame('Other words', DB::table('banners')->where('id', 74)->value('title'));
    }

    public function test_only_the_words_that_are_named_change_and_a_banner_is_shown_and_hidden(): void
    {
        $this->send(token: $this->token, path: 'banners/' . self::BANNER . '/words', body: ['sub_title' => 'All week', 'published' => 1, 'url' => 'https://evil.example/'])->assertOk();
        $row = DB::table('banners')->find(self::BANNER);
        $this->assertSame(['Banner 70', 'All week', 'https://example.test/offer', 0], [$row->title, $row->sub_title, $row->url, (int) $row->published]);
        $this->send(token: $this->token, path: 'banners/' . self::BANNER . '/words', body: ['published' => 1])->assertStatus(422);

        foreach (['shown' => 1, 'hidden' => 0] as $state => $published) {
            $this->send(token: $this->token, path: 'banners/' . self::BANNER . '/visibility', body: ['state' => $state])->assertOk()->assertJsonPath('data.state', $state);
            $this->assertSame($published, (int) DB::table('banners')->where('id', self::BANNER)->value('published'));
        }
    }

    public function test_a_new_banner_is_hidden_and_of_this_market_alone(): void
    {
        $id = $this->send(token: $this->token, path: 'banners', body: ['published' => 1] + $this->requestOfTheAct(act: 'banners.draft')['body'])
            ->assertOk()->assertJsonPath('data.state', 'hidden')->json('data.id');

        $this->assertSame(0, (int) DB::table('banners')->where('id', $id)->value('published'));
        $this->assertSame(['KW'], StorefrontVisibility::reachOf(entityType: StorefrontVisibility::BANNER, entityId: $id));
    }

    /** Popups are one to the whole site: showing one stands another down, which is another market's when the operator does not see every market. */
    public function test_a_popup_is_shown_only_by_an_operator_who_sees_every_market(): void
    {
        $this->giveBanner(id: 75, markets: ['KW'], type: 'Popup Banner');

        $this->send(token: $this->token, path: 'banners/75/visibility', body: ['state' => 'shown'])->assertConflict()->assertJsonPath('errors.0.reason', PlatformBanners::POPUP_REPLACES_ANOTHER);
        $this->assertSame(0, (int) DB::table('banners')->where('id', 75)->value('published'));

        $this->send(token: $this->operator(countries: null)['token'], path: 'banners/75/visibility', body: ['state' => 'shown'])->assertOk();
        $this->assertSame(1, (int) DB::table('banners')->where('id', 75)->value('published'));
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function newBannersThatAreRefused(): array
    {
        return [
            'a link that runs a script' => [['url' => 'javascript:alert(1)'], 'url'],
            'a place of a theme' => [['place' => ThemeBannerLink::THEME_BANNER_TYPE], 'place'],
            'no picture' => [['picture' => null], 'picture'],
        ];
    }

    /** @param array<string, mixed> $wrong */
    #[DataProvider('newBannersThatAreRefused')]
    public function test_a_new_banner_that_does_not_say_what_it_should_is_refused(array $wrong, string $field): void
    {
        $refused = $this->send(token: $this->token, path: 'banners', body: $wrong + $this->requestOfTheAct(act: 'banners.draft')['body'])->assertStatus(422);

        $this->assertArrayHasKey($field, $refused->json('errors.0.fields'));
        $this->assertSame(1, DB::table('banners')->count());
    }

    /** THE RULE THIS PART STANDS ON: the customer who types the code is answered as if there were no such coupon, until the panel switches it on. */
    public function test_a_coupon_draft_gives_no_discount_until_it_is_switched_on_at_the_panel(): void
    {
        $this->send(token: $this->token, path: 'coupon-drafts', body: ['status' => 1] + $this->couponOfTheForm())->assertOk()->assertJsonPath('data.state', 'draft');
        $this->assertSame(0, (int) DB::table('coupons')->value('status'));

        $whileItIsADraft = $this->tryTheCoupon();
        DB::table('coupons')->update(['status' => 1]);
        $onceItIsOn = $this->tryTheCoupon();

        $this->assertSame(translate('invalid_coupon'), $whileItIsADraft['messages']);
        $this->assertNotSame(translate('invalid_coupon'), $onceItIsOn['messages'], 'the same code is known once it is on, so it is the draft that was refused');
    }

    public function test_a_coupon_draft_is_the_platforms_for_everybody_in_the_money_of_its_market(): void
    {
        DB::table('business_settings')->insert(['type' => 'currency_model', 'value' => 'multi_currency']);
        // `exchangeRate()` asks for 'usd'; MySQL finds 'USD' by it and SQLite does not.
        DB::table('currencies')->insert(['id' => 3, 'name' => 'US dollar', 'code' => 'usd', 'symbol' => '$', 'exchange_rate' => 0.27, 'status' => 1]);
        Cache::flush();
        $this->send(token: $this->token, path: 'coupon-drafts', body: ['added_by' => 'seller', 'customer_id' => 9, 'coupon_type' => 'first_order', 'storefront_country' => 'SA'] + $this->couponOfTheForm())->assertOk();

        $coupon = DB::table('coupons')->first();
        $this->assertSame(['admin', null, 0, 'discount_on_purchase', 'inhouse', 'KW'], [$coupon->added_by, $coupon->seller_id, (int) $coupon->customer_id, $coupon->coupon_type, $coupon->coupon_bearer, $coupon->storefront_country]);
        $this->assertSame([5.0, 10.0, 3.0], [(float) $coupon->min_purchase, (float) $coupon->discount, (float) $coupon->max_discount], 'dinars, as the site of Kuwait reads them');
        $this->assertSame(['SPRING10'], array_column($this->read(token: $this->token, path: 'coupon-drafts')->json('data'), 'code'), 'and the list it is in');
    }

    public function test_the_list_holds_the_platforms_drafts_of_one_market_and_no_coupon_that_is_on(): void
    {
        foreach (['KW1' => ['KW', 0, 'admin'], 'KW2' => ['KW', 1, 'admin'], 'SA1' => ['SA', 0, 'admin'], 'SELLER' => ['KW', 0, 'seller']] as $code => [$market, $status, $by]) {
            Coupon::query()->forceCreate(['code' => $code, 'title' => $code, 'status' => $status, 'added_by' => $by, 'coupon_type' => 'discount_on_purchase', 'discount_type' => 'amount', 'storefront_country' => $market, 'start_date' => now(), 'expire_date' => now()]);
        }

        $this->assertSame(['KW1'], array_column($this->read(token: $this->token, path: 'coupon-drafts')->assertOk()->json('data'), 'code'));
    }

    /** @return array<string, array{0: array<string, mixed>, 1: int}> */
    public static function couponsThatAreRefused(): array
    {
        return [
            'more than the whole price' => [['discount' => 120], 409],
            'an amount above what it is taken from' => [['discount_type' => 'amount', 'discount' => 9], 409],
            'nothing' => [['discount' => 0], 422],
            'below nothing' => [['discount' => -5], 422],
            'ends before it starts' => [['expire_date' => '2020-01-01'], 422],
            'a code with a space' => [['code' => 'SPRING 10'], 422],
            'no limit to a customer' => [['limit' => 0], 422],
            'a kind of discount nobody has' => [['discount_type' => 'free_delivery'], 422],
        ];
    }

    /** @param array<string, mixed> $wrong */
    #[DataProvider('couponsThatAreRefused')]
    public function test_a_coupon_whose_figures_the_panel_would_refuse_is_refused(array $wrong, int $status): void
    {
        $this->send(token: $this->token, path: 'coupon-drafts', body: $wrong + $this->couponOfTheForm())->assertStatus($status);

        $this->assertSame(0, DB::table('coupons')->count());
    }

    public function test_a_campaign_draft_changes_no_page_and_runs_in_its_market_alone(): void
    {
        $body = $this->requestOfTheAct(act: 'campaign_drafts.write')['body'];
        $id = $this->send(token: $this->token, path: 'campaign-drafts', body: ['status' => 'active', 'overrides' => [['slot' => 'top']]] + $body)->assertOk()->assertJsonPath('data.state', 'draft')->json('data.id');

        $campaign = ExperienceCampaign::query()->findOrFail($id);
        $this->assertSame([ExperienceCampaign::STATUS_DRAFT, []], [$campaign->status, $campaign->overrides]);
        $this->assertSame(['KW'], StorefrontVisibility::reachOf(entityType: ExperienceCampaign::STOREFRONT_ENTITY_TYPE, entityId: $id));
        $this->assertSame([$id], array_column($this->read(token: $this->token, path: 'campaign-drafts')->assertOk()->json('data'), 'id'));
        $this->assertSame([], $this->read(token: $this->operator(countries: ['SA'])['token'], path: 'campaign-drafts', query: ['market' => 'SA'])->assertOk()->json('data'));
        $this->send(token: $this->token, path: 'campaign-drafts', body: ['page' => 'nowhere'] + $body)->assertStatus(422);
        $this->send(token: $this->token, path: 'campaign-drafts', body: ['ends_at' => '2020-01-01'] + $body)->assertStatus(422);
    }

    /** While the platform does not keep a kind of thing apart by market, what is made here would be every market's: it is refused and the reason is said. */
    public function test_nothing_is_made_for_one_market_while_the_markets_are_not_kept_apart(): void
    {
        config(['gcc.storefronts.currency.enabled' => false]);
        $this->send(token: $this->token, path: 'coupon-drafts', body: $this->couponOfTheForm())->assertConflict()->assertJsonPath('errors.0.reason', PlatformCouponDrafts::MARKETS_ARE_NOT_APART);

        DB::statement('DROP TABLE storefront_entity_visibility');
        StorefrontVisibility::flush();
        $this->send(token: $this->token, path: 'banners', body: $this->requestOfTheAct(act: 'banners.draft')['body'])->assertConflict()->assertJsonPath('errors.0.reason', PlatformBanners::MARKETS_ARE_NOT_APART);
        $this->send(token: $this->token, path: 'campaign-drafts', body: $this->requestOfTheAct(act: 'campaign_drafts.write')['body'])->assertConflict()->assertJsonPath('errors.0.reason', PlatformCampaignDrafts::MARKETS_ARE_NOT_APART);
        $this->assertSame([0, 1, 0], [DB::table('coupons')->count(), DB::table('banners')->count(), DB::table('experience_campaigns')->count()]);
    }

    /** @return array<string, mixed> */
    private function tryTheCoupon(): array
    {
        $request = Request::create('/');
        $request->setUserResolver(static fn (): User => (new User())->forceFill(['id' => 77]));

        return StorefrontResolver::fromConfig()->contextOfRecordedCountry(countryCode: 'KW')
            ->serve(callback: static fn (): array => OrderManager::getTotalCouponAmount(request: $request, couponCode: 'SPRING10'));
    }
}
