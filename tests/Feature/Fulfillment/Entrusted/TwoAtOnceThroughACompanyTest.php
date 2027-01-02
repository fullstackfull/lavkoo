<?php

namespace Tests\Feature\Fulfillment\Entrusted;

use App\Enums\Fulfillment\StepOfAParcel;
use App\Models\CarrierParcelStep;
use App\Models\CarrierParcelUnit;
use App\Models\EntrustedErrand;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\OwnGoods\ParcelsOfOwnGoods;
use App\Services\Fulfillment\OwnGoods\StepsOfAParcel;
use App\Services\Fulfillment\ProviderOrderDispatcher;
use Illuminate\Support\Facades\DB;
use Tests\Support\Concurrency\ConcurrentRunner;
use Throwable;

/** Several hands on one order at the same moment, each with its own connection: phpunit.mysql.xml. */
class TwoAtOnceThroughACompanyTest extends EntrustedTestCase
{
    private const HANDS = 4;

    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available() || !function_exists('pcntl_fork')) {
            $this->markTestSkipped('needs two connections to one database: phpunit.mysql.xml');
        }
    }

    public function test_the_same_units_asked_for_at_once_go_into_one_parcel(): void
    {
        $asked = $this->requestOf($this->orderOf([1 => [2, 200.0]]), $this->prepared($this->bostaShipping()));

        $this->assertSame(1, $this->atOnce(static fn (): bool => app(ParcelsOfOwnGoods::class)->make($asked)->exists));
        $this->assertSame([1, 2], [ProviderFulfillment::count(), (int) CarrierParcelUnit::sum('quantity')]);
    }

    public function test_a_parcel_released_at_once_is_booked_once(): void
    {
        $shipment = $this->parcelOf($this->orderOf([1 => [1, 100.0]]), $this->prepared($this->bostaShipping()));

        $sent = $this->atOnce(function () use ($shipment): bool {
            app(ProviderOrderDispatcher::class)->dispatch(fulfillmentId: $shipment->id, manual: true);

            return $this->bosta->callsTo('createDelivery') === 1;
        });

        $this->assertSame([1, 1], [$sent, (int) $shipment->refresh()->attempts]);
    }

    public function test_goods_asked_back_at_once_come_back_once(): void
    {
        $shipment = $this->release($this->parcelOf($this->orderOf([1 => [2, 200.0]]), $this->prepared($this->bostaShipping())));
        $shipment->forceFill(['status' => 'delivered'])->save();

        $sent = $this->atOnce(static fn (): bool => app(StepsOfAParcel::class)->ask($shipment, StepOfAParcel::BringBack, bin2hex(random_bytes(4)), by: 1)->exists);

        $this->assertSame([1, 1, 2], [$sent, EntrustedErrand::count(), array_sum(CarrierParcelStep::sole()->units)]);
    }

    /** @param callable(): bool $work @return int for how many of the hands it answered true */
    private function atOnce(callable $work): int
    {
        DB::disconnect();
        $start = microtime(true) + 1.5;
        $hands = array_map(static function () use ($work, $start): int {
            $hand = pcntl_fork();
            if ($hand !== 0) {
                return $hand;
            }
            DB::reconnect();
            usleep((int) max(0, ($start - microtime(true)) * 1_000_000));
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
