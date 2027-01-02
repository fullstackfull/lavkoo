<?php

namespace Tests\Feature\Storefront;

use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsApiConfigWorld;
use Tests\Support\BuildsSixStorefrontCheckoutWorld;
use Tests\Support\BuildsStorefrontCart;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\BuildsStorefrontLegalDocuments;
use Tests\Support\BuildsThemeWorld;
use Tests\Support\BuildsWhatAnAppReadsAsItStarts;
use Tests\Support\DressesTheWorldOfTheCustomerApp;
use Tests\Support\ServesTheWorldOfATest;

/**
 * The world the customer app's own tests talk to: two storefronts with a theme each, a customer who signs in, and an Emirati cart that is paid on delivery or
 * by card, on a server, with a payment provider of the tests beside it.
 *
 * What is asked here over HTTP is what `test/served_world` of the customer app asks through the app's own client. It is asked here too, so that a server that
 * no longer answers it is found in this repository's own suite.
 */
class TheCustomerAppsWorldIsServedTest extends ApiAddressTestCase
{
    use BuildsApiConfigWorld;
    use BuildsSixStorefrontCheckoutWorld;
    use BuildsStorefrontCart;
    use BuildsStorefrontCatalog;
    use BuildsStorefrontLegalDocuments;
    use BuildsThemeWorld;
    use BuildsWhatAnAppReadsAsItStarts;
    use DressesTheWorldOfTheCustomerApp;
    use ServesTheWorldOfATest;

    private const DUBAI_PRODUCT = 2;

    private const DUBAI_DELIVERY = 71;

    /** What the app's own test signs in with. */
    private const EMAIL = 'customer-one@example.test';

    private const PASSWORD = 'password-of-the-test';

    /** What an operator turns on. The five new markets are closed in the configuration, so the Emirates are open by the record alone. */
    private const SWITCHES = [
        'GCC_STOREFRONTS_ENABLED' => 'true', 'GCC_LIFECYCLE_OPENS_A_MARKET' => 'true', 'GCC_STOREFRONT_THEMES' => 'true', 'GCC_STOREFRONT_CURRENCY' => 'true',
    ];

    private int $customer;

    private int $address;

    protected function setUp(): void
    {
        parent::setUp();
        $this->onlyWhereAWorldCanBeServed();

        $this->buildSixStorefrontCheckoutWorld();
        $this->addWhatTheConfigAnswerReads();
        $this->buildStorefrontLegalDocumentsTable();
        config(['gcc.storefronts.legal.grandfathered' => ['SA']]);
        $this->publishRequiredLegalDocuments(country: 'AE');
        $this->buildThemeWorld();
        $this->giveStorefrontTheme(name: 'Saudi', country: 'SA', revision: 3, spacerHeight: 41, page: 'saudi-offers', active: true);
        $this->giveStorefrontTheme(name: 'Emirati', country: 'AE', revision: 7, spacerHeight: 42, page: 'emirati-offers', active: true);
        $this->openTheSignIn();
        $this->declareWhatTheOrderPagesRead();

        $customer = $this->makeCustomer(['email' => self::EMAIL, 'password' => Hash::make(self::PASSWORD)]);
        $this->customer = $customer->id;
        $this->address = $this->makeLegacyAddress($customer->id, overrides: [
            'country' => 'United Arab Emirates', 'city' => 'Dubai', 'address' => 'Sheikh Zayed Rd 1', 'phone' => '+971501234567',
        ])->id;
        if (!Schema::hasColumn('shipping_methods', 'storefront_country')) {
            Schema::table('shipping_methods', static fn (Blueprint $table) => $table->char('storefront_country', 2)->nullable());
        }
        DB::table('shipping_methods')->insert([
            'id' => self::DUBAI_DELIVERY, 'creator_id' => 1, 'creator_type' => 'admin', 'title' => 'Dubai delivery', 'cost' => 25, 'duration' => '2 days', 'status' => 1,
            'storefront_country' => 'AE',
        ]);
        $this->theThreeWaysToPayTheAnswerReports();
        $this->addWhatTheInstallerWrites();
    }

    protected function tearDown(): void
    {
        $this->dropThemeWorld();

        parent::tearDown();
    }

    public function test_the_world_is_kept(): void
    {
        $look = (string) getenv(self::LOOK);
        if ($look !== '') {
            $this->dressTheMarket(market: 'AE', preset: $look);
        }
        $folder = $this->keepTheWorldOfTheApp();
        if ($look !== '') {
            $this->drawThePicturesIn($folder);
        }

        $this->assertFileExists($folder . '/world.sqlite');
        $this->assertStringContainsString('GCC_STOREFRONT_THEMES=true', (string) file_get_contents($folder . '/server.env'));
    }

    public function test_the_app_is_served_the_page_of_the_storefront_it_names(): void
    {
        $address = $this->serveTheWorldIn($this->keepTheWorldOfTheApp());

        foreach (['SA' => [3, 41], 'AE' => [7, 42]] as $market => [$revision, $height]) {
            $page = $this->askTheServedWorld($address . '/api/v1/theme/home', [StorefrontResolver::HEADER => $market]);

            $this->assertSame(200, $page['status'], json_encode($page['body']));
            $this->assertSame([$revision, $height], [$page['body']['revision'], $page['body']['sections'][0]['settings']['height']], $market);
        }
    }

    /** The world a phone is looked at in: the Emirates wear what was chosen for them over a whole page, and none of it reaches the Saudi theme beside it. */
    public function test_one_market_of_the_world_can_wear_a_look(): void
    {
        $this->dressTheMarket(market: 'AE', preset: 'signature_glass');
        $folder = $this->keepTheWorldOfTheApp();
        $this->drawThePicturesIn($folder);
        $address = $this->serveTheWorldIn($folder);

        [$worn, $beside] = array_map(fn (string $market): array => $this->askTheServedWorld($address . '/api/v1/theme/home', [StorefrontResolver::HEADER => $market])['body'], ['AE', 'SA']);

        $this->assertSame('signature_glass', $worn['tokens']['experience']['preset']);
        $this->assertSame(['spacer', 'hero_banner', 'category_grid', 'product_slider', 'split_banner', 'product_slider'], array_column($worn['sections'], 'type'));
        $this->assertTrue($worn['tokens']['experience']['motion']['celebration']);
        $this->assertFalse($beside['tokens']['experience']['motion']['celebration'] ?? false);
        $this->assertSame(['spacer'], array_column($beside['sections'], 'type'));

        $shelf = $this->askTheServedWorld($address . '/api/v1/products/featured?limit=8&offset=1', $this->signedInAt($address))['body']['products'];
        $this->assertCount(8, $shelf);
        $this->assertSame('PNG', substr($this->browse($shelf[0]['thumbnail_full_url']['path'])['body'], 1, 3));
    }

    /** The app asks for a way of delivery only where the settings say an order is charged for one: the Emirates own a method here, whatever binds the request. */
    public function test_the_app_is_told_how_the_storefront_it_names_charges_delivery(): void
    {
        $address = $this->serveTheWorldIn($this->keepTheWorldOfTheApp());

        $settings = $this->askTheServedWorld($address . '/api/v1/config', [StorefrontResolver::HEADER => 'AE']);

        $this->assertSame([200, 'order_wise'], [$settings['status'], $settings['body']['inhouse_selected_shipping_type'] ?? null]);
    }

    public function test_the_customer_buys_in_the_emirates_on_delivery_and_by_card(): void
    {
        $address = $this->serveTheWorldIn($this->keepTheWorldOfTheApp());
        $customer = $this->signedInAt($address);

        $this->fillTheCartAt($address, $customer);
        $placed = $this->askTheServedWorld($address . '/api/v1/customer/order/place?address_id=' . $this->address . '&billing_address_id=' . $this->address, $customer);
        $this->assertSame(200, $placed['status'], json_encode($placed['body']));

        $this->fillTheCartAt($address, $customer);
        $started = $this->askTheServedWorld($address . '/api/v1/digital-payment', $customer, [
            'payment_method' => 'paytabs', 'payment_platform' => 'app', 'payment_request_from' => 'app', 'customer_id' => $this->customer, 'is_guest' => 0,
            'address_id' => $this->address, 'billing_address_id' => $this->address,
        ]);
        $this->assertSame(200, $started['status'], json_encode($started['body']));
        $this->assertStringContainsString('/payment-success', $this->payOn((string) $started['body']['redirect_link']));

        $orders = $this->askTheServedWorld($address . '/api/v1/customer/order/list?limit=10&offset=1', $customer);
        $this->assertSame(200, $orders['status'], json_encode($orders['body']));
        $this->assertSame(['paytabs', 'cash_on_delivery'], array_column($orders['body']['orders'], 'payment_method'));
        $this->assertSame(['paid', 'unpaid'], array_column($orders['body']['orders'], 'payment_status'));

        $order = $orders['body']['orders'][1]['id'];
        $this->assertSame(200, $this->askTheServedWorld($address . '/api/v1/customer/order/details?order_id=' . $order, $customer)['status']);
        $this->assertSame($order, $this->askTheServedWorld($address . '/api/v1/customer/order/get-order-by-id?order_id=' . $order, $customer)['body']['id']);
    }

    public function test_the_app_finds_a_product_by_the_word_that_is_typed(): void
    {
        $address = $this->serveTheWorldIn($this->keepTheWorldOfTheApp());

        $found = $this->askTheServedWorld($address . '/api/v1/products/suggestion-product?guest_id=1&name=Paracetamol&limit=10&offset=1', $this->signedInAt($address));

        $this->assertSame(200, $found['status'], json_encode($found['body']));
        $this->assertStringContainsString('Paracetamol AE', json_encode($found['body']));
    }

    /** What the installation has, and the shared cart world does not need: the list of a customer's orders and the page of one read it. */
    private function declareWhatTheOrderPagesRead(): void
    {
        Schema::create('order_delivery_verifications', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id');
            $table->text('image');
            $table->timestamps();
        });
        if (!Schema::hasTable('order_edit_histories')) {
            (require base_path('database/migrations/2026_01_11_211839_create_order_edit_histories_table.php'))->up();
        }
        Schema::table('reviews', static fn (Blueprint $table) => $table->unsignedBigInteger('order_id')->nullable());
        Schema::table('products', static function (Blueprint $table): void {
            $table->text('colors')->nullable();
            $table->text('attributes')->nullable();
            $table->integer('variant_product')->nullable();
        });
        DB::table('products')->update(['colors' => '[]', 'attributes' => '[]', 'variant_product' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The sign-in the app uses, with the real tables and keys of its token library; the keys go to the folder the served process reads them from. */
    private function openTheSignIn(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->tinyInteger('login_hit_count')->default(0);
            $table->boolean('is_temp_blocked')->default(0);
            $table->timestamp('temp_block_time')->nullable();
            $table->integer('referred_by')->nullable();
            $table->boolean('is_phone_verified')->default(0);
            $table->boolean('is_email_verified')->default(0);
            $table->string('temporary_token')->nullable();
        });
        DB::table('login_setups')->insert([['key' => 'phone_verification', 'value' => '0'], ['key' => 'email_verification', 'value' => '0']]);

        foreach (glob(base_path('vendor/laravel/passport/database/migrations/*.php')) as $migration) {
            (require $migration)->up();
        }
        app(ClientRepository::class)->createPersonalAccessClient(userId: null, name: 'Customer app', redirect: 'http://localhost');
    }

    private function keepTheWorldOfTheApp(): string
    {
        $port = (int) (getenv('SERVED_WORLD_PROVIDER_PORT') ?: $this->aFreePort());
        $drawn = Str::random(40);
        $this->openTheGatewayAt("http://127.0.0.1:{$port}", $drawn);

        $folder = $this->keepThisWorld(self::SWITCHES + [
            'STAND_IN_PROVIDER_PORT' => (string) $port, 'STAND_IN_PROVIDER_KEY' => $drawn,
            // The keys of an account are sent to an address of this machine only where the operator declared a test world and named its stand-in.
            'LAVKOO_TEST_WORLD' => 'the-world-of-the-app', 'LAVKOO_TEST_WORLD_PAYMENTS' => "http://127.0.0.1:{$port}",
        ]);
        foreach (['private', 'public'] as $half) {
            file_put_contents("{$folder}/storage/oauth-{$half}.key", (string) config("passport.{$half}_key"));
            chmod("{$folder}/storage/oauth-{$half}.key", 0600);
        }

        return $folder;
    }

    private function openTheGatewayAt(string $address, string $drawn): void
    {
        DB::table('addon_settings')->insert([
            'id' => (string) Str::uuid(), 'key_name' => 'paytabs', 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'test_values' => json_encode(['status' => 1, 'gateway' => 'paytabs', 'mode' => 'test', 'profile_id' => '70518', 'server_key' => $drawn, 'base_url' => $address]),
            'additional_data' => json_encode(['gateway_title' => 'PayTabs', 'gateway_image' => null]),
        ]);
    }

    /** @return array<string, string> what the app sends with every request once its customer has signed in */
    private function signedInAt(string $address): array
    {
        $answer = $this->askTheServedWorld($address . '/api/v1/auth/login', [StorefrontResolver::HEADER => 'AE'], [
            'email_or_phone' => self::EMAIL, 'password' => self::PASSWORD, 'type' => 'email',
        ]);
        $this->assertSame(200, $answer['status'], json_encode($answer['body']));

        return ['Authorization' => 'Bearer ' . $answer['body']['token'], StorefrontResolver::HEADER => 'AE'];
    }

    /** @param array<string, string> $customer */
    private function fillTheCartAt(string $address, array $customer): void
    {
        $added = $this->askTheServedWorld($address . '/api/v1/cart/add', $customer, ['id' => self::DUBAI_PRODUCT, 'quantity' => 1]);
        $this->assertSame([200, 1], [$added['status'], $added['body']['status'] ?? null], json_encode($added['body']));

        $delivery = $this->askTheServedWorld($address . '/api/v1/shipping-method/choose-for-order', $customer, ['cart_group_id' => 'all_cart_group', 'id' => self::DUBAI_DELIVERY]);
        $this->assertSame(200, $delivery['status'], json_encode($delivery['body']));
    }

    /** Pays as the app's browser does: the page of the provider sends its form back to the platform. Answers where the customer lands. */
    private function payOn(string $page): string
    {
        $provider = $this->browse($page);
        preg_match('/action="([^"]+)"/', $provider['body'], $action);
        preg_match_all('/name="([^"]+)" value="([^"]*)"/', $provider['body'], $fields);
        $this->assertNotEmpty($action, $provider['body']);

        return $this->browse(html_entity_decode($action[1]), array_combine($fields[1], array_map(html_entity_decode(...), $fields[2])))['landed'];
    }

    /**
     * @param  array<string, string>|null  $form
     * @return array{body: string, landed: string}
     */
    private function browse(string $address, ?array $form = null): array
    {
        $browser = curl_init($address);
        curl_setopt_array($browser, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 60, CURLOPT_COOKIEFILE => '']
            + ($form === null ? [] : [CURLOPT_POSTFIELDS => http_build_query($form)]));
        $body = (string) curl_exec($browser);
        $landed = (string) curl_getinfo($browser, CURLINFO_EFFECTIVE_URL);
        curl_close($browser);

        return ['body' => $body, 'landed' => $landed];
    }
}
