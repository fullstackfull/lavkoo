<?php

namespace Tests\Support;

use App\Exports\DeliveryManOrderHistory;
use App\Exports\DeliveryManWithdrawRequestExport;
use App\Http\Controllers\Admin\Deliveryman\DeliveryManCashCollectController;
use App\Http\Controllers\Admin\Deliveryman\DeliveryManController;
use App\Http\Controllers\Admin\Deliveryman\DeliverymanWithdrawController;
use App\Http\Controllers\Vendor\DeliveryMan\DeliveryManWalletController;
use App\Http\Requests\Admin\DeliveryManCashCollectRequest;
use App\Http\Requests\Vendor\DeliveryManWalletRequest;
use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\Seller;
use App\Models\WithdrawRequest;
use App\Services\DeliveryManService;
use App\Services\DeliveryManWalletService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestResponse;

/**
 * A rider of one shop with a Saudi order and a Kuwaiti one to deliver for cash, everything the delivery, the hand-over and the withdrawal write, the phone the
 * rider is told on, and the screens the money is read on. The panels' screens render on a bare layout: what is asked of them is the figures.
 *
 * The shop sells in riyals, which is the platform's own currency; order 103 records dinars, at the rate of one that says its amounts ARE dinars.
 */
trait BuildsARidersMoneyWorld
{
    use BuildsARidersDelivery;
    use BuildsSellerMarketWorld;
    use FakesThePushService;

    private const RIDER = 8;

    private const RIDER_TOKEN = 'a-token-longer-than-thirty-characters-0001';

    private const SAUDI_ORDER = 101;

    private const KUWAITI_ORDER = 103;

    protected function buildARidersMoneyWorld(): void
    {
        Http::preventStrayRequests();
        $this->buildSellerMarketWorld();
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->createTheRidersWalletAndItsLedger();
        $this->createTheWalletsTheDeliveredStepTouches();
        $this->createWhatTheRidersScreensRead();
        $this->giveTheRiderTheTwoOrders();
        DB::table('business_settings')->insert([
            ['type' => 'decimal_point_settings', 'value' => '2'], ['type' => 'currency_symbol_position', 'value' => 'left'],
        ]);
        $this->listenToTheRidersPhone();
        View::share('errors', new ViewErrorBag());
        View::getFinder()->prependLocation(base_path('tests/Support/rider-money-views'));
    }

    protected function tearDownARidersMoneyWorld(): void
    {
        foreach (['deliveryman_balances', 'withdraw_requests', 'notification_messages', 'translations', 'reviews'] as $table) {
            Schema::dropIfExists($table);
        }

        $this->dropTheTablesOfARidersDelivery();
        $this->tearDownSellerMarketWorld();
    }

    protected function runTheRidersMoneyMigration(): void
    {
        (require database_path('migrations/2027_03_11_100000_keep_a_riders_money_in_each_currency.php'))->up();
    }

    protected function keepARidersMoneyInEachCurrency(): void
    {
        $this->runTheRidersMoneyMigration();
        config(['gcc.couriers.cash_is_kept_per_currency' => true]);
        $this->app->forgetScopedInstances();
    }

    protected function deliver(int $orderId): void
    {
        $this->asANewRequest();
        $this->sellerApi('put', 'orders/order-detail-status/' . $orderId, ['id' => $orderId, 'order_status' => 'delivered'])->assertOk();
    }

    protected function handOver(float|string $amount, ?string $currencyCode = null): TestResponse
    {
        $this->asANewRequest();

        return $this->sellerApi('post', 'delivery-man/cash-receive', $this->withTheCurrency(
            input: ['deliveryman_id' => self::RIDER, 'amount' => $amount],
            currencyCode: $currencyCode,
        ));
    }

    protected function askToBePaid(float|string $amount, ?string $currencyCode = null): TestResponse
    {
        return $this->riderApi('post', 'withdraw-request', $this->withTheCurrency(input: ['amount' => $amount, 'note' => 'for the rent'], currencyCode: $currencyCode));
    }

    /** @param array<string, mixed> $data */
    protected function riderApi(string $method, string $uri, array $data = []): TestResponse
    {
        $this->asANewRequest();

        return $this->withHeaders(['Authorization' => 'Bearer ' . self::RIDER_TOKEN, 'Accept' => 'application/json'])
            ->json($method, '/api/v2/delivery-man/' . $uri, $data);
    }

    protected function handOverAtTheAdminPanel(float|string $amount, ?string $currencyCode = null): void
    {
        $this->asANewRequest();
        app(DeliveryManCashCollectController::class)->getCashReceive(
            DeliveryManCashCollectRequest::create('/', 'POST', $this->withTheCurrency(input: ['amount' => $amount], currencyCode: $currencyCode)),
            self::RIDER,
            app(DeliveryManWalletService::class),
        );
    }

    protected function handOverAtTheVendorPanel(float|string $amount, ?string $currencyCode = null): void
    {
        $this->asANewRequest();
        $this->signTheShopIn();
        app(DeliveryManWalletController::class)->collectCash(
            DeliveryManWalletRequest::create('/', 'POST', $this->withTheCurrency(input: ['amount' => $amount], currencyCode: $currencyCode)),
            self::RIDER,
        );
    }

    protected function deliverBoth(): void
    {
        $this->deliver(self::SAUDI_ORDER);
        $this->deliver(self::KUWAITI_ORDER);
    }

    /** The shop's decision on a withdrawal, through the seller app: 1 pays it, 2 refuses it. */
    protected function decide(int $requestId, int $approved): void
    {
        $this->asANewRequest();
        $this->sellerApi('put', 'delivery-man/withdraw/status-update', ['id' => $requestId, 'approved' => $approved, 'note' => 'seen'])->assertOk();
    }

    /** @return array<string, TestResponse> every answer of the seller's app and of the rider's that carries a balance of the rider's, by its address */
    protected function theAnswersOfTheTwoApps(): array
    {
        $page = '?limit=10&offset=1';
        $answers = [];
        foreach (['delivery-man/details/', 'delivery-man/collect-cash-list/', 'delivery-man/earning/'] as $uri) {
            $this->asANewRequest();
            $answers[$uri] = $this->sellerApi('get', $uri . self::RIDER . $page)->assertOk();
        }
        foreach (['info', 'profile-dashboard-counts', 'collected_cash_history'] as $uri) {
            $answers[$uri] = $this->riderApi('get', $uri . $page)->assertOk();
        }

        return $answers;
    }

    protected function adminCashScreen(): string
    {
        $this->asANewRequest();

        return app(DeliveryManCashCollectController::class)->index(Request::create('/', 'GET', ['id' => self::RIDER]))->render();
    }

    protected function vendorCashScreen(): string
    {
        $this->asANewRequest();
        $this->signTheShopIn();

        return app(DeliveryManWalletController::class)->getCashCollectView(self::RIDER)->render();
    }

    /** @return array<string, string> every screen of the two panels that prints a rider's money, as it renders */
    protected function theScreensOfThePanels(int $withdrawalId): array
    {
        $request = Request::create('/');
        $admin = app(DeliveryManController::class);
        $shop = app(DeliveryManWalletController::class);
        $this->asANewRequest();
        $this->signTheShopIn();

        return [
            'the overview of the platform' => $admin->getEarningOverview($request, self::RIDER)->render(),
            'the earnings, to the platform' => $admin->getOrderWiseEarningView($request, self::RIDER)->render(),
            'the cash, to the platform' => $this->adminCashScreen(),
            'the overview of the shop' => $shop->getView(self::RIDER)->render(),
            'the earnings, to the shop' => $shop->getEarningListView($request, self::RIDER)->render(),
            'the cash, to the shop' => $this->vendorCashScreen(),
            'a withdrawal, to the platform' => (string) app(DeliverymanWithdrawController::class)->getView($withdrawalId)->getData(true)['view'],
        ];
    }

    /** The two files a rider's money leaves in, as the sheet is written: the orders with the rider's totals above them, and the withdrawals. */
    protected function theTwoFiles(): array
    {
        $this->asANewRequest();
        $orders = (new DeliveryManOrderHistory(app(DeliveryManService::class)->getOrderHistoryListExportData(
            request: Request::create('/', 'GET', ['type' => 'earn']),
            deliveryMan: DeliveryMan::query()->with('wallet')->find(self::RIDER),
            orders: Order::query()->with('details')->where('delivery_man_id', self::RIDER)->orderBy('id')->get(),
        ) + ['totalOrders' => 2]))->view()->render();
        $withdrawals = (new DeliveryManWithdrawRequestExport([
            'withdraw_request' => WithdrawRequest::query()->with('deliveryMan')->orderBy('id')->get(),
            'filter' => 'all', 'searchValue' => null, 'pending_request' => 1, 'approved_request' => 0, 'denied_request' => 0,
        ]))->view()->render();

        return ['the orders' => $orders, 'the withdrawals' => $withdrawals];
    }

    /** @return list<string> the title of every push that left for the rider's phone */
    protected function titlesOfThePushes(): array
    {
        return array_map(static fn (HttpRequest $push): string => $push->data()['message']['notification']['title'], $this->pushesSent());
    }

    /** @return list<array{0: string|null, 1: float}> the currency and the amount of each row of the rider's ledger, in the order they were written */
    protected function ledgerOf(string $type, string $column): array
    {
        return DB::table('delivery_man_transactions')->where(['delivery_man_id' => self::RIDER, 'transaction_type' => $type])->orderBy('id')->get()
            ->map(static fn (object $row): array => [$row->currency_code, round((float) $row->{$column}, 3)])->all();
    }

    protected function signTheShopIn(): void
    {
        $this->actingAs((new Seller())->forceFill(['id' => self::SELLER, 'f_name' => 'Shop']), 'seller');
    }

    /** What is held in one currency: the wallet for the platform's own, the row of that currency for any other. */
    protected function held(string $figure, ?string $currencyCode = null): string
    {
        $value = $currencyCode === null
            ? DB::table('deliveryman_wallets')->where('delivery_man_id', self::RIDER)->value($figure)
            : DB::table('deliveryman_balances')->where(['delivery_man_id' => self::RIDER, 'currency_code' => $currencyCode])->value($figure);

        return $value === null ? 'no row' : number_format((float) $value, 3, '.', '');
    }

    /** Each call of a test is a request of its own: what a request remembers of the settings is forgotten between two. */
    protected function asANewRequest(): void
    {
        $this->app->forgetScopedInstances();
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function withTheCurrency(array $input, ?string $currencyCode): array
    {
        return $input + ($currencyCode === null ? [] : ['currency_code' => $currencyCode]);
    }

    private function giveTheRiderTheTwoOrders(): void
    {
        DB::table('currencies')->insert([
            'id' => 2, 'name' => 'Kuwaiti Dinar', 'symbol' => 'KD', 'code' => 'KWD', 'exchange_rate' => 1, 'status' => 1,
            'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
        ]);
        DB::table('delivery_men')->insert([
            'id' => self::RIDER, 'seller_id' => self::SELLER, 'f_name' => 'Rider', 'l_name' => 'One', 'auth_token' => self::RIDER_TOKEN,
            'fcm_token' => 'phone-of-the-rider', 'app_language' => 'en', 'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
        ]);

        foreach ([self::SAUDI_ORDER => [100, 20], self::KUWAITI_ORDER => [10.5, 1.25]] as $order => [$cash, $charge]) {
            DB::table('orders')->where('id', $order)->update([
                'delivery_man_id' => self::RIDER, 'payment_method' => 'cash_on_delivery', 'order_amount' => $cash, 'deliveryman_charge' => $charge,
                'order_status' => 'processing', 'payment_status' => 'paid',
            ]);
        }
    }

    /** The key the push service signs with is a throwaway one, and the two hosts it calls are answered here. */
    private function listenToTheRidersPhone(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);
        config(['passport.private_key' => $private]);
        $this->configureThePushService();
        $this->useOrderWiseTax();
    }

    private function createWhatTheRidersScreensRead(): void
    {
        foreach (['seller_id' => 'unsignedBigInteger', 'is_active' => 'boolean', 'is_online' => 'boolean', 'auth_token' => 'string', 'fcm_token' => 'string', 'app_language' => 'string', 'image' => 'string', 'email' => 'string', 'phone' => 'string', 'country_code' => 'string'] as $column => $type) {
            if (!Schema::hasColumn('delivery_men', $column)) {
                Schema::table('delivery_men', static fn (Blueprint $table) => $table->{$type}($column)->nullable());
            }
        }

        if (!Schema::hasColumn('orders', 'cause')) {
            Schema::table('orders', static fn (Blueprint $table) => $table->string('cause')->nullable());
        }

        foreach (['reviews', 'withdraw_requests', 'notification_messages', 'translations', 'deliveryman_balances'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('reviews', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->unsignedBigInteger('product_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->integer('rating')->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
        Schema::create('withdraw_requests', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('delivery_man_id')->nullable();
            $table->unsignedBigInteger('admin_id')->nullable();
            $table->string('amount')->default('0.00');
            $table->string('currency_code', 8)->nullable();
            $table->unsignedBigInteger('withdrawal_method_id')->nullable();
            $table->json('withdrawal_method_fields')->nullable();
            $table->text('transaction_note')->nullable();
            $table->unsignedTinyInteger('approved')->default(0);
            $table->timestamps();
        });
        Schema::create('notification_messages', static function (Blueprint $table): void {
            $table->id();
            $table->string('user_type')->nullable();
            $table->string('key')->nullable();
            $table->text('message')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('translations', static function (Blueprint $table): void {
            $table->id();
            $table->string('translationable_type');
            $table->unsignedBigInteger('translationable_id');
            $table->string('locale');
            $table->string('key')->nullable();
            $table->longText('value');
        });

        foreach (['cash_collect_by_seller_message', 'cash_collect_by_admin_message', 'withdraw_request_status_message'] as $key) {
            DB::table('notification_messages')->insert(['user_type' => 'delivery_man', 'key' => $key, 'message' => 'Collected.', 'status' => 1]);
        }
    }
}
