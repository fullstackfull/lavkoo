<?php

namespace Tests\Feature\Notifications;

use App\Events\ChattingEvent;
use App\Http\Controllers\Admin\Notification\PushNotificationSettingsController;
use App\Models\NotificationMessage;
use App\Models\RestockProduct;
use App\Models\Seller;
use App\Models\SellerInsight;
use App\Services\ProductService;
use App\Services\PushNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Mockery\MockInterface;
use Symfony\Component\Process\Process;

/**
 * A browser puts a notice away at a tap and opens the page the message names for browsers; where it names none, nothing opens. The apps read nothing of that part:
 * they open what the data names, and that data is what they have always been sent.
 */
class ATapOnANoticeInTheBrowserOpensItsPageTest extends ShopPhonesTestCase
{
    private const SITE = 'https://shop.example';

    /** Stands in for public/, so that a test says itself whether the look of the shop has an icon. */
    private string $servedFolder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->servedFolder = storage_path('framework/testing/a-look-' . uniqid());
        $this->app->usePublicPath($this->servedFolder);
        Storage::fake('public');
        $this->serveTheSiteAt(self::SITE);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->servedFolder);

        parent::tearDown();
    }

    public function test_a_notice_to_the_people_of_a_shop_opens_the_page_of_their_panel_it_speaks_of(): void
    {
        $order = $this->everythingAShopIsToldOf();

        $this->assertSame([
            "/vendor/orders/details/{$order->id}",
            '/vendor/refund/details/5',
            '/vendor/messages/index/customer',
            '/vendor/messages/index/delivery-man',
            '/vendor/products/list/approved',
            '/vendor/products/request-restock-list',
            '/vendor/business-settings/withdraw/index',
            '/vendor/issues',
        ], array_map(static fn (array $message): string => str_replace(self::SITE, '', $message['webpush']['fcm_options']['link']), $this->messages()));

        foreach ($this->messages() as $message) {
            $this->assertNotContains($message['webpush']['fcm_options']['link'], $message['data'], 'the app is told something it was not told before');
        }
    }

    public function test_an_offer_opens_the_shop_of_its_market_and_a_product_that_is_back_opens_itself(): void
    {
        config(['gcc.storefronts.paths.enabled' => true, 'gcc.storefronts.queues.market_from_record' => true]);
        $this->insertTheShopsProduct(country: 'KW');

        $this->theShopsAreAddressed(markets: ['SA']);
        $this->theShopsAreAddressed(markets: ['KW']);
        app(ProductService::class)->sendRestockProductNotification(restockRequest: $this->aRequestForTheProduct(), type: 'restocked');

        $this->assertSame([self::SITE, self::SITE . '/kw', self::SITE . '/kw/product/vitamin-c'], array_map(static fn (array $message): string => $message['webpush']['fcm_options']['link'], $this->messages()));
    }

    /** The push service refuses a message whose page is not an https one, and with it the part of the phones. */
    public function test_a_site_without_https_sends_the_message_the_phones_have_always_had(): void
    {
        $this->serveTheSiteAt('http://shop.example');

        $this->everythingAShopIsToldOf();
        $this->theShopsAreAddressed();
        app(ProductService::class)->sendRestockProductNotification(restockRequest: $this->aRequestForTheProduct(), type: 'restocked');

        $this->assertNotEmpty($this->messages());
        foreach ($this->messages() as $message) {
            $this->assertArrayNotHasKey('webpush', $message);
        }
    }

    public function test_the_picture_beside_the_words_is_the_one_of_the_shop(): void
    {
        $this->assertNull($this->iconOfTheNextOffer());

        Storage::disk('public')->put('company/fav.png', 'a picture');
        DB::table('business_settings')->insert(['type' => 'company_fav_icon', 'value' => json_encode(['image_name' => 'fav.png', 'storage' => 'public'])]);
        clearWebConfigCacheKeys();
        $this->assertStringEndsWith('/company/fav.png', (string) $this->iconOfTheNextOffer());

        File::ensureDirectoryExists($this->servedFolder . '/assets/lavkoo/brand');
        File::put($this->servedFolder . '/assets/lavkoo/brand/app-icon.png', 'a picture');
        $this->assertSame(dynamicAsset('public/assets/lavkoo/brand/app-icon.png'), $this->iconOfTheNextOffer());
    }

    /** The notice of a maintenance carries no words of its own for the browser: the script the panel writes shows it. */
    public function test_a_notice_the_browser_words_itself_shows_the_picture_too(): void
    {
        if ((new Process(['node', '--version']))->run() !== 0) {
            $this->markTestSkipped('node is not installed');
        }

        File::ensureDirectoryExists($this->servedFolder . '/assets/lavkoo/brand');
        File::put($this->servedFolder . '/assets/lavkoo/brand/app-icon.png', 'a picture');
        $written = [];
        $this->partialMock(PushNotificationService::class, static function (MockInterface $service) use (&$written): void {
            $service->shouldReceive('firebaseConfigFileGenerate')->once()->andReturnUsing(static function (array $config) use (&$written): void {
                $written = $config;
            });
        });

        app(PushNotificationSettingsController::class)->getFirebaseConfigurationUpdate(new Request(['apiKey' => 'key', 'push_notification_key' => '{}']));

        $browser = new Process(['node', '-e', <<<'JS'
            let show, shown;
            require('vm').runInNewContext(process.argv[1], {
                importScripts() {}, self: { registration: { showNotification: (title, options) => { shown = { title, ...options }; } } },
                firebase: { initializeApp() {}, messaging: () => ({ setBackgroundMessageHandler: (handler) => { show = handler; } }) },
            });
            show({ data: { title: 'Back soon' } });
            process.stdout.write(JSON.stringify(shown));
            JS, (new PushNotificationService())->firebaseServiceWorkerScript(config: $written)]);
        $browser->mustRun();

        $notice = json_decode($browser->getOutput());
        $this->assertSame(['Back soon', dynamicAsset('public/assets/lavkoo/brand/app-icon.png')], [$notice->title, $notice->icon]);
        $this->assertStringNotContainsString('icon', (string) DB::table('business_settings')->where('type', 'fcm_credentials')->value('value'), 'the picture is kept among the keys');
    }

    private function serveTheSiteAt(string $address): void
    {
        URL::forceRootUrl($address);
        URL::forceScheme(parse_url($address, PHP_URL_SCHEME));
    }

    private function everythingAShopIsToldOf(): object
    {
        $this->insertTheShopsProduct(requestStatus: 0);
        $this->giveEachPersonPhonesOfTheirOwn();
        $this->registerThePhone(self::OWNER, self::OWNERS_PHONE)->assertOk();
        NotificationMessage::create(['user_type' => 'seller', 'key' => 'message_from_delivery_man', 'message' => 'The rider writes', 'status' => 1]);

        $order = $this->anOrderIsPlaced();
        $this->aRefundIsPaid($order);
        $this->aCustomerWrites();
        event(new ChattingEvent(key: 'message_from_delivery_man', type: 'seller', userData: Seller::findOrFail(self::SHOP), messageForm: (object) ['f_name' => 'Ali', 'shop' => null]));
        $this->theProductIsApproved();
        $this->aCustomerAsksForTheProductBack();
        $this->aWithdrawalIsDecided();
        $this->thePlatformNotices(type: 'LATE_ORDERS', category: SellerInsight::CATEGORY_ORDERS);

        return $order;
    }

    private function aRequestForTheProduct(): RestockProduct
    {
        return RestockProduct::with('product')->findOrFail(DB::table('restock_products')->insertGetId(['product_id' => self::PRODUCT]));
    }

    private function iconOfTheNextOffer(): ?string
    {
        $this->theShopsAreAddressed(markets: ['SA']);
        $messages = $this->messages();

        return end($messages)['webpush']['notification']['icon'] ?? null;
    }

    /** @return list<array<string, mixed>> what the push service was given */
    private function messages(): array
    {
        return array_map(static fn ($push): array => $push['message'], $this->pushesSent());
    }
}
