<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\GatewayConfirmations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** The migrations of the engine run twice, go back while nothing is stored, and refuse to forget what is. */
final class TheTablesComeAndGoTest extends PaymentEngineTestCase
{
    public function test_they_run_twice_go_back_and_come_again(): void
    {
        DB::table(GatewayConfirmations::TABLE)->insert(['gateway' => 'paytabs', 'reference' => 'held-before', 'payment_request_id' => 'one', 'created_at' => now()]);
        $this->installTheTablesOfTheEngine();
        $this->goBack();

        self::assertFalse(Schema::hasTable('payment_attempts'));
        self::assertFalse(Schema::hasColumn('payment_gateway_accounts', 'governed_by_assignments'));
        self::assertFalse(Schema::hasColumn(GatewayConfirmations::TABLE, 'merchant'));
        self::assertFalse(app(GatewayConfirmations::class)->hold(gateway: 'paytabs', reference: 'held-before', paymentId: 'two'), 'The narrow key is back.');

        $this->installTheTablesOfTheEngine();
        self::assertSame(1, DB::table(GatewayConfirmations::TABLE)->count());
        self::assertFalse(app(GatewayConfirmations::class)->hold(gateway: 'paytabs', reference: 'held-before', paymentId: 'two', environment: 'live', merchant: 'M-1'));
        self::assertSame(1, DB::table(GatewayConfirmations::TABLE)->count());
    }

    public function test_what_a_payment_points_at_is_not_dropped(): void
    {
        $this->aShopThatCollects();
        $this->anAttempt();

        $refused = 0;
        foreach (glob(database_path('migrations/2027_08_01_100*.php')) as $migration) {
            try {
                (require $migration)->down();
            } catch (RuntimeException) {
                $refused++;
            }
        }

        self::assertSame(4, $refused, 'Accounts, assignments, offers and attempts are stored.');
        self::assertSame(1, DB::table('payment_attempts')->count());
    }

    private function goBack(): void
    {
        foreach (array_reverse(glob(database_path('migrations/2027_08_01_100*.php'))) as $migration) {
            (require $migration)->down();
        }
        app()->forgetInstance(EngineTables::class);
    }
}
