<?php

namespace Tests\Feature\Odoo\Engine;

use App\Enums\Odoo\InboundResult;
use App\Enums\Odoo\OdooDomain;
use App\Enums\Odoo\SyncDirection;
use App\Models\Odoo\OdooCursor;
use App\Models\Odoo\OdooHeard;
use App\Services\Odoo\Contracts\HearsOdoo;
use App\Services\Odoo\Data\OdooScope;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Engine\HearingRun;
use Closure;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\Odoo\HearsAlone;
use Tests\Support\Odoo\OdooInMemory;

/**
 * A long list is taken in to its end, each record once, in a memory that does not grow with it. `ODOO_MANY=100000` measures it and says what it took; by itself it reads
 * enough of them to show that the memory stays.
 */
class ManyRecordsTest extends OdooEngineTestCase
{
    use HearsAlone;

    private const OF_ONE_SECOND = 2500;

    private const PAGE = 500;

    public function test_every_contact_of_a_long_list_is_taken_once_and_the_memory_stays(): void
    {
        $many = (int) (getenv('ODOO_MANY') ?: 5000);
        $this->travelTo('2027-07-10 08:00:00 UTC');
        $this->setOdooPolicy($this->scope(), OdooDomain::Partners, SyncDirection::FromOdoo, ['batch_size' => self::PAGE]);
        foreach (range(1, $many) as $one) {
            $this->odoo->now = date('Y-m-d H:i:s', strtotime('2027-07-01 00:00:00') + intdiv($one, self::OF_ONE_SECOND)) . '.5';
            $this->odoo->put('res.partner', ['name' => 'Contact ' . $one, 'ref' => 'C' . $one, 'email' => "c{$one}@shop.test", 'company_id' => 1]);
        }
        $hearer = new class implements HearsOdoo {
            public int $taken = 0;

            /** @var list<int> bytes kept after each page */
            public array $memory = [];

            public function domain(): OdooDomain
            {
                return OdooDomain::Partners;
            }

            public function model(): string
            {
                return 'res.partner';
            }

            public function fields(OdooScope $scope): array
            {
                return ['name', 'email', 'ref'];
            }

            public function where(OdooScope $scope): array
            {
                return [];
            }

            public function alsoChangesWith(): array
            {
                return [];
            }

            public function preview(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                return InboundResult::Created;
            }

            public function take(OdooScope $scope, RemoteRecord $record): InboundResult
            {
                if (++$this->taken % 500 === 0) {
                    // Finished calls lie in cycles until PHP clears them away. What is left then is what is kept.
                    gc_collect_cycles();
                    $this->memory[] = memory_get_usage();
                }

                return InboundResult::Created;
            }
        };
        $this->app->instance('test.many', $hearer);
        $this->onlyHears('test.many');

        $first = $this->measured($many, 'first reading');
        $this->assertSame([['created' => $many], $many, $many], [$first, $hearer->taken, OdooHeard::query()->where('state', OdooHeard::TAKEN)->count()]);
        // The first pages load what is loaded once.
        $this->assertLessThan(4 * 1048576, max($hearer->memory) - $hearer->memory[1], 'bytes more than after the second page');
        if (getenv('ODOO_MANY')) {
            fwrite(STDERR, sprintf("\nkept after the last page: %.1f MB more than after the second\n", (end($hearer->memory) - $hearer->memory[1]) / 1048576));
        }
        $this->assertNull(OdooCursor::query()->sole()->walk);

        $this->travel(25)->hours();
        $this->assertSame(['as_before' => $many], $this->measured($many, 'whole again after a day'));
        $this->assertSame($many, $hearer->taken);
    }

    /** @return array<string, int> */
    private function measured(int $many, string $what): array
    {
        $this->odoo->seconds = 0.0;
        $calls = count($this->odoo->calls);
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $began = hrtime(true);
        $ended = app(HearingRun::class)->run(evenIfNotDue: true);
        $seconds = (hrtime(true) - $began) / 1e9 - $this->odoo->seconds;
        if (getenv('ODOO_MANY')) {
            fwrite(STDERR, sprintf("\n%s: %d records, %d calls, %.0f s without the simulator, %.0f a second, peak %.1f MB over what the test held\n",
                $what, $many, count($this->odoo->calls) - $calls, $seconds, $many / $seconds, (memory_get_peak_usage() - $before) / 1048576));
        }

        return $ended;
    }

    protected function newOdoo(): OdooInMemory
    {
        return new class (self::ODOO_HOST) extends OdooInMemory {
            public float $seconds = 0.0;

            protected function answer(Request $request): mixed
            {
                $began = hrtime(true);
                try {
                    return parent::answer($request);
                } finally {
                    // The fake keeps every answer it ever gave, which a real call does not.
                    Closure::bind(fn (): array => $this->recorded = [], Http::getFacadeRoot(), Factory::class)();
                    $this->seconds += (hrtime(true) - $began) / 1e9;
                }
            }
        };
    }
}
