<?php

namespace Tests\Feature\Odoo\Taxes;

use App\Models\OdooTaxDecision;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Taxes\TaxDesk;
use App\Services\OperationalCosts\Support\Money;
use Closure;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\BuildsTaxFiles;
use Tests\TestCase;
use Throwable;

class TwoAtOnceAndACutInTheMiddleTest extends TestCase
{
    use BuildsTaxFiles;

    private const AT_ONCE = 6;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('t', 32))]);
        $this->buildTaxFiles();
        $this->taxesAreOn();
        $this->registeredFor();
        $this->taxRule();
    }

    public function test_a_line_cut_in_the_middle_leaves_nothing_half_done_and_is_whole_the_next_time(): void
    {
        $this->taxRule(['tax_kind' => 'excise', 'code' => 'made-up-excise', 'rate' => '5', 'sequence' => 1]);
        $this->registeredFor(['tax_kind' => 'excise']);
        // The rows of a line are written in one statement and read back before the work is kept: the cut falls between the two.
        $readBack = 0;
        OdooTaxDecision::retrieved(static function () use (&$readBack): void {
            if (++$readBack === 2) {
                throw new RuntimeException('cut');
            }
        });

        try {
            app(TaxDesk::class)->ask([$this->line()]);
            $this->fail('nothing was cut, so this test looked at nothing');
        } catch (RuntimeException $cut) {
            $this->assertSame('cut', $cut->getMessage());
        }
        $this->assertSame(0, OdooTaxDecision::query()->count());

        app(TaxDesk::class)->ask([$this->line()]);
        $this->assertSame(2, OdooTaxDecision::query()->count());
    }

    public function test_one_line_asked_by_several_at_once_is_one_row(): void
    {
        $this->atOnce(fn (): mixed => app(TaxDesk::class)->ask([$this->line()]));

        $row = OdooTaxDecision::query()->sole();
        $this->assertMoney('10', $row->tax);
        $this->assertMoney('100', $row->net);
    }

    public function test_parts_given_back_at_once_never_come_to_more_than_the_tax(): void
    {
        app(TaxDesk::class)->ask([$this->line()]);
        $original = new LocalRef(type: 'order', id: '1', line: '1');

        // Six thirds of one line: three fit in it and three do not.
        $this->atOnce(fn (int $place): mixed => app(TaxDesk::class)->giveBack(
            legalEntityId: self::COMPANY,
            original: $original,
            correction: new LocalRef(type: 'refund', id: (string) (100 + $place), line: '1'),
            amount: '36.666666',
            taxDate: '2026-06-20',
        ));

        $corrections = OdooTaxDecision::query()->whereNotNull('corrects_id')->get();
        [$open, $decided] = $corrections->partition(static fn (OdooTaxDecision $row): bool => $row->missing !== null);
        $this->assertCount(3, $decided);
        $this->assertSame(['more_than_the_original'], $open->pluck('missing')->unique()->all());
        $this->assertLessThanOrEqual(0, Money::sum($decided->pluck('tax'))->compareTo('10'));
    }

    /** Runs the same work in several processes that all begin on one signal, each on a connection of its own. @param Closure(int): mixed $work */
    private function atOnce(Closure $work): void
    {
        if (DB::connection()->getDriverName() === 'sqlite' || !function_exists('pcntl_fork')) {
            $this->markTestSkipped('Two at once needs a database server and processes: this one runs in the MySQL jobs.');
        }
        DB::disconnect();
        $begin = microtime(true) + 1.5;
        $hands = [];
        foreach (range(1, self::AT_ONCE) as $place) {
            $hand = pcntl_fork();
            if ($hand === 0) {
                try {
                    DB::reconnect();
                    DB::select('select 1');
                    usleep((int) max(0, ($begin - microtime(true)) * 1_000_000));
                    $work($place);
                    $went = 0;
                } catch (Throwable $failure) {
                    fwrite(STDERR, $failure->getMessage() . PHP_EOL);
                    $went = 1;
                }
                // Nothing of the test runner may run a second time in here.
                posix_kill(getmypid(), $went === 0 ? SIGTERM : SIGKILL);
            }
            $hands[] = $hand;
        }
        $signals = [];
        foreach ($hands as $hand) {
            pcntl_waitpid($hand, $status);
            $signals[] = pcntl_wtermsig($status);
        }
        DB::reconnect();

        $this->assertSame(array_fill(0, self::AT_ONCE, SIGTERM), $signals, 'one of those who asked at once was refused');
    }
}
