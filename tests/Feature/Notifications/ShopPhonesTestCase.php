<?php

namespace Tests\Feature\Notifications;

use App\Events\OrderPlacedEvent;
use App\Events\RefundEvent;
use App\Http\Controllers\Admin\Notification\NotificationController;
use App\Http\Controllers\Admin\Product\ProductController;
use App\Http\Controllers\Admin\Vendor\VendorController;
use App\Http\Requests\Admin\NotificationRequest;
use App\Models\Admin;
use App\Models\NotificationMessage;
use App\Models\Order;
use App\Models\Seller;
use App\Models\SellerInsight;
use App\Models\Translation;
use App\Models\User;
use App\Services\Notification\BroadcastMarkets;
use App\Services\SellerIntelligence\SellerNotifier;
use App\Services\Storefront\StorefrontCatalog;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as PushRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Storefront\OrderNotificationTestCase;
use Tests\Support\BuildsSellerWithdrawSchema;
use Tests\Support\BuildsThePeopleOfAShop;
use Tests\Support\BuildsTheRestockRequestTables;

/**
 * Everything the platform tells a shop, each told the way the platform tells it: the notice the checkout raises for a new order, the refund event,
 * the customer app's chat and restock routes, and the administrator's handlers for a product, a withdrawal and an announcement.
 */
abstract class ShopPhonesTestCase extends OrderNotificationTestCase
{
    use BuildsSellerWithdrawSchema;
    use BuildsThePeopleOfAShop;
    use BuildsTheRestockRequestTables;

    protected const PRODUCT = 71;

    protected const WITHDRAWAL = 81;

    protected const NEW_ORDER_IN_ENGLISH = 'A new order %d is waiting';

    protected const NEW_ORDER_IN_ARABIC = 'طلب جديد %d في الانتظار';

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.mode' => 'live', 'audit.enabled' => true]);
        $this->buildTheShops();
        $this->buildWhatElseAShopIsToldOf();
        $this->switchStorefrontsOn(withTheirOwnCurrency: false);
        app(BroadcastMarkets::class)->flush();
    }

    protected function tearDown(): void
    {
        app(BroadcastMarkets::class)->flush();

        parent::tearDown();
    }

    private function buildWhatElseAShopIsToldOf(): void
    {
        Translation::create([
            'translationable_type' => NotificationMessage::class, 'locale' => 'sa', 'key' => 'message', 'value' => str_replace('%d', '{orderId}', self::NEW_ORDER_IN_ARABIC),
            'translationable_id' => NotificationMessage::where(['user_type' => 'seller', 'key' => 'new_order_message'])->value('id'),
        ]);

        foreach ([
            'message_from_customer' => 'You have a message',
            'product_request_approved_message' => 'Your product was approved',
            'product_request_rejected_message' => 'Your product was refused',
            'withdraw_request_status_message' => 'Your withdrawal was decided',
        ] as $key => $message) {
            NotificationMessage::create(['user_type' => 'seller', 'key' => $key, 'message' => $message, 'status' => 1]);
        }

        $this->buildTheRestockRequestTables();
        $this->createTheWithdrawalTables();
        Schema::create('seller_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->decimal('total_earning', 40, 20)->default(0);
            $table->decimal('withdrawn', 40, 20)->default(0);
            $table->decimal('pending_withdraw', 40, 20)->default(0);
            $table->timestamps();
        });
        Schema::table('delivery_men', static fn (Blueprint $table) => $table->unsignedBigInteger('seller_id')->nullable());
        Schema::create('deliveryman_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('delivery_man_id');
            $table->decimal('current_balance', 40, 20)->default(0);
            $table->decimal('cash_in_hand', 40, 20)->default(0);
            $table->timestamps();
        });
        Schema::create('chattings', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->text('message')->nullable();
            $table->json('attachment')->nullable();
            $table->boolean('sent_by_customer')->default(0);
            $table->boolean('seen_by_customer')->default(0);
            $table->boolean('seen_by_seller')->default(0);
            $table->string('notification_receiver')->nullable();
            $table->timestamps();
        });
        Schema::create('notifications', static function (Blueprint $table): void {
            $table->id();
            $table->string('sent_by')->default('system');
            $table->string('sent_to')->default('customer');
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('notification_count')->default(0);
            $table->string('image')->nullable();
            $table->boolean('status')->default(1);
            $table->json(BroadcastMarkets::COLUMN)->nullable();
            $table->timestamps();
        });
        // No migration of this repository creates it; the columns are the ones SellerNotifier writes.
        Schema::create('seller_notification_deliveries', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->string('topic');
            $table->string('severity');
            $table->string('title');
            $table->text('body')->nullable();
            $table->unsignedInteger('subject_count')->default(0);
            $table->string('action_key')->nullable();
            $table->json('action_params')->nullable();
            $table->string('digest_key')->unique();
            $table->string('status');
            $table->json('channels')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::table('products', static function (Blueprint $table): void {
            foreach (['choice_options', 'denied_note', 'thumbnail_storage_type'] as $column) {
                if (!Schema::hasColumn('products', $column)) {
                    $table->text($column)->nullable();
                }
            }
            if (!Schema::hasColumn('products', 'featured')) {
                $table->boolean('featured')->default(0);
            }
        });
    }

    // ---- what the shop is told of ----

    protected function anOrderIsPlaced(string $country = 'SA', int $orderId = self::SA_ORDER, int $sellerId = self::SHOP): Order
    {
        $order = $this->sellOrderIn(country: $country, orderId: $orderId, orderColumns: ['seller_id' => $sellerId, 'seller_is' => 'seller']);
        $this->switchStorefrontsOn(withTheirOwnCurrency: false);
        $this->theShopIsToldOfTheOrder($order);

        return $order;
    }

    /** The notices the checkout raises for a vendor's order, as it raises them. */
    protected function theShopIsToldOfTheOrder(Order $order): void
    {
        foreach (OrderManager::getGenerateOrderNotificationInfo(vendorType: 'seller', vendorId: $order->seller_id, order: $order, customer: 'offline') as $notice) {
            event(new OrderPlacedEvent(notification: $notice['notificationData']));
        }
    }

    protected function aRefundIsPaid(Order $order): void
    {
        event(new RefundEvent(status: 'refunded', order: $order, refund: ['id' => 5], orderDetails: null));
    }

    protected function aCustomerWrites(int $sellerId = self::SHOP): TestResponse
    {
        auth()->forgetGuards();

        return $this->asCustomer($this->aCustomer())->postJson('/api/v1/customer/chat/send-message/seller', ['id' => $sellerId, 'message' => 'Is it in stock?'])->assertOk();
    }

    private int $customers = 0;

    private function aCustomer(): User
    {
        return $this->makeCustomer(['email' => 'customer' . ++$this->customers . '@example.test']);
    }

    protected function insertTheShopsProduct(string $country = 'SA', int $requestStatus = 1): void
    {
        $this->insertCatalogProduct(id: self::PRODUCT, name: 'Vitamin C', country: $country);
        DB::table('products')->where('id', self::PRODUCT)->update([
            'added_by' => 'seller', 'user_id' => self::SHOP, 'request_status' => $requestStatus, 'choice_options' => '[]', 'thumbnail' => 'x.png', 'slug' => 'vitamin-c',
        ]);
        StorefrontCatalog::flush();
    }

    protected function theProductIsApproved(): void
    {
        app(ProductController::class)->approveStatus(Request::create('/admin/products/approve-status', 'POST', ['id' => self::PRODUCT]));
    }

    protected function aCustomerAsksForTheProductBack(string $country = 'SA'): TestResponse
    {
        auth()->forgetGuards();

        return $this->asCustomer($this->aCustomer())->withHeader('X-Storefront', $country)
            ->postJson('/api/v1/cart/product-restock-request', ['id' => self::PRODUCT])->assertOk()->assertJsonStructure(['topic']);
    }

    /** The administrator refuses a withdrawal, which hands the money back and tells the shop. */
    protected function aWithdrawalIsDecided(): void
    {
        DB::table('seller_wallets')->insert(['seller_id' => self::SHOP, 'total_earning' => 800, 'pending_withdraw' => 250]);
        DB::table('withdraw_requests')->insert(['id' => self::WITHDRAWAL, 'seller_id' => self::SHOP, 'amount' => 250, 'approved' => 0, 'withdrawal_method_fields' => '{}']);
        $request = Request::create('/admin/vendors/withdraw-status/' . self::WITHDRAWAL, 'POST', ['approved' => 2, 'note' => 'not now']);
        $this->app->instance('request', $request);

        app(VendorController::class)->withdrawStatus($request, self::WITHDRAWAL);
    }

    /** @param list<string> $markets */
    protected function theShopsAreAddressed(array $markets = []): void
    {
        $this->actingAs((new Admin())->forceFill(['id' => 1, 'admin_role_id' => 1, 'name' => 'Master Admin']), 'admin');
        $request = NotificationRequest::create('/admin/notification/index', 'POST', ['title' => 'News', 'description' => 'For the shops', 'storefront_countries' => $markets]);
        $request->setUserResolver(static fn () => auth('admin')->user());
        $this->app->instance('request', $request);

        app(NotificationController::class)->add($request);
    }

    /** What the detectors found about the shop is announced, one notice for each kind. */
    protected function thePlatformNotices(string $type, string $category, ?string $entityType = null, ?int $entityId = null): void
    {
        app(SellerNotifier::class)->announceInsights(seller: Seller::findOrFail(self::SHOP), insights: collect([(new SellerInsight())->forceFill([
            'seller_id' => self::SHOP, 'type' => $type, 'category' => $category, 'severity' => SellerInsight::SEVERITY_HIGH, 'entity_type' => $entityType, 'entity_id' => $entityId,
        ])]));
    }

    /** Firebase refuses one phone and answers every other as usual. */
    protected function thePushServiceRefuses(string $phone, int $status, string $code): void
    {
        Http::swap(new Factory());
        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'minted-access-token']),
            'fcm.googleapis.com/*' => static fn (PushRequest $request) => ($request['message']['token'] ?? null) === $phone
                ? Http::response(['error' => ['code' => $status, 'details' => [['errorCode' => $code]]]], $status)
                : Http::response(['name' => 'projects/lavkoo-test/messages/1']),
        ]);
        $this->forgetWhatRang();
    }
}
