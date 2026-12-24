<?php

namespace Tests\Feature\Address;

use App\Enums\Address\AddressChannel;
use App\Models\AddressCity;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Services\Address\AddressSchema;
use App\Utils\OrderManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\NamesACarrierAcrossTheBorder;

/**
 * The mobile app places orders with a saved address by its id. Every id is the customer's own, or the order is refused before an
 * account is created, a wallet charged or a payment started; the order keeps a copy of the address as it was that day.
 */
class ApiOrderPlacementTest extends ApiAddressTestCase
{
    use NamesACarrierAcrossTheBorder;
    private const COD = '/api/v1/customer/order/place';

    private const OFFLINE = '/api/v1/customer/order/place-by-offline-payment';

    private const WALLET = '/api/v1/customer/order/place-by-wallet';

    protected function setUp(): void
    {
        parent::setUp();

        $this->createOrderPipelineTables();
        $this->useTaxIncludedPrices();
    }

    private function stock(): int
    {
        return (int) DB::table('products')->where('id', 1)->value('current_stock');
    }

    private function ordersCount(): int
    {
        return DB::table('orders')->count();
    }

    /** @return array<string, mixed> */
    private function storedCopy(int $orderId, string $column = 'shipping_address_data'): array
    {
        return json_decode((string) DB::table('orders')->where('id', $orderId)->value($column), true);
    }

    /**
     * H1-06: the cross-border engine refuses this basket for this address BEFORE payment.
     *
     * A refusal discovered after the money is taken is a refund and an apology, so the engine is asked beside the other pre-payment guards.
     * The switch ships off, which is why every other test in this file is unaffected by it.
     */
    private function openTheBorderTo(string $destination): void
    {
        config([
            'gcc.shipping.cross_border.enabled' => true,
            // H1-01: opening the border means the owner's pair list says so, which is what this helper's name has always claimed.
            'gcc.shipping.cross_border.pairs' => ['SA' => [$destination]],
        ]);
        (require database_path('migrations/2026_12_20_100000_create_product_destination_permissions_table.php'))->up();
        \App\Services\Shipping\ProductDestinationPermission::forget();

        if (!Schema::hasColumn('products', \App\Services\Storefront\StorefrontCatalog::COLUMN)) {
            Schema::table('products', fn (Blueprint $table) => $table->string(\App\Services\Storefront\StorefrontCatalog::COLUMN, 2)->nullable());
        }
        DB::table('products')->update([\App\Services\Storefront\StorefrontCatalog::COLUMN => 'SA']);
        DB::table('shipping_addresses')->update(['country' => $destination]);
    }

    public function test_a_basket_the_cross_border_engine_refuses_is_refused_before_payment(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->openTheBorderTo('KW');

        $response = $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id);

        $response->assertStatus(403)->assertJsonPath('message', translate('shipping_product_not_permitted_abroad'));
        $this->assertSame(0, $this->ordersCount(), 'no order');
        $this->assertSame(10, $this->stock(), 'no stock taken');
    }

    /** And the same basket to an address in its own country is placed, which is every order this platform takes today. */
    public function test_a_basket_delivered_in_its_own_country_is_placed_with_the_engine_on(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->openTheBorderTo('SA');

        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id)->assertOk();

        $this->assertSame(1, $this->ordersCount());
    }

    /**
     * H1-06's last criterion: the decision is stored on the order, so what was decided stays decided when the settings change later. A
     * permission withdrawn next month must not make an order that was correctly accepted look as though it never should have been.
     */
    public function test_the_order_keeps_the_shipping_decision_it_was_taken_under(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->openTheBorderTo('SA');
        (require database_path('migrations/2026_12_20_100200_add_shipping_decision_to_orders_table.php'))->up();
        \App\Services\Shipping\OrderShippingDecision::forget();

        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id)->assertOk();

        $this->assertSame(
            ['kind' => 'local', 'allowed' => true, 'reasons' => []],
            \App\Services\Shipping\OrderShippingDecision::of(100001),
        );
    }

    /**
     * H1-09's storage: the order keeps what was quoted for customs duty, beside what was decided about shipping it.
     *
     * A tariff changes and a rule is written or withdrawn, so an order recomputed a year later would show a figure nobody ever charged.
     * The quote here is `none` because the order is domestic -- nothing crosses a border, so nothing is due -- and that is itself worth
     * recording: it says the question was asked and answered, which "no row" does not.
     */
    public function test_the_order_keeps_the_customs_quote_it_was_taken_under(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->openTheBorderTo('SA');
        $this->openTheDutyRules(['SA:KW' => ['percentage' => 5, 'payer' => 'buyer_on_delivery']]);

        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id)->assertOk();

        $quote = \App\Services\Shipping\OrderCustomsQuote::of(100001);

        $this->assertNotNull($quote, 'the question was asked and answered');
        $this->assertSame(\App\Services\Shipping\CustomsDutyQuote::NONE, $quote->kind);
        $this->assertSame(0.0, $quote->amount);
    }

    /** And with duty off nothing is written at all, which is how the platform ships. */
    public function test_no_customs_quote_is_written_while_duty_is_off(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->openTheBorderTo('SA');
        (require database_path('migrations/2026_12_20_100400_add_customs_quote_to_orders_table.php'))->up();
        \App\Services\Shipping\OrderCustomsQuote::forget();

        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id)->assertOk();

        $this->assertNull(\App\Services\Shipping\OrderCustomsQuote::of(100001));
    }

    /**
     * H1-09's second criterion through the app's own endpoint: the customer is told the duty before they pay.
     *
     * The address has to be the caller's own, which is why the endpoint reads it scoped to the caller: the country of somebody else's
     * address is not theirs to read, and the id arrives from a request.
     */
    public function test_the_app_is_told_the_duty_before_payment(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->openTheBorderTo('KW');
        $this->openTheDutyRules(['SA:KW' => ['percentage' => 5, 'payer' => 'buyer_on_delivery']]);

        $response = $this->asCustomer($customer)->getJson('/api/v1/cart/customs-duty?address_id=' . $address->id)->assertOk();

        $this->assertSame('payable', $response->json('customs_duty.kind'));
        // Compared numerically rather than by type: PHP's json_encode writes a whole float without its decimal point, so 5.0 goes out as
        // `5` and a client has to read these as numbers rather than assume a decimal.
        $this->assertEquals(5, $response->json('customs_duty.amount'), 'five per cent of the one hundred the basket holds');
        $this->assertEquals(100, $response->json('customs_duty.basis'));
        $this->assertSame('buyer_on_delivery', $response->json('customs_duty.payer'));
        $this->assertSame(
            'Customs duty is paid by you when the parcel is delivered.',
            $response->json('customs_duty.notice'),
        );
    }

    /** A route nobody has a rule for says so rather than claiming nothing is owed. */
    public function test_the_app_is_told_when_the_duty_could_not_be_quoted(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->openTheBorderTo('KW');
        $this->openTheDutyRules([]);

        $response = $this->asCustomer($customer)->getJson('/api/v1/cart/customs-duty?address_id=' . $address->id)->assertOk();

        $this->assertSame('not_quoted', $response->json('customs_duty.kind'));
        $this->assertEquals(0, $response->json('customs_duty.amount'));
        $this->assertSame('Customs duty has not been quoted for this country.', $response->json('customs_duty.notice'));
    }

    /** And with duty off the app is told nothing, so it draws no line: the platform as it runs today. */
    public function test_the_app_is_told_nothing_while_duty_is_off(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->openTheBorderTo('KW');

        $response = $this->asCustomer($customer)->getJson('/api/v1/cart/customs-duty?address_id=' . $address->id)->assertOk();

        $this->assertNull($response->json('customs_duty'));
    }

    /**
     * Another customer's address is not a country this caller may read, so no destination is read and there is nothing to say.
     *
     * Nothing to say, rather than a refusal: this endpoint only tells a customer what they are about to owe. Refusing an order whose
     * destination is unknown is the engine's job and it already does it, with `shipping_destination_unknown`.
     */
    public function test_the_endpoint_reads_only_the_callers_own_address(): void
    {
        $customer = $this->makeCustomer();
        $stranger = $this->makeCustomer(['id' => 777, 'email' => 'stranger@example.test', 'phone' => '0500000777']);
        $strangersAddress = $this->makeLegacyAddress($stranger->id);
        $this->putOneProductInTheCart($customer->id);
        $this->openTheBorderTo('KW');
        $this->openTheDutyRules(['SA:KW' => ['percentage' => 5, 'payer' => 'buyer_on_delivery']]);

        $response = $this->asCustomer($customer)->getJson('/api/v1/cart/customs-duty?address_id=' . $strangersAddress->id)->assertOk();

        $this->assertNull($response->json('customs_duty'), 'no destination was read from a stranger\'s address, so there is nothing to say');
    }

    /**
     * The claim both quoters make about each other, pinned: what the customer is shown before payment is what the order keeps.
     *
     * They read different places -- the basket before, the order's own lines after -- so nothing but a test keeps them in step, and a
     * figure shown and then not kept is the one failure a customer would actually notice.
     */
    public function test_what_the_customer_is_shown_is_what_the_order_keeps(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->openTheBorderTo('KW');
        $this->permitTheProductAbroad('KW');
        $this->aCarrierTakesTheGoodsTo('KW');
        $this->openTheDutyRules(['SA:KW' => ['percentage' => 5, 'payer' => 'buyer_on_delivery']]);

        $shown = $this->asCustomer($customer)->getJson('/api/v1/cart/customs-duty?address_id=' . $address->id)->assertOk();
        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id)->assertOk();

        $kept = \App\Services\Shipping\OrderCustomsQuote::of(100001);

        $this->assertNotNull($kept);
        $this->assertSame($shown->json('customs_duty.kind'), $kept->kind);
        $this->assertEquals($shown->json('customs_duty.basis'), $kept->basis, 'the same value is quoted on');
        $this->assertEquals($shown->json('customs_duty.amount'), $kept->amount, 'and the same amount comes of it');
        $this->assertSame($shown->json('customs_duty.payer'), $kept->payer);
    }

    /** H1-03's permission, granted so that the order can actually be placed: without it the engine refuses it, as it should. */
    private function permitTheProductAbroad(string $destination, int $productId = 1): void
    {
        \App\Models\ProductDestinationPermission::create([
            'product_id' => $productId, 'destination_country' => $destination,
            'may_ship' => true, 'may_export' => true, 'may_import' => true,
        ]);
        \App\Services\Shipping\ProductDestinationPermission::forget();
    }

    /**
     * H1-08's last criterion end to end: the order keeps which rule produced its shipping charge.
     *
     * The cart records it when the method is chosen and the order copies it when it is placed, so the figure can still be explained after
     * the zones have changed -- a zone's rate and a method's own cost land in the same column, and nothing else tells them apart.
     */
    public function test_the_order_keeps_which_rule_produced_its_shipping_charge(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        (require database_path('migrations/2026_12_20_100500_add_shipping_rate_source_to_orders_table.php'))->up();
        // A shop that charges order-wise, which is what keeps a cart-shipping row at all: one that charges per product or per category
        // keeps none, because the cost lives on each line.
        DB::table('business_settings')->updateOrInsert(['type' => 'shipping_method'], ['value' => 'inhouse_shipping']);
        \Illuminate\Support\Facades\Cache::flush();
        DB::table('cart_shippings')->insert([
            'cart_group_id' => 'group-' . $customer->id . 'c', 'shipping_method_id' => 1, 'shipping_cost' => 15,
            'rate_source' => 'zone:4', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id)->assertOk();

        $this->assertSame('zone:4', DB::table('orders')->where('id', 100001)->value('shipping_rate_source'));
    }

    /**
     * A shop whose `shipping_method` setting is missing charges per PRODUCT, and the order says so.
     *
     * This is a surprise worth keeping written down. The type that decides it falls through both of the branches that set it and stays an
     * empty string, which is not `order_wise`, so such a shop drops its cart-shipping row -- the cost of the method the customer chose --
     * and charges each line the product's own shipping cost instead. I read that as a defect and defaulted the type to `order_wise`; 39
     * tests across the address and storefront groups then failed, because that makes the charge ZERO for those shops, nothing having
     * written a cart-shipping row. The per-product path is real and is what they charge.
     *
     * What genuinely disagrees is the LABEL: `orders.shipping_type` is resolved separately and records `order_wise` in this state, while
     * the type written onto the lines is an empty string. The money is right and both labels are wrong, so the rate source claims nothing
     * rather than guessing which rule it was.
     */
    public function test_a_shop_with_no_shipping_method_setting_charges_per_product(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        (require database_path('migrations/2026_12_20_100500_add_shipping_rate_source_to_orders_table.php'))->up();
        DB::table('business_settings')->where('type', 'shipping_method')->delete();
        \Illuminate\Support\Facades\Cache::flush();
        DB::table('cart_shippings')->insert([
            'cart_group_id' => 'group-' . $customer->id . 'c', 'shipping_method_id' => 1, 'shipping_cost' => 15,
            'rate_source' => 'method:1', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id)->assertOk();

        $order = DB::table('orders')->where('id', 100001)->first(['shipping_type', 'shipping_rate_source']);
        $this->assertSame('order_wise', $order->shipping_type, 'the label the order records, which is not what decided the charge');
        $this->assertSame(0, DB::table('cart_shippings')->count(), 'such a shop keeps no cart-shipping row at all');
        // And the rate source claims nothing. The lines decided the charge, but the type written onto them in this state is an empty
        // string rather than `product_wise`, so there is no rule to name -- and naming one anyway would be a guess. Null is the record
        // saying it does not know, which is the only thing it can honestly say here.
        $this->assertNull($order->shipping_rate_source);
    }

    /** And an order placed on a shop that quoted no source says nothing rather than claiming a rule. */
    public function test_an_order_quoted_without_a_source_records_none(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        (require database_path('migrations/2026_12_20_100500_add_shipping_rate_source_to_orders_table.php'))->up();

        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id)->assertOk();

        $this->assertNull(DB::table('orders')->where('id', 100001)->value('shipping_rate_source'));
    }

    private function openTheDutyRules(array $routes): void
    {
        config([
            'gcc.shipping.duty.mode' => \App\Services\Shipping\CustomsDuty::MODE_DECLARE,
            'gcc.shipping.duty.routes' => $routes,
        ]);
        (require database_path('migrations/2026_12_20_100400_add_customs_quote_to_orders_table.php'))->up();
        \App\Services\Shipping\OrderCustomsQuote::forget();
    }

    /** And with the switch off nothing is written, because a platform serving one country has taken only local orders. */
    public function test_no_decision_is_written_while_the_switch_is_off(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        (require database_path('migrations/2026_12_20_100200_add_shipping_decision_to_orders_table.php'))->up();
        \App\Services\Shipping\OrderShippingDecision::forget();

        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id)->assertOk();

        $this->assertNull(\App\Services\Shipping\OrderShippingDecision::of(100001));
    }

    public function test_an_offline_order_naming_a_method_the_platform_does_not_offer_is_refused_before_an_order_exists(): void
    {
        $customer = $this->makeCustomer();
        $mine = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->insertOfflinePaymentMethods();

        foreach (['switched off' => 2, 'no such row' => 9999, 'not an id' => '1 OR 1=1'] as $what => $methodId) {
            $response = $this->asCustomer($customer)->postJson(self::OFFLINE, ['address_id' => $mine->id, 'method_id' => $methodId]);

            $this->assertSame(403, $response->status(), $what . ': ' . $response->getContent());
            $this->assertSame('method_id', $response->json('errors.0.code'), $what);
            $this->assertSame(0, $this->ordersCount(), $what . ': an order was placed anyway');
            $this->assertSame(10, $this->stock(), $what . ': stock was taken');
        }
    }

    public function test_an_offline_order_naming_an_offered_method_records_the_method_and_the_fields_the_admin_asked_for(): void
    {
        $customer = $this->makeCustomer();
        $mine = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->insertOfflinePaymentMethods();

        $this->asCustomer($customer)->postJson(self::OFFLINE, [
            'address_id' => $mine->id, 'method_id' => 1,
            'method_informations' => base64_encode(json_encode(['transaction_number' => 'TX-9', 'not_a_field_of_this_method' => 'x'])),
        ])->assertOk()->assertJsonPath('order_ids.0', 100001);

        $this->assertSame(
            ['method_id' => 1, 'method_name' => 'Bank transfer', 'transaction_number' => 'TX-9'],
            json_decode((string) DB::table('offline_payments')->where('order_id', 100001)->value('payment_info'), true),
            'the record is the method and the fields the admin asked for, and nothing a device added',
        );
    }

    public function test_an_offline_order_that_names_no_method_at_all_is_still_placed(): void
    {
        $customer = $this->makeCustomer();
        $mine = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        $this->insertOfflinePaymentMethods();

        $this->asCustomer($customer)->postJson(self::OFFLINE, ['address_id' => $mine->id])->assertOk()->assertJsonPath('order_ids.0', 100001);

        $this->assertSame([], json_decode((string) DB::table('offline_payments')->where('order_id', 100001)->value('payment_info'), true));
    }

    private function insertOfflinePaymentMethods(): void
    {
        $fields = json_encode([['customer_input' => 'transaction_number', 'customer_placeholder' => 'Number', 'is_required' => 1]]);

        DB::table('offline_payment_methods')->insert([
            ['id' => 1, 'method_name' => 'Bank transfer', 'status' => 1, 'method_informations' => $fields],
            ['id' => 2, 'method_name' => 'Counter deposit', 'status' => 0, 'method_informations' => $fields],
        ]);
    }

    private function assertRefusedBeforeAnythingWasCreated($response, string $expectedMessage): void
    {
        $response->assertStatus(403)->assertJsonPath('message', $expectedMessage);
        $this->assertSame($expectedMessage, $response->json('errors.0.message'));
        $this->assertSame('address', $response->json('errors.0.code'));
        $this->assertSame(0, $this->ordersCount());
        $this->assertSame(10, $this->stock(), 'no stock was taken');
    }

    public function test_a_structured_address_is_copied_into_the_order_with_the_names_of_that_day_and_the_copy_never_moves(): void
    {
        $this->setAddressMode(AddressSchema::MODE_SOFT);
        $customer = $this->makeCustomer();
        $address = $this->makeStructuredAddress($this->ids, $customer->id, overrides: ['zip' => '12211']);
        $this->putOneProductInTheCart($customer->id);

        $response = $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id . '&billing_address_id=' . $address->id);

        $response->assertOk()->assertJsonPath('order_ids.0', 100001)->assertJsonPath('new_user', false);
        $this->assertSame(9, $this->stock());
        $order = DB::table('orders')->where('id', 100001)->first();
        $this->assertSame([$address->id, $address->id], [(int) $order->shipping_address, (int) $order->billing_address]);

        $copy = $this->storedCopy(100001);
        $this->assertSame($this->storedCopy(100001, 'billing_address_data'), $copy);
        $this->assertSame(['unified', 'الرياض', 'Riyadh', 'منطقة الرياض', 'RAGI2929', 'Al Olaya', '12211'], [
            $copy['address_schema'], $copy['city_name_ar'], $copy['city_name_en'], $copy['region_name_ar'], $copy['national_address'], $copy['district'], $copy['zip'],
        ]);

        $address->update(['address' => 'Another street', 'zip' => '99999']);
        AddressCity::whereKey($this->ids['riyadh'])->update(['name_ar' => 'اسم جديد', 'name_en' => 'New name']);
        $address->delete();

        $this->assertSame($copy, $this->storedCopy(100001));
    }

    /** @return array<string, array{0: string, 1: bool}> the mode, and whether the address is a structured one */
    public static function modesAndAddresses(): array
    {
        return [
            'off, an old address' => [AddressSchema::MODE_OFF, false],
            'soft, a structured address' => [AddressSchema::MODE_SOFT, true],
            'strict, a structured address' => [AddressSchema::MODE_STRICT, true],
        ];
    }

    #[DataProvider('modesAndAddresses')]
    public function test_the_money_of_an_order_is_what_the_cart_says_whatever_the_address_and_the_mode(string $mode, bool $structuredAddress): void
    {
        Schema::create('order_details_rewards', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('order_details_id');
            $table->string('reward_type')->nullable();
            $table->json('reward_details')->nullable();
            $table->decimal('reward_amount', 18, 12)->nullable()->default(0);
            $table->tinyInteger('reward_delivered')->default(0);
            $table->timestamps();
        });
        $this->setAddressMode($mode);
        $customer = $this->makeCustomer();
        $address = $structuredAddress ? $this->makeStructuredAddress($this->ids, $customer->id) : $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);
        DB::table('carts')->where('customer_id', $customer->id)->update(['quantity' => 2, 'price' => 100]);
        DB::table('business_settings')->insert(['type' => 'shipping_method', 'value' => 'inhouse_shipping']);
        DB::table('shipping_types')->insert(['seller_id' => 0, 'shipping_type' => 'order_wise']);
        DB::table('cart_shippings')->insert(['cart_group_id' => 'group-' . $customer->id . 'c', 'shipping_method_id' => 1, 'shipping_cost' => 25]);
        Cache::flush();
        $this->useTaxIncludedPrices();
        DB::table('coupons')->insert([
            'code' => 'SAVE15', 'coupon_type' => 'discount_on_purchase', 'discount_type' => 'amount', 'discount' => 15, 'min_purchase' => 0, 'max_discount' => 0,
            'limit' => 5, 'seller_id' => 0, 'customer_id' => 0, 'coupon_bearer' => 'inhouse', 'status' => 1, 'start_date' => '2020-01-01', 'expire_date' => '2099-12-31',
        ]);

        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id . '&coupon_code=SAVE15')->assertOk();

        $order = DB::table('orders')->where('id', 100001)->first();
        $this->assertEquals(
            ['order_amount' => 210, 'init_order_amount' => 210, 'shipping_cost' => 25, 'discount_amount' => 15, 'total_tax_amount' => 0],
            ['order_amount' => $order->order_amount, 'init_order_amount' => $order->init_order_amount, 'shipping_cost' => $order->shipping_cost, 'discount_amount' => $order->discount_amount, 'total_tax_amount' => $order->total_tax_amount],
            'two packs at 100, the 25 of shipping, the coupon of 15',
        );
        $this->assertSame(8, $this->stock(), 'two packs left the shelf');
    }

    public function test_while_the_mode_is_off_the_order_keeps_the_copy_the_checkout_has_always_kept(): void
    {
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id, overrides: ['zip' => '']);
        $this->putOneProductInTheCart($customer->id);
        $asTheCheckoutLoadsIt = (string) ShippingAddress::find($address->id);

        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id)->assertOk();

        $order = DB::table('orders')->where('id', 100001)->first();
        $this->assertSame($asTheCheckoutLoadsIt, $order->shipping_address_data);
        $this->assertSame($asTheCheckoutLoadsIt, $order->billing_address_data, 'billing falls back to the delivery address as before');
        $this->assertSame('', $this->storedCopy(100001)['zip']);
        $this->assertArrayNotHasKey('city_name_ar', $this->storedCopy(100001));
    }

    public function test_in_soft_mode_the_app_may_still_order_with_an_old_address_and_the_copy_says_it_is_old(): void
    {
        $this->setAddressMode(AddressSchema::MODE_SOFT);
        $customer = $this->makeCustomer();
        $address = $this->makeLegacyAddress($customer->id, overrides: ['zip' => '12211']);
        $this->putOneProductInTheCart($customer->id);

        $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id)->assertOk();

        $copy = $this->storedCopy(100001);
        $this->assertSame(['legacy', null, '12211', 'الرياض'], [$copy['address_schema'], $copy['city_id'], $copy['zip'], $copy['city']]);
    }

    public function test_an_order_can_still_be_placed_without_any_address(): void
    {
        $this->setAddressMode(AddressSchema::MODE_STRICT);
        $customer = $this->makeCustomer();
        $this->putOneProductInTheCart($customer->id);

        $this->asCustomer($customer)->getJson(self::COD)->assertOk();

        $order = DB::table('orders')->where('id', 100001)->first();
        $this->assertNull($order->shipping_address_data);
        $this->assertSame(0, (int) $order->shipping_address);
    }

    public function test_a_customer_cannot_order_with_the_address_of_another_customer_as_delivery_or_billing_address(): void
    {
        $customer = $this->makeCustomer();
        $stranger = $this->makeCustomer();
        $mine = $this->makeLegacyAddress($customer->id);
        $theirs = $this->makeLegacyAddress($stranger->id, overrides: ['address' => 'A stranger street', 'phone' => '0501111111']);
        $this->putOneProductInTheCart($customer->id);

        foreach ([['address_id' => $theirs->id], ['address_id' => $mine->id, 'billing_address_id' => $theirs->id], ['address_id' => 99999], ['address_id' => 'abc']] as $query) {
            $this->assertRefusedBeforeAnythingWasCreated($this->asCustomer($customer)->getJson(self::COD . '?' . http_build_query($query)), translate('address_not_found'));
        }
    }

    public function test_a_guest_cannot_order_with_the_address_of_another_guest_or_of_a_customer_with_the_same_number(): void
    {
        $this->putOneProductInTheCart(callerId: 7001, isGuest: true);
        $otherGuest = $this->makeLegacyAddress(7002, isGuest: true);
        $customerWithTheSameNumber = $this->makeLegacyAddress(7001);

        foreach ([$otherGuest->id, $customerWithTheSameNumber->id] as $addressId) {
            $this->assertRefusedBeforeAnythingWasCreated($this->getJson(self::COD . '?guest_id=7001&address_id=' . $addressId), translate('address_not_found'));
        }
    }

    public function test_a_guest_who_asks_for_an_account_with_an_address_that_is_not_theirs_gets_no_account(): void
    {
        $this->putOneProductInTheCart(callerId: 7001, isGuest: true);
        $theirs = $this->makeLegacyAddress(7002, isGuest: true, overrides: ['email' => 'victim@example.test', 'phone' => '0502222222']);

        $response = $this->getJson(self::COD . '?guest_id=7001&is_check_create_account=1&password=secret12&address_id=' . $theirs->id);

        $this->assertRefusedBeforeAnythingWasCreated($response, translate('address_not_found'));
        $this->assertSame(0, User::count(), 'no account was created from a stranger\'s details');
    }

    public function test_a_guest_who_registers_while_ordering_orders_with_the_address_made_as_a_guest(): void
    {
        $this->putOneProductInTheCart(callerId: 7001, isGuest: true);
        $address = $this->makeLegacyAddress(7001, isGuest: true, overrides: ['email' => 'new.customer@example.test', 'phone' => '0503333333']);

        $response = $this->getJson(self::COD . '?guest_id=7001&is_check_create_account=1&password=secret12&address_id=' . $address->id);

        $response->assertOk()->assertJsonPath('new_user', true);
        $newUser = User::where('email', 'new.customer@example.test')->firstOrFail();
        $order = DB::table('orders')->where('id', 100001)->first();
        $this->assertSame([$newUser->id, 0], [(int) $order->customer_id, (int) $order->is_guest]);
        $this->assertSame('King Fahd Rd 12', $this->storedCopy(100001)['address']);
    }

    public function test_a_customer_who_signed_in_after_adding_an_address_as_a_guest_can_use_it_when_the_request_names_that_guest(): void
    {
        $customer = $this->makeCustomer();
        $guestAddress = $this->makeLegacyAddress(7001, isGuest: true);
        $this->putOneProductInTheCart($customer->id);

        $this->assertRefusedBeforeAnythingWasCreated($this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $guestAddress->id), translate('address_not_found'));
        $this->assertRefusedBeforeAnythingWasCreated($this->asCustomer($customer)->getJson(self::COD . '?guest_id=7002&address_id=' . $guestAddress->id), translate('address_not_found'));

        $this->asCustomer($customer)->getJson(self::COD . '?guest_id=7001&address_id=' . $guestAddress->id)->assertOk();
        $this->assertSame(9, $this->stock());
    }

    public function test_strict_mode_stops_an_order_with_an_old_saudi_address_and_says_what_to_do(): void
    {
        $this->setAddressMode(AddressSchema::MODE_STRICT);
        $customer = $this->makeCustomer();
        $old = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);

        $this->assertRefusedBeforeAnythingWasCreated($this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $old->id), translate('address_complete_required'));
    }

    public function test_an_address_whose_city_was_switched_off_stops_a_strict_order(): void
    {
        $this->setAddressMode(AddressSchema::MODE_STRICT);
        $customer = $this->makeCustomer();
        $address = $this->makeStructuredAddress($this->ids, $customer->id);
        $this->putOneProductInTheCart($customer->id);
        AddressCity::whereKey($this->ids['riyadh'])->update(['is_active' => false]);
        AddressSchema::flush();

        $this->assertRefusedBeforeAnythingWasCreated($this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $address->id), translate('address_city_invalid'));
    }

    public function test_the_offline_payment_order_is_checked_the_same_way(): void
    {
        $customer = $this->makeCustomer();
        $mine = $this->makeLegacyAddress($customer->id);
        $theirs = $this->makeLegacyAddress($this->makeCustomer()->id);
        $this->putOneProductInTheCart($customer->id);

        $this->assertRefusedBeforeAnythingWasCreated($this->asCustomer($customer)->postJson(self::OFFLINE, ['address_id' => $theirs->id]), translate('address_not_found'));
        $this->assertRefusedBeforeAnythingWasCreated($this->asCustomer($customer)->postJson(self::OFFLINE, ['address_id' => $mine->id, 'billing_address_id' => $theirs->id]), translate('address_not_found'));

        $this->asCustomer($customer)->postJson(self::OFFLINE, ['address_id' => $mine->id])->assertOk()->assertJsonPath('order_ids.0', 100001);
        $this->assertSame($mine->id, (int) $this->storedCopy(100001)['id']);
    }

    public function test_the_wallet_order_is_checked_before_a_single_riyal_is_taken(): void
    {
        $customer = $this->makeCustomer(['wallet_balance' => 500]);
        $theirs = $this->makeLegacyAddress($this->makeCustomer()->id);
        $this->putOneProductInTheCart($customer->id);

        $this->assertRefusedBeforeAnythingWasCreated($this->asCustomer($customer)->getJson(self::WALLET . '?address_id=' . $theirs->id), translate('address_not_found'));
        $this->assertEquals(500, $customer->fresh()->wallet_balance);
    }

    public function test_the_old_error_shape_of_these_endpoints_is_kept(): void
    {
        $customer = $this->makeCustomer();
        $theirs = $this->makeLegacyAddress($this->makeCustomer()->id);
        $this->putOneProductInTheCart($customer->id);

        $json = $this->asCustomer($customer)->getJson(self::COD . '?address_id=' . $theirs->id)->assertStatus(403)->json();

        $this->assertArrayHasKey('message', $json);
        $this->assertIsString($json['message']);
    }

    /** The order writer called the way every controller calls it, for a customer signed in with a token: the request's user is that customer, as the API guest check makes it. */
    private function generateOrderFor(User $customer, array $data): array
    {
        $this->actingAs($customer, 'api');
        request()->setUserResolver(static fn () => $customer);

        return OrderManager::generateOrder(data: $data + [
            'is_guest' => 0, 'customer_id' => $customer->id, 'order_status' => 'pending', 'payment_method' => 'cash_on_delivery',
            'payment_status' => 'unpaid', 'transaction_ref' => '', 'requestObj' => request(),
        ]);
    }

    public function test_the_order_writer_itself_refuses_an_address_that_is_not_the_customers_even_when_a_caller_did_not_check(): void
    {
        $customer = $this->makeCustomer();
        $theirs = $this->makeLegacyAddress($this->makeCustomer()->id);
        $this->putOneProductInTheCart($customer->id);

        try {
            $this->generateOrderFor($customer, ['address_id' => $theirs->id, 'address_channel' => AddressChannel::Api]);
            $this->fail('The order writer should have refused the address.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('address', $exception->errors());
        }

        $this->assertSame(0, $this->ordersCount());
        $this->assertSame(10, $this->stock());
    }

    public function test_the_order_writer_treats_a_caller_that_names_no_channel_as_the_website(): void
    {
        $this->setAddressMode(AddressSchema::MODE_SOFT);
        $customer = $this->makeCustomer();
        $old = $this->makeLegacyAddress($customer->id);
        $this->putOneProductInTheCart($customer->id);

        try {
            $this->generateOrderFor($customer, ['address_id' => $old->id]);
            $this->fail('The website must complete an old Saudi address first.');
        } catch (ValidationException) {
            $this->assertSame(0, $this->ordersCount());
        }

        $unsavedStructured = $this->makeStructuredAddress($this->ids, 0, overrides: ['address' => 'Typed at checkout']);
        $orderIds = $this->generateOrderFor($customer, ['address_id' => $unsavedStructured->id]);

        $this->assertCount(1, $orderIds);
        $this->assertSame('Typed at checkout', $this->storedCopy($orderIds[0])['address']);
    }

    public function test_an_order_that_is_already_paid_keeps_the_customers_address_for_review_but_never_a_strangers(): void
    {
        $this->setAddressMode(AddressSchema::MODE_STRICT);
        $customer = $this->makeCustomer();
        $old = $this->makeLegacyAddress($customer->id, overrides: ['zip' => '12211']);
        $theirs = $this->makeLegacyAddress($this->makeCustomer()->id, overrides: ['address' => 'A stranger street']);
        $this->putOneProductInTheCart($customer->id);

        $oldOrder = $this->generateOrderFor($customer, ['address_id' => $old->id, 'address_channel' => AddressChannel::Api, 'enforce_address_rules' => false, 'payment_status' => 'paid', 'order_status' => 'confirmed']);
        $this->assertCount(1, $oldOrder, 'the money is taken: an old Saudi address does not stop the order');
        $this->assertSame(['legacy', '12211'], [$this->storedCopy($oldOrder[0])['address_schema'], $this->storedCopy($oldOrder[0])['zip']]);

        $this->putOneProductInTheCart($customer->id);
        $strangerOrder = $this->generateOrderFor($customer, ['address_id' => $theirs->id, 'billing_address_id' => $theirs->id, 'address_channel' => AddressChannel::Api, 'enforce_address_rules' => false, 'payment_status' => 'paid', 'order_status' => 'confirmed']);

        $row = DB::table('orders')->where('id', $strangerOrder[0])->first();
        $this->assertNull($row->shipping_address_data, 'nothing of the stranger lands in the order');
        $this->assertNull($row->billing_address_data);
        $this->assertSame([0, 0], [(int) $row->shipping_address, (int) $row->billing_address]);
    }
}
