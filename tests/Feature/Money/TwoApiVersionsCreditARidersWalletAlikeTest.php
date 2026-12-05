<?php

namespace Tests\Feature\Money;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\Support\GrantsSellerMarkets;
use Tests\TestCase;

/**
 * `orders/order-detail-status/{id}` exists on both seller API versions and is the same method twice. Marking a delivery through v2
 * instead of v3 credited the rider a different sum for the same order.
 *
 * `RestAPI/v2/seller/OrderController::order_detail_status` wraps all five of its money figures in `BackEndHelper::currency_to_usd()` --
 * the wallet's `current_balance` and `cash_in_hand` on create and on update, and the courier's ledger row -- while
 * `RestAPI/v3/seller/OrderController::order_detail_status` adds the same figures as they are stored. The vendor panel
 * (`Vendor/Order/OrderController`) and the delivery man's own API (`RestAPI/v2/delivery_man/DeliveryManController`) also add them as
 * stored, so v2 of the seller API is the one surface of four that converts.
 *
 * Both columns are base money, and that was decided rather than assumed: `deliveryman_charge` is converted INTO base by the admin write
 * (`OrderRepository::updateAmountDate`, inside `withinOrderCurrency()`), and `order_amount` is computed at checkout from unit prices held
 * in base. So the conversion at credit time is a SECOND conversion of a figure already converted once.
 *
 * Measured with the riyal at 3.75: an order of 375 paid in cash credits the rider's `cash_in_hand` with 375 through v3 and with 100
 * through v2, and a 20 incentive pays 20 through v3 and 5.33 through v2. The rider is recorded as holding a quarter of the cash they
 * actually have, so a later handover of the real sum is refused as more than they hold -- and is paid a quarter of what they earned.
 *
 * Invisible under one currency, where `currency_to_usd` is the identity. The last case is that baseline and passes either way.
 *
 * What this does NOT settle: whether the seller app POSTS `deliveryman_charge` in base money. That is the separate recorded question
 * about the WRITE at `RestAPI/v2/seller/OrderController:152` and `RestAPI/v3/seller/OrderController:418`, a cross-repo contract. A second
 * conversion at credit time is not a fix for a doubtful write; it only cancels it for whichever rows happen to have been written through
 * the seller API, and leaves every other row wrong.
 */
class TwoApiVersionsCreditARidersWalletAlikeTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;
    use GrantsSellerMarkets;

    private const ORDER = 101;

    /** A second delivery by the same rider, which is how every wallet but the first reaches the `+=` branch rather than the create. */
    private const SECOND_ORDER = 105;

    private const RIDER = 8;

    private const RIYALS_TO_THE_DOLLAR = 3.75;

    /** The cash the customer hands the rider, as the order records it: base money. */
    private const PAID_IN_CASH = 375.0;

    /** What the rider earns for the delivery, as the order records it: base money. */
    private const INCENTIVE = 20.0;

    /** The second delivery, deliberately a different pair of figures so that one standing in for the other is visible. */
    private const PAID_IN_CASH_AGAIN = 150.0;

    private const INCENTIVE_AGAIN = 8.0;

    private const DELIVERED = 'delivered';

    /**
     * Tables the delivered step writes on BOTH versions. Scaffolding, not subject: a controller that answers 500 on a missing table
     * says nothing about which figure it credited.
     */
    /**
     * Every surface that CREDITS a rider when an order is delivered, and the service two of them hand the figures to.
     *
     * Four surfaces write one pair of columns, so they are read together: that is the lesson this file's own defect left. Two of them are
     * driven end to end by the cases above. The vendor panel and the delivery man's own API are not, because each needs a different guard
     * and a different world, and what is actually at stake is not their routing -- it is whether the figure they write is the stored one.
     * The service is here because the vendor panel's create branch hands it the figures rather than writing them itself, so a conversion
     * could hide one call away from the controller.
     */
    private const SURFACES_THAT_CREDIT_A_RIDER = [
        'app/Http/Controllers/RestAPI/v3/seller/OrderController.php',
        'app/Http/Controllers/RestAPI/v2/seller/OrderController.php',
        'app/Http/Controllers/Vendor/Order/OrderController.php',
        'app/Http/Controllers/RestAPI/v2/delivery_man/DeliveryManController.php',
        'app/Services/DeliveryManWalletService.php',
    ];

    /** The two spellings of the one operation that turns the money a person sees into the base money. Either one here is a second conversion. */
    private const TURNS_A_FIGURE_INTO_BASE_MONEY = ['currencyConverter', 'currency_to_usd'];

    private const SCAFFOLD_TABLES = [
        'admin_wallets', 'seller_wallets', 'transactions', 'order_transactions',
        'referral_customers', 'loyalty_point_transactions', 'wallet_transactions', 'order_status_histories',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->giveOrdersTheColumnsItsWritersWrite();
        $this->createTheRidersWalletAndItsLedger();
        $this->createTheWalletsTheDeliveredStepTouches();
        $this->quoteTheRiyalAgainstTheDollar();
        $this->giveTheOrderARiderAndCashToCollect();
    }

    protected function tearDown(): void
    {
        foreach ([...self::SCAFFOLD_TABLES, 'delivery_man_transactions', 'deliveryman_wallets'] as $table) {
            Schema::dropIfExists($table);
        }

        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_the_current_api_credits_the_rider_the_cash_the_order_records(): void
    {
        $this->markItDeliveredOn(version: 3);

        $this->assertSame(self::PAID_IN_CASH, $this->cashInHand(), 'The rider holds the cash the order says was paid in cash.');
        $this->assertSame(self::INCENTIVE, $this->earned(), 'And is owed the incentive the order records.');
    }

    public function test_the_legacy_api_credits_the_rider_the_same_cash_for_the_same_order(): void
    {
        $this->markItDeliveredOn(version: 2);

        $this->assertSame(
            self::PAID_IN_CASH,
            $this->cashInHand(),
            'One delivery of one order puts the same cash in the rider\'s hands whichever version of the endpoint recorded it.'
                . ' Converting a stored base figure a second time records 100 of a 375 collection.',
        );
        $this->assertSame(self::INCENTIVE, $this->earned(), 'And pays the same incentive, not a quarter of it.');
    }

    public function test_the_ledger_row_is_the_incentive_the_order_records(): void
    {
        $this->markItDeliveredOn(version: 2);

        $this->assertSame(
            self::INCENTIVE,
            (float) DB::table('delivery_man_transactions')
                ->where(['delivery_man_id' => self::RIDER, 'transaction_type' => 'deliveryman_charge'])
                ->value('credit'),
            'The courier\'s ledger row is the charge the order holds.',
        );
    }

    /**
     * The second delivery, which is the branch every rider but a brand-new one takes. Worth its own case because the create and the add
     * are separate statements: three mutations of the add stayed green against the first four cases here, which only ever reached the
     * create.
     */
    public function test_the_current_api_adds_to_a_wallet_the_rider_already_holds(): void
    {
        $this->markItDeliveredOn(version: 3);
        $this->markItDeliveredOn(version: 3, order: self::SECOND_ORDER);

        $this->assertSame(
            self::PAID_IN_CASH + self::PAID_IN_CASH_AGAIN,
            $this->cashInHand(),
            'Two collections are the two sums added, not the second converted.',
        );
        $this->assertSame(self::INCENTIVE + self::INCENTIVE_AGAIN, $this->earned(), 'And two incentives likewise.');
    }

    public function test_the_legacy_api_adds_the_same_to_a_wallet_the_rider_already_holds(): void
    {
        $this->markItDeliveredOn(version: 2);
        $this->markItDeliveredOn(version: 2, order: self::SECOND_ORDER);

        $this->assertSame(
            self::PAID_IN_CASH + self::PAID_IN_CASH_AGAIN,
            $this->cashInHand(),
            'The legacy version adds the same two sums to a wallet that already exists.',
        );
        $this->assertSame(self::INCENTIVE + self::INCENTIVE_AGAIN, $this->earned(), 'And the same two incentives.');
    }

    /** The Saudi baseline: one currency, so the conversion is the identity and both versions always agreed. Green either way. */
    public function test_with_a_single_currency_both_versions_credit_the_stored_figure(): void
    {
        $this->setSetting('currency_model', 'single_currency');

        $this->markItDeliveredOn(version: 2);

        $this->assertSame(self::PAID_IN_CASH, $this->cashInHand(), 'Under one currency the stored figure is the credited figure.');
        $this->assertSame(self::INCENTIVE, $this->earned(), 'For the incentive too.');
    }

    /**
     * THE RULE, ASKED OF ALL FOUR SURFACES AT ONCE: a figure on its way INTO a rider's wallet is never converted.
     *
     * The cases above prove it of the two seller versions by driving them. This asks it of the other two, and of the service, by reading
     * what they write -- which is the half that generalises. The question that settles each of these sites is not "does this convert?" but
     * "what unit is this column in?", and the answer is the same for all four: `order_amount` and `deliveryman_charge` are stored in base
     * money, so there is nothing left to convert and a conversion here is the second one.
     *
     * The mirror of this rule is in TheRidersCashInHandMovesInOneMoneyTest, where a DEBIT reads its figure from the request -- the money the
     * seller typed -- and so MUST convert. Same column, opposite rule, because the source is different. Both are needed: either one alone
     * would pass on a surface that got the other end wrong.
     */
    public function test_no_surface_converts_the_stored_figure_it_credits_a_rider_with(): void
    {
        foreach (self::SURFACES_THAT_CREDIT_A_RIDER as $surface) {
            $credits = $this->statementsThatPutMoneyInARidersWallet((string) file_get_contents(base_path($surface)));

            $this->assertNotSame(
                [],
                $credits,
                $surface . ' should hold at least one statement that puts money in a rider\'s wallet. Reading none means a column or a '
                    . 'parameter was renamed and this census quietly stopped covering the surface it names, which is worse than failing.',
            );

            foreach ($credits as $statement) {
                foreach (self::TURNS_A_FIGURE_INTO_BASE_MONEY as $helper) {
                    $this->assertStringNotContainsString(
                        $helper . '(',
                        $statement,
                        $surface . ' converts a figure on its way into a rider\'s wallet: ' . $statement . ' -- the column is kept in base '
                            . 'money and the order already stores it that way, so this is a SECOND conversion. It is exactly the defect v2 '
                            . 'of the seller API carried, and exactly what the other three surfaces never did.',
                    );
                }
            }
        }
    }

    /**
     * Every statement that puts money into a rider's wallet, or works out the figure that will go there.
     *
     * Both spellings are read, because the vendor panel hands its figures to a service as `cashInHand` and `deliverymanCharge` while every
     * other surface names the columns. A census that read only the column names would have covered three surfaces and reported five. A
     * debit is excluded on purpose: it reads the request and the opposite rule applies to it.
     *
     * @return list<string>
     */
    private function statementsThatPutMoneyInARidersWallet(string $source): array
    {
        $statements = [];

        foreach (explode(';', $source) as $statement) {
            $tidy = trim(preg_replace('/\s+/', ' ', $statement) ?? '');

            if (!preg_match('/cash_in_hand|cashInHand/', $tidy) || str_contains($tidy, '-=')) {
                continue;
            }

            if (!preg_match('/\+=|=>|:/', $tidy)) {
                continue;
            }

            $statements[] = $tidy;
        }

        return $statements;
    }

    private function markItDeliveredOn(int $version, int $order = self::ORDER): void
    {
        $uri = 'orders/order-detail-status/' . $order;
        $body = ['id' => $order, 'order_status' => self::DELIVERED];

        $answer = $version === 2
            ? $this->legacySellerApi('put', $uri, $body)
            : $this->sellerApi('put', $uri, $body);

        $answer->assertOk();

        $this->assertSame(
            self::DELIVERED,
            DB::table('orders')->where('id', $order)->value('order_status'),
            'v' . $version . ' should have recorded delivery of ' . $order
                . '; a status that did not move credits nothing and proves nothing.',
        );
    }

    private function cashInHand(): float
    {
        return (float) DB::table('deliveryman_wallets')->where('delivery_man_id', self::RIDER)->value('cash_in_hand');
    }

    private function earned(): float
    {
        return (float) DB::table('deliveryman_wallets')->where('delivery_man_id', self::RIDER)->value('current_balance');
    }

    private function createTheRidersWalletAndItsLedger(): void
    {
        Schema::dropIfExists('deliveryman_wallets');
        Schema::dropIfExists('delivery_man_transactions');

        Schema::create('deliveryman_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('delivery_man_id');
            $table->decimal('current_balance', 40, 20)->default(0);
            $table->decimal('cash_in_hand', 40, 20)->default(0);
            $table->decimal('pending_withdraw', 40, 20)->default(0);
            $table->decimal('total_withdraw', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::create('delivery_man_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('delivery_man_id');
            $table->unsignedBigInteger('user_id')->default(0);
            $table->string('user_type')->nullable();
            $table->string('transaction_id')->nullable();
            $table->decimal('debit', 40, 20)->default(0);
            $table->decimal('credit', 40, 20)->default(0);
            $table->string('transaction_type')->nullable();
            $table->timestamps();
        });
    }

    /**
     * `OrderManager::getWalletManageOnOrderStatusChange` runs on a delivery on BOTH versions, so these are shared scaffolding and not
     * part of what is being measured: a controller that answers 500 on a missing table says nothing about which figure it credited.
     */
    private function createTheWalletsTheDeliveredStepTouches(): void
    {
        foreach (self::SCAFFOLD_TABLES as $table) {
            Schema::dropIfExists($table);
        }

        // `shops.author_type` -- the column the step's shop lookup filters on -- was added here because the shared world did not have it.
        // It does now (BuildsSellerMarketWorld declares the table from `Shop::$fillable` and every migration that touches it), and adding
        // it a second time is `duplicate column name: author_type`, which is what the branches meeting made of it. The reason it has to be
        // there is kept, because it is not obvious: SQLite reads an unresolvable quoted identifier as a string literal rather than
        // failing, so without the column the lookup matched nothing and the step died on a null shop -- the shape of a missing scaffold,
        // not of a credit.

        // The current version clears the pause flag and stamps the refund window as it records a status; the legacy one does neither.
        Schema::table('orders', static function (Blueprint $table): void {
            $table->string('is_pause', 20)->default(0);   // 2022_10_29_182930: a string of 20, cast to boolean by App\Models\Order
        });

        Schema::table('order_details', static function (Blueprint $table): void {
            $table->timestamp('refund_started_at')->nullable();
        });

        DB::table('shops')->update(['author_type' => 'vendor']);

        Schema::create('admin_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('admin_id');
            $table->decimal('inhouse_earning', 40, 20)->default(0);
            $table->decimal('withdrawn', 40, 20)->default(0);
            $table->decimal('commission_earned', 40, 20)->default(0);
            $table->decimal('delivery_charge_earned', 40, 20)->default(0);
            $table->decimal('pending_amount', 40, 20)->default(0);
            $table->decimal('total_tax_collected', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::create('seller_wallets', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('seller_id');
            $table->decimal('withdrawn', 40, 20)->default(0);
            $table->decimal('commission_given', 40, 20)->default(0);
            $table->decimal('total_earning', 40, 20)->default(0);
            $table->decimal('pending_withdraw', 40, 20)->default(0);
            $table->decimal('delivery_charge_earned', 40, 20)->default(0);
            $table->decimal('collected_cash', 40, 20)->default(0);
            $table->decimal('total_tax_collected', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::create('order_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->string('transaction_id')->nullable();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->unsignedBigInteger('shop_id')->nullable();
            $table->string('seller_is')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->decimal('order_amount', 40, 20)->default(0);
            $table->decimal('seller_amount', 40, 20)->default(0);
            $table->decimal('admin_commission', 40, 20)->default(0);
            $table->string('received_by')->nullable();
            $table->string('status')->nullable();
            $table->decimal('delivery_charge', 40, 20)->default(0);
            $table->decimal('tax', 40, 20)->default(0);
            $table->string('delivered_by')->nullable();
            $table->string('payment_method')->nullable();
            $table->timestamps();
        });

        Schema::create('referral_customers', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->boolean('delivered_notify')->default(false);
            $table->timestamps();
        });

        Schema::create('loyalty_point_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('transaction_id')->nullable();
            $table->string('transaction_type', 191)->nullable();
            $table->string('reference', 191)->nullable();
            $table->decimal('balance', 40, 20)->default(0);
            $table->decimal('credit', 40, 20)->default(0);
            $table->decimal('debit', 40, 20)->default(0);
            $table->timestamps();
        });

        Schema::create('wallet_transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('transaction_id')->nullable();
            $table->decimal('credit', 40, 20)->default(0);
            $table->decimal('debit', 40, 20)->default(0);
            $table->decimal('admin_bonus', 40, 20)->default(0);
            $table->decimal('balance', 40, 20)->default(0);
            $table->string('transaction_type')->nullable();
            $table->string('reference')->nullable();
            $table->string('payment_method')->nullable();
            $table->timestamps();
        });

        Schema::create('order_status_histories', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_type')->nullable();
            $table->string('status')->nullable();
            $table->string('cause')->nullable();   // 2022_10_17_114744_create_order_status_histories_table declares it string
            $table->timestamps();
        });

        Schema::create('transactions', static function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('payment_for')->nullable();
            $table->unsignedBigInteger('payer_id')->nullable();
            $table->unsignedBigInteger('payment_receiver_id')->nullable();
            $table->string('paid_by')->nullable();
            $table->string('paid_to')->nullable();
            $table->string('payment_status')->nullable();
            $table->decimal('amount', 40, 20)->default(0);
            $table->string('transaction_type')->nullable();
            $table->timestamps();
        });
    }

    private function quoteTheRiyalAgainstTheDollar(): void
    {
        DB::table('currencies')->insert([
            'id' => 2, 'name' => 'US Dollar', 'symbol' => '$', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1,
            'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
        ]);

        DB::table('currencies')->where('id', 1)->update(['exchange_rate' => self::RIYALS_TO_THE_DOLLAR]);

        $this->setSetting('currency_model', 'multi_currency');
    }

    private function giveTheOrderARiderAndCashToCollect(): void
    {
        DB::table('delivery_men')->insert([
            'id' => self::RIDER, 'seller_id' => self::SELLER, 'f_name' => 'Rider', 'l_name' => 'One',
            'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
        ]);

        $delivered = [
            self::ORDER => [self::PAID_IN_CASH, self::INCENTIVE],
            self::SECOND_ORDER => [self::PAID_IN_CASH_AGAIN, self::INCENTIVE_AGAIN],
        ];

        foreach ($delivered as $order => [$cash, $incentive]) {
            DB::table('orders')->where('id', $order)->update([
                'delivery_man_id' => self::RIDER,
                'payment_method' => 'cash_on_delivery',
                'order_amount' => $cash,
                'deliveryman_charge' => $incentive,
                'order_status' => 'processing',
                // Both versions refuse to deliver an unpaid order, so the payment is settled first and the market is left out of it.
                'payment_status' => 'paid',
            ]);
        }
    }

    private function setSetting(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        clearWebConfigCacheKeys();
    }
}
