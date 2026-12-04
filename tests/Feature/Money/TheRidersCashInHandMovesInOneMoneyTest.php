<?php

namespace Tests\Feature\Money;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BuildsSellerMarketWorld;
use Tests\TestCase;

/**
 * A rider's cash in hand is kept in the platform's base money, and the seller app was debiting it with the figure the seller typed.
 *
 * Every site that CREDITS `deliveryman_wallets.cash_in_hand` adds the order's stored `order_amount`, which is base money; and the two
 * surfaces a human uses to take cash off a rider both convert before they subtract -- `Admin\Deliveryman\DeliveryManCashCollectController`
 * and `Vendor\DeliveryMan\DeliveryManWalletController` each compute `currencyConverter(amount:)` once and use that one figure for the
 * guard, the ledger row and the debit. The seller API's `cash_receive` converted for the guard and for the ledger row and then subtracted
 * `$request->input('amount')` raw, so three statements about one sum were in two different units.
 *
 * With the riyal quoted at 3.75 to the dollar and a rider holding 100, a seller receiving the whole 375 passed the guard (375 -> 100, not
 * more than 100), was recorded in the ledger as 100 -- and left the wallet at **-275**. The rider is then shown as owing money they have
 * already handed over, and every later guard on that wallet reads a balance the ledger disagrees with by the exchange rate.
 *
 * Invisible under one currency, which is why it has survived: `currency_to_usd` is the identity when `currency_model` is not
 * `multi_currency`, so the Saudi baseline debits exactly what it always debited. The last case here is that baseline, and it has to pass
 * both before and after the fix.
 */
class TheRidersCashInHandMovesInOneMoneyTest extends TestCase
{
    use BuildsSellerMarketWorld;
    use DatabaseTransactions;

    private const CASH_RECEIVE = 'delivery-man/cash-receive';

    private const RIDER = 7;

    /** What the rider holds, in the base money the column is kept in. */
    private const HELD = 100.0;

    /** The riyal against the dollar, so that a typed figure and a stored figure cannot be mistaken for each other. */
    private const RIYALS_TO_THE_DOLLAR = 3.75;

    /**
     * The whole of what the rider holds, named in riyals: 375 / 3.75 = 100.
     *
     * Written as the product rather than as 375 so that the relation to HELD is the subject and a reader cannot take it for a figure
     * that happens to work.
     */
    private const THE_WHOLE_BALANCE_IN_RIYALS = self::HELD * self::RIYALS_TO_THE_DOLLAR;

    /**
     * Every surface that takes cash off a rider. The census case below reads each one's debit, so a fourth surface added without a
     * conversion is caught by the file it is added to rather than by nothing.
     */
    private const SURFACES_THAT_DEBIT_A_RIDER = [
        'app/Http/Controllers/RestAPI/v3/seller/DeliveryManCashCollectController.php',
        'app/Http/Controllers/Admin/Deliveryman/DeliveryManCashCollectController.php',
        'app/Http/Controllers/Vendor/DeliveryMan/DeliveryManWalletController.php',
    ];

    /** The two helpers that turn a typed figure into the money the balance is kept in. They are the same operation by two names. */
    private const TURNS_A_TYPED_FIGURE_INTO_BASE_MONEY = ['currencyConverter', 'currency_to_usd'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildSellerMarketWorld();
        $this->createTheRidersWalletAndItsLedger();
        $this->quoteTheRiyalAgainstTheDollar();
        $this->giveTheSellerARiderHoldingCash();
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('delivery_man_transactions');
        Schema::dropIfExists('deliveryman_wallets');
        $this->tearDownSellerMarketWorld();

        parent::tearDown();
    }

    public function test_the_balance_falls_by_the_same_figure_the_ledger_records(): void
    {
        $this->sellerApi('POST', self::CASH_RECEIVE, [
            'deliveryman_id' => self::RIDER,
            'amount' => self::THE_WHOLE_BALANCE_IN_RIYALS,
        ])->assertOk();

        $this->assertSame(
            self::HELD,
            (float) DB::table('delivery_man_transactions')->where('delivery_man_id', self::RIDER)->value('credit'),
            'The ledger should record the handover in the money the balance is kept in.',
        );

        $this->assertSame(
            self::HELD,
            self::HELD - $this->cashInHand(),
            'The wallet should fall by exactly what the ledger says left it. A debit of the typed 375 against a balance of 100 moves it by 375.',
        );
    }

    public function test_a_rider_who_hands_over_the_whole_balance_is_not_left_owing_it(): void
    {
        $this->sellerApi('POST', self::CASH_RECEIVE, [
            'deliveryman_id' => self::RIDER,
            'amount' => self::THE_WHOLE_BALANCE_IN_RIYALS,
        ])->assertOk();

        $this->assertSame(
            0.0,
            $this->cashInHand(),
            'A rider who hands over everything holds nothing, and is never recorded as owing the platform money they have already given it.',
        );
    }

    public function test_part_of_the_balance_leaves_the_rest_behind(): void
    {
        $half = self::THE_WHOLE_BALANCE_IN_RIYALS / 2;

        $this->sellerApi('POST', self::CASH_RECEIVE, ['deliveryman_id' => self::RIDER, 'amount' => $half])->assertOk();

        $this->assertSame(self::HELD / 2, $this->cashInHand(), 'Half the balance handed over leaves the other half.');
        $this->assertSame(
            self::HELD / 2,
            (float) DB::table('delivery_man_transactions')->where('delivery_man_id', self::RIDER)->value('credit'),
            'And the ledger row is that same half.',
        );
    }

    public function test_more_than_the_rider_holds_is_refused_and_nothing_moves(): void
    {
        $this->sellerApi('POST', self::CASH_RECEIVE, [
            'deliveryman_id' => self::RIDER,
            'amount' => self::THE_WHOLE_BALANCE_IN_RIYALS + 0.04,
        ])->assertStatus(403);

        $this->assertSame(self::HELD, $this->cashInHand(), 'A refused handover moves no money.');
        $this->assertSame(
            0,
            DB::table('delivery_man_transactions')->where('delivery_man_id', self::RIDER)->count(),
            'And writes no ledger row.',
        );
    }

    /**
     * The Saudi baseline. With one currency the typed figure IS the base figure, so the fix must leave this arithmetic untouched; it is
     * green before the fix as well, and that is the point of having it.
     */
    public function test_with_a_single_currency_the_typed_figure_is_the_figure_debited(): void
    {
        $this->setSetting('currency_model', 'single_currency');

        $this->sellerApi('POST', self::CASH_RECEIVE, ['deliveryman_id' => self::RIDER, 'amount' => 40])->assertOk();

        $this->assertSame(60.0, $this->cashInHand(), 'Under one currency 40 off 100 is 60, exactly as it has always been.');
        $this->assertSame(
            40.0,
            (float) DB::table('delivery_man_transactions')->where('delivery_man_id', self::RIDER)->value('credit'),
            'And the ledger records the 40 that was typed.',
        );
    }

    /**
     * The rule the three surfaces share, read from their source: a statement that subtracts from `cash_in_hand` either names no request
     * figure at all, or converts the one it names. Naming the request is not itself the fault -- the admin surface subtracts
     * `currencyConverter(amount: $request['amount'])` and is right to -- the fault is subtracting a figure in the money the seller sees
     * from a column kept in the base money.
     *
     * The seller API now converts once into a local figure and uses it four times, which is what stops the guard, the ledger row and the
     * debit drifting into different units again: the cause here was three statements about one sum, not one missing call.
     */
    public function test_no_surface_subtracts_a_figure_it_took_straight_from_the_request(): void
    {
        foreach (self::SURFACES_THAT_DEBIT_A_RIDER as $surface) {
            $source = (string) file_get_contents(base_path($surface));
            $debits = $this->statementsThatTakeFromCashInHand($source);

            $this->assertNotSame([], $debits, $surface . ' should hold at least one statement that takes cash off a rider.');

            foreach ($debits as $statement) {
                if (!str_contains($statement, '$request')) {
                    continue;
                }

                $this->assertTrue(
                    $this->namesAConversion($statement),
                    $surface . ' subtracts a figure it reads straight from the request: ' . $statement
                        . ' -- the request carries the money the seller sees, and this column is kept in the base money.',
                );
            }

            $this->assertTrue(
                $this->namesAConversion($source),
                $surface . ' takes cash off a rider and never turns the typed figure into base money.',
            );
        }
    }

    /**
     * Each statement in which `cash_in_hand` loses value, to its semicolon. Read as statements and not as a count: a narrowing or a
     * different figure added AFTER the opening of the statement is exactly what a count cannot see.
     *
     * @return list<string>
     */
    private function statementsThatTakeFromCashInHand(string $source): array
    {
        $statements = [];

        foreach (explode(';', $source) as $statement) {
            if (!str_contains($statement, 'cash_in_hand')) {
                continue;
            }

            if (!str_contains($statement, '-=') && !preg_match('/cash_in_hand.{0,24}\]\s*-\s|\bcash_in_hand\'\]\s*-\s/', $statement)) {
                continue;
            }

            $statements[] = trim(preg_replace('/\s+/', ' ', $statement) ?? '');
        }

        return $statements;
    }

    private function namesAConversion(string $source): bool
    {
        foreach (self::TURNS_A_TYPED_FIGURE_INTO_BASE_MONEY as $helper) {
            if (str_contains($source, $helper . '(')) {
                return true;
            }
        }

        return false;
    }

    private function cashInHand(): float
    {
        return (float) DB::table('deliveryman_wallets')->where('delivery_man_id', self::RIDER)->value('cash_in_hand');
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

        Schema::table('delivery_men', static function (Blueprint $table): void {
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->string('fcm_token')->nullable();
            $table->string('app_language')->nullable();
        });
    }

    /** Multi-currency with the riyal the default, so that a typed riyal figure and a stored dollar figure are different numbers. */
    private function quoteTheRiyalAgainstTheDollar(): void
    {
        DB::table('currencies')->insert([
            'id' => 2, 'name' => 'US Dollar', 'symbol' => '$', 'code' => 'USD', 'exchange_rate' => 1, 'status' => 1,
            'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
        ]);

        DB::table('currencies')->where('id', 1)->update(['exchange_rate' => self::RIYALS_TO_THE_DOLLAR]);

        $this->setSetting('currency_model', 'multi_currency');
    }

    private function giveTheSellerARiderHoldingCash(): void
    {
        DB::table('delivery_men')->insert([
            'id' => self::RIDER, 'seller_id' => self::SELLER, 'f_name' => 'Rider', 'l_name' => 'One',
            'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
        ]);

        DB::table('deliveryman_wallets')->insert([
            'delivery_man_id' => self::RIDER, 'cash_in_hand' => self::HELD,
            'created_at' => '2026-11-01 08:00:00', 'updated_at' => '2026-11-01 08:00:00',
        ]);
    }

    private function setSetting(string $type, string $value): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => $type], ['value' => $value]);
        clearWebConfigCacheKeys();
    }
}
