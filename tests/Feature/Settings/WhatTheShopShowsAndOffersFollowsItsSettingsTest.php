<?php

namespace Tests\Feature\Settings;

use App\Models\Product;
use App\Models\Shop;
use App\Providers\AppServiceProvider;
use App\Services\Analytics\AnalyticsEvent;
use App\Services\Storefront\BoughtTogetherService;
use App\Services\DeepLink\AppLinkService;
use App\Services\Documents\PaperLogo;
use App\Services\RecaptchaService;
use App\Services\Storefront\ProductPageSignalsService;
use App\Services\Telemetry\SystemHealthService;
use App\Traits\FileManagerTrait;
use App\Utils\Helpers;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/**
 * What the shop shows and offers follows the setting the operator saved: every case holds one setting at one value and then at another, and
 * reads the difference where it is met.
 */
class WhatTheShopShowsAndOffersFollowsItsSettingsTest extends TestCase
{
    use OpensTheWholeShop, SetsAnOperatingRule;

    private const HEADER = ['Authorization' => 'Bearer the-token-the-app-holds'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->readsAMissingColumnOnPurpose('whereJsonContains() on SQLite reads "json_each"."value", which no table declares');
        Storage::fake('public');
        foreach (['one.png', 'two.png'] as $file) {
            Storage::disk('public')->put("company/$file", 'a picture');
        }
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    public function test_a_phone_is_offered_the_app_beside_the_logo_the_operator_chose_for_phones(): void
    {
        $this->operatingRule(key: 'app_deep_link', value: ['android_package_name' => 'app.example', 'playstore_redirect_url' => 'https://play.example/one']);
        foreach (['one.png', 'two.png'] as $file) {
            $this->operatingRule(key: 'company_mobile_logo', value: ['image_name' => $file, 'storage' => 'public']);
            (new AppServiceProvider($this->app))->boot();
            $page = (string) $this->get('/', ['User-Agent' => 'Mozilla/5.0 (Linux; Android 14) Mobile'])->assertOk()->getContent();
            preg_match('~id="app-banner".*?<img[^>]*src="([^"]+)"~s', $page, $found);
            $shown[] = basename($found[1] ?? '');
        }

        $this->assertSame(['one.png', 'two.png'], $shown);
    }

    public function test_the_shop_of_the_platform_is_opened_with_the_banners_the_operator_chose(): void
    {
        foreach (['one.png', 'two.png'] as $file) {
            DB::table('shops')->where('author_type', 'admin')->delete();
            $this->operatingRule(key: 'offer_banner', value: ['image_name' => $file, 'storage' => 'public']);
            $this->operatingRule(key: 'bottom_banner', value: ['image_name' => "bottom-$file", 'storage' => 'public']);
            Helpers::createDefaultShop();
            $shown[] = array_values(Shop::where('author_type', 'admin')->first()->only(['offer_banner', 'bottom_banner']));
        }

        $this->assertSame([['one.png', 'bottom-one.png'], ['two.png', 'bottom-two.png']], $shown);
    }

    public function test_a_document_carries_the_logo_the_operator_chose_for_paper(): void
    {
        $this->operatingRule(key: 'invoice_settings', value: ['invoice_logo_status' => 1, 'invoice_logo_type' => 'default']);
        foreach (['one.png', 'two.png'] as $file) {
            $this->operatingRule(key: 'company_web_logo_png', value: ['image_name' => $file, 'storage' => 'public']);
            $shown[] = basename((string) PaperLogo::path());
        }
        $this->operatingRule(key: 'invoice_settings', value: ['invoice_logo_status' => 1, 'invoice_logo_type' => 'custom', 'image' => ['image_name' => 'one.png', 'storage' => 'public']]);
        $shown[] = basename((string) PaperLogo::path());
        $this->operatingRule(key: 'invoice_settings', value: ['invoice_logo_status' => 0]);
        $shown[] = PaperLogo::path();

        $this->assertSame(['one.png', 'two.png', 'one.png', null], $shown);
    }

    public function test_how_many_look_at_a_product_is_said_only_when_switched_on(): void
    {
        $this->operatingRule(key: 'analytics_enabled', value: true);
        foreach (['one', 'two', 'three'] as $visitor) {
            $this->shop->row('analytics_events', WholeShop::CUSTOMER, [
                'name' => AnalyticsEvent::PRODUCT_VIEWED, 'entity_type' => 'product', 'entity_id' => (string) WholeShop::PRODUCT, 'visitor_id' => $visitor,
                'is_bot' => 0, 'is_internal' => 0, 'occurred_at' => now()->subMinute(),
            ]);
        }
        foreach ([0, 1] as $on) {
            $this->operatingRule(key: 'product_live_viewers_status', value: $on);
            $said[] = app(ProductPageSignalsService::class)->liveViewers(product: Product::find(WholeShop::PRODUCT));
        }

        $this->assertSame([null, 3], $said);
    }

    public function test_what_others_bought_with_it_fills_the_places_left_only_while_the_operator_lets_it(): void
    {
        DB::table('order_details')->delete();
        foreach (DB::table('orders')->take(2)->pluck('id') as $order) {
            foreach ([WholeShop::PRODUCT, WholeShop::OTHER_PRODUCT] as $product) {
                $this->shop->row('order_details', WholeShop::CUSTOMER, ['order_id' => $order, 'product_id' => $product]);
            }
        }
        foreach ([0, 1] as $fill) {
            $this->operatingRule(key: 'bought_together_auto_fill', value: $fill);
            $shown[] = app(BoughtTogetherService::class)->for(Product::find(WholeShop::PRODUCT))->pluck('id')->all();
        }

        $this->assertSame([[], [WholeShop::OTHER_PRODUCT]], $shown);
    }

    public function test_as_many_products_stand_beside_a_product_as_the_operator_says(): void
    {
        $picked = [];
        foreach (range(21, 25) as $id) {
            DB::table('products')->insert(['id' => $id, 'slug' => "lamp-$id", 'code' => "CODE$id"] + (array) DB::table('products')->find(WholeShop::PRODUCT));
            $picked[] = $id;
        }
        $product = Product::find(WholeShop::PRODUCT);
        $product->bought_together_ids = implode(',', $picked);
        foreach ([2, 4] as $most) {
            $this->operatingRule(key: 'bought_together_limit', value: $most);
            $shown[] = app(BoughtTogetherService::class)->for($product)->count();
        }

        $this->assertSame([2, 4], $shown);
    }

    public function test_the_apps_are_sent_to_the_store_pages_of_the_operator(): void
    {
        foreach (['one', 'two'] as $page) {
            $this->operatingRule(key: 'app_deep_link', value: ['playstore_redirect_url' => "https://play.example/$page", 'app_store_redirect_url' => "https://apple.example/$page"]);
            $links = $this->app->build(AppLinkService::class);
            $told[] = [$links->storeUrl(platform: AppLinkService::PLATFORM_ANDROID), $links->storeUrl(platform: AppLinkService::PLATFORM_IOS)];
        }

        $this->assertSame([['https://play.example/one', 'https://apple.example/one'], ['https://play.example/two', 'https://apple.example/two']], $told);
    }

    public function test_the_map_is_asked_with_the_keys_of_the_operator(): void
    {
        Http::fake(['places.googleapis.com/*' => Http::response(['suggestions' => []])]);
        $this->signIn();
        foreach (['one', 'two'] as $word) {
            $this->operatingRule(key: 'map_api_key_server', value: "server-key-$word");
            $this->operatingRule(key: 'map_api_key', value: "page-key-$word");
            $this->getJson('/api/v1/mapapi/place-api-autocomplete?search_text=Riyadh', self::HEADER)->assertOk();
            Http::assertSent(static fn (Request $request): bool => $request->hasHeader('X-Goog-Api-Key', "server-key-$word"));
            $this->get('/account-address')->assertOk()->assertSee("maps.googleapis.com/maps/api/js?key=page-key-$word", false);
        }
    }

    public function test_an_address_asks_for_the_postal_code_only_where_the_operator_says_so(): void
    {
        $this->signIn();
        foreach ([1, 0] as $value) {
            $this->operatingRule(key: 'zip_code_field_status', value: $value);
            preg_match('~lk-address__zip (d-none|)"(?=(?:(?!lk-address__zip).)*?name="zip")~s', (string) $this->get('/account-address')->assertOk()->getContent(), $found);
            $hidden[] = $found[1] ?? 'no such field';
        }

        $this->assertSame(['', 'd-none'], $hidden);
    }

    public function test_the_files_go_to_the_bucket_of_the_operator(): void
    {
        $this->operatingRule(key: 'storage_connection_type', value: 's3');
        $files = new class { use FileManagerTrait; };
        foreach (['one', 'two'] as $bucket) {
            $this->operatingRule(key: 'storage_connection_s3_credential', value: ['driver' => 's3', 'key' => 'k', 'secret' => 's', 'region' => 'r', 'bucket' => $bucket, 'url' => '', 'endpoint' => '']);
            $files->setStorageConnectionEnvironment();
            $used[] = config('filesystems.disks.s3.bucket');
        }

        $this->assertSame(['one', 'two'], $used);
    }

    public function test_the_health_page_knows_the_last_run_of_the_scheduler(): void
    {
        foreach ([2, 30] as $minutesAgo) {
            $this->operatingRule(key: 'scheduler_last_run_at', value: now()->subMinutes($minutesAgo)->toDateTimeString());
            $runs[] = app(SystemHealthService::class)->snapshot()['services']['scheduler_ok'];
        }

        $this->assertSame([true, false], $runs);
    }

    public function test_the_test_of_a_robot_is_asked_for_with_the_keys_of_the_operator(): void
    {
        Http::fake(['www.google.com/*' => Http::response(['success' => true, 'score' => 0.99, 'action' => 'login'])]);
        foreach ([[0, 'one'], [1, 'one'], [1, 'two']] as [$on, $word]) {
            $this->operatingRule(key: 'recaptcha', value: ['status' => $on, 'site_key' => 'the-site-key', 'secret_key' => "secret-$word"]);
            $asked[] = RecaptchaService::isEnforced();
            RecaptchaService::verify(token: "token-$on-$word", action: 'login');
            Http::assertSent(static fn (Request $request): bool => $request['secret'] === "secret-$word" && $request['response'] === "token-$on-$word");
        }

        $this->assertSame([false, true, true], $asked);
    }

    public function test_a_friend_who_was_sent_gets_the_discount_the_operator_set(): void
    {
        DB::table('users')->where('id', WholeShop::STRANGER_ID)->update(['referral_code' => 'SENTBY']);
        $given = [];
        foreach ([[0, 7], [1, 7], [1, 11]] as $try => [$on, $amount]) {
            $this->operatingRule(key: 'ref_earning_customer', value: ['ref_earning_discount_status' => $on, 'discount_amount' => $amount, 'discount_type' => 'flat', 'validity' => 3, 'validity_type' => 'day']);
            $this->postJson('/api/v1/auth/register', ['f_name' => 'A', 'l_name' => 'Friend', 'email' => "friend-$try@example.test", 'phone' => "+96650000010$try", 'password' => 'a-long-Passw0rd!', 'referral_code' => 'SENTBY']);
            $friend = DB::table('users')->where('email', "friend-$try@example.test")->value('id');
            $this->assertNotNull($friend);
            $given[] = DB::table('referral_customers')->where('user_id', $friend)->value('customer_discount_amount');
        }

        $this->assertSame([null, 7.0, 11.0], array_map(static fn (mixed $amount): ?float => $amount === null ? null : (float) $amount, $given));
    }

    public function test_an_account_is_closed_for_a_while_after_as_many_wrong_passwords_as_the_operator_says(): void
    {
        foreach ([1, 3] as $most) {
            $this->operatingRule(key: 'maximum_login_hit', value: $most);
            $this->theAccountIs(['login_hit_count' => 0, 'is_temp_blocked' => 0, 'temp_block_time' => null]);
            $answers[] = array_map(fn (): string => $this->signInWith(password: 'not-the-password'), range(1, 2));
        }

        $this->assertSame([['invalid_credentials', 'login_temp_blocked'], ['invalid_credentials', 'invalid_credentials']], $answers);
    }

    public function test_an_account_stays_closed_for_the_seconds_the_operator_says(): void
    {
        foreach ([600, 60] as $seconds) {
            $this->operatingRule(key: 'temporary_login_block_time', value: $seconds);
            $this->theAccountIs(['is_temp_blocked' => 1, 'temp_block_time' => now()->subSeconds(200)]);
            $answers[] = $this->signInWith(password: 'not-the-password');
        }

        $this->assertSame(['login_block_time', 'invalid_credentials'], $answers);
    }

    private function theAccountIs(array $state): void
    {
        DB::table('users')->where('id', WholeShop::CUSTOMER_ID)->update($state + ['email' => 'the-customer@example.test', 'is_active' => 1]);
    }

    private function signInWith(string $password): string
    {
        return (string) $this->postJson('/api/v1/auth/login', ['email_or_phone' => 'the-customer@example.test', 'password' => $password, 'type' => 'email'])->json('errors.0.code');
    }
}
