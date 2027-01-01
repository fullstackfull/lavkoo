<?php

namespace Tests\Feature\Fulfillment\Oto;

use App\Models\OtoParcelUnit;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\Providers\Oto\OtoParcels;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\Fulfillment\OtoSimulator;
use Throwable;

/** Two hands on one order at the same moment, as two processes with two connections. A database in memory has only one, so it runs on a real server. */
class TwoAtOnceThroughOtoTest extends OtoTestCase
{
    private const HANDS = 4;

    public function test_the_same_units_asked_for_at_once_go_into_one_parcel(): void
    {
        $this->needsARealServer();
        $order = $this->orderOf([1 => [2, 80.0]]);
        $asked = $this->planOf($order, $this->accountThatSends());

        $made = $this->atOnce(static fn (): bool => app(OtoParcels::class)->make($asked)->exists);

        $this->assertSame(1, $made, 'one hand made it, the others were told that nothing is left');
        $this->assertSame([1, 2], [ProviderFulfillment::count(), (int) OtoParcelUnit::sum('quantity')]);
    }

    public function test_a_parcel_released_at_once_is_ordered_once(): void
    {
        $this->needsARealServer();
        $shipment = $this->parcelOf($this->orderOf([1 => [1, 40.0]]), $this->accountThatSends());

        $sent = $this->atOnce(function () use ($shipment): bool {
            app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $shipment->id, manual: true);

            return $this->oto->callsTo('createOrder') === 1;
        });

        $this->assertSame(1, $sent);
        $this->assertSame(1, (int) $shipment->refresh()->attempts);
    }

    public function test_cash_in_a_currency_of_three_decimals_adds_up_to_the_last_one(): void
    {
        config(['fulfillment.currency' => 'KWD', 'fulfillment.settlement_currency' => WhatACourierIsPaidIn::THE_ORDERS_MARKET]);
        Schema::table('orders', static function (Blueprint $table): void {
            $table->string('currency_code', 8)->nullable();
            $table->decimal('currency_rate', 18, 8)->nullable();
        });
        (require database_path('migrations/2026_12_14_100000_carry_three_decimals_on_provider_fulfillment_money.php'))->up();
        DB::table('currencies')->insert(['name' => 'Kuwaiti Dinar', 'symbol' => 'KWD', 'code' => 'KWD', 'exchange_rate' => 1, 'status' => 1]);
        $account = $this->accountThatSends(settings: ['settlement_currencies' => ['KWD'], 'cod_supported' => true], facts: ['currency' => 'KWD', 'options' => array_map(static fn (array $offer): array => ['currency' => 'KWD'] + $offer, OtoSimulator::offers())]);
        $order = $this->orderOf([1 => [3, 10.0]], overrides: [
            'payment_method' => 'cash_on_delivery', 'payment_status' => 'unpaid', 'order_amount' => 10.1, 'currency_code' => 'KWD', 'currency_rate' => 1,
        ]);

        $parcels = array_map(fn (int $ignored): ProviderFulfillment => $this->parcelOf($order, $account, [1 => 1])->refresh(), [1, 2, 3]);

        $this->assertSame(['3.366', '3.366', '3.368'], array_map(static fn (ProviderFulfillment $parcel): string => number_format((float) $parcel->cod_amount, 3), $parcels));
        $this->assertSame('KWD', $parcels[0]->currency);
    }

    private function needsARealServer(): void
    {
        if (!ConcurrentRunner::available() || !function_exists('pcntl_fork')) {
            $this->markTestSkipped('needs two connections to one database: phpunit.mysql.xml');
        }
    }

    /** @param callable(): bool $work @return int for how many of the hands it answered true */
    private function atOnce(callable $work): int
    {
        DB::disconnect();
        $start = microtime(true) + 0.5;
        $hands = array_map(static function () use ($work, $start): int {
            $hand = pcntl_fork();
            if ($hand !== 0) {
                return $hand;
            }
            DB::reconnect();
            time_sleep_until($start);
            try {
                $done = $work();
            } catch (Throwable) {
                $done = false;
            }
            // Killed and not ended: a process that ends by itself would print the end of the test run a second time.
            posix_kill(getmypid(), $done ? SIGUSR1 : SIGKILL);
            exit;
        }, range(1, self::HANDS));
        $answers = array_map(static function (int $hand): int {
            pcntl_waitpid($hand, $status);

            return pcntl_wtermsig($status);
        }, $hands);
        DB::reconnect();

        return count(array_keys($answers, SIGUSR1, true));
    }
}
