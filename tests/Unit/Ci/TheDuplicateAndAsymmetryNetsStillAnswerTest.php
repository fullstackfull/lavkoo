<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * The two nets that found round 19's findings still answer, and still answer the case each was calibrated on.
 *
 * `which_tests_name.php` has this guard already, for the reason written in `TheLocalTestNetFindsWhatNamesAChangeTest`: a silently broken
 * net is worse than no net, because its empty answer reads as "there is nothing here" and that is the answer a session acts on. These two
 * are newer and have the same hazard, and they are the instruments that found three defects in one round:
 *
 *  - `which_figures_are_worked_out_twice.php` found the referral discount written out twice, one copy corrected and the other not, and
 *    the flat product tax converted on one write path and not the other.
 *  - `which_refusals_one_side_makes_alone.php` found the digital-file gate that only answered the panel's own JavaScript, and the three
 *    channels that mark a prepaid order delivered -- and paid -- that the gateway never captured.
 *
 * The calibration cannot be a live pair, because the point of a finding is that it gets fixed: the referral pair this net was calibrated
 * on is one method now. So each net is run here against files this test writes into a temporary directory -- a planted duplicate and a
 * planted asymmetry -- which is a calibration that cannot rot, and then against the real tree, where what is asserted is only that it
 * still reads the application and exits 0.
 */
class TheDuplicateAndAsymmetryNetsStillAnswerTest extends TestCase
{
    private const TWICE = 'docs/gcc/tools/which_figures_are_worked_out_twice.php';

    private const SIDES = 'docs/gcc/tools/which_refusals_one_side_makes_alone.php';

    private string $sandbox;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sandbox = sys_get_temp_dir() . '/gcc-nets-' . getmypid();
        $this->removeSandbox();
    }

    protected function tearDown(): void
    {
        $this->removeSandbox();

        parent::tearDown();
    }

    private function removeSandbox(): void
    {
        if (!is_dir($this->sandbox)) {
            return;
        }

        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->sandbox, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        ) as $entry) {
            $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
        }

        rmdir($this->sandbox);
    }

    private function write(string $relative, string $contents): void
    {
        $path = $this->sandbox . '/' . $relative;
        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }

        file_put_contents($path, $contents);
    }

    private function repositoryRoot(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return array{output: string, status: int} */
    private function askTheNet(string $tool, string $arguments = '', array $environment = []): array
    {
        $prefix = '';
        foreach ($environment as $name => $value) {
            $prefix .= $name . '=' . escapeshellarg($value) . ' ';
        }

        $command = sprintf(
            'cd %s && %s%s %s %s 2>&1',
            escapeshellarg($this->repositoryRoot()),
            $prefix,
            escapeshellarg(PHP_BINARY),
            escapeshellarg($tool),
            $arguments,
        );

        exec($command, $output, $status);

        return ['output' => implode("\n", $output), 'status' => $status];
    }

    /** The arithmetic planted in two places: long enough to be three lines of real work, which is what the run length is chosen for. */
    private function aMoneyRuleWrittenTwice(string $class, string $method): string
    {
        return <<<PHP
        <?php

        class {$class}
        {
            public function {$method}(\$order, \$rate, \$share)
            {
                \$amount = \$order['total_amount'] * \$rate;
                \$discount = (\$amount * \$share) / 100;
                \$commission = (\$amount - \$discount) * 0.15;
                \$tax = (\$amount - \$discount - \$commission) * 0.05;

                return round(\$amount - \$discount - \$commission + \$tax, 2);
            }
        }
        PHP;
    }

    public function test_the_duplicate_net_reports_a_rule_written_out_twice(): void
    {
        $this->write('OneWriter.php', $this->aMoneyRuleWrittenTwice(class: 'OneWriter', method: 'chargeTheOrder'));
        $this->write('AnotherWriter.php', $this->aMoneyRuleWrittenTwice(class: 'AnotherWriter', method: 'quoteTheOrder'));

        $answer = $this->askTheNet(self::TWICE, '--run=25 --top=5 --where=' . escapeshellarg($this->sandbox));

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringContainsString('OneWriter.php::chargeTheOrder', $answer['output']);
        $this->assertStringContainsString('AnotherWriter.php::quoteTheOrder', $answer['output']);
    }

    public function test_the_duplicate_net_does_not_report_two_methods_that_only_look_alike(): void
    {
        $this->write('OneWriter.php', $this->aMoneyRuleWrittenTwice(class: 'OneWriter', method: 'chargeTheOrder'));
        $this->write('Delegating.php', <<<'PHP'
        <?php

        class Delegating
        {
            public function quoteTheOrder($order, $rate, $share)
            {
                return app(OneWriter::class)->chargeTheOrder($order, $rate, $share);
            }
        }
        PHP);

        $answer = $this->askTheNet(self::TWICE, '--run=25 --top=5 --where=' . escapeshellarg($this->sandbox));

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringNotContainsString('Delegating.php', $answer['output'], 'a method that hands the figure to one writer is clean');
    }

    public function test_the_duplicate_net_still_reads_the_application(): void
    {
        $answer = $this->askTheNet(self::TWICE, '--top=1');

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertMatchesRegularExpression('/^[1-9][0-9]{2,} methods that mention money read/', $answer['output'], 'the net read the application');
    }

    public function test_the_asymmetry_net_reports_a_check_one_side_never_got(): void
    {
        $this->write('left/Thing.php', <<<'PHP'
        <?php

        class Thing
        {
            public function updateStatus($request, $order)
            {
                if ($order->payment_status !== 'paid') {
                    return response()->json(['status' => 0, 'message' => translate('the_money_is_not_in_yet')]);
                }

                return response()->json(['status' => 1]);
            }
        }
        PHP);
        $this->write('right/Thing.php', <<<'PHP'
        <?php

        class Thing
        {
            public function updateStatus($request, $order)
            {
                return response()->json(['status' => 1]);
            }
        }
        PHP);

        $answer = $this->askTheNet(self::SIDES, '', [
            'LEFT' => $this->sandbox . '/left',
            'RIGHT' => $this->sandbox . '/right',
        ]);

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringContainsString('Thing.php::updateStatus', $answer['output']);
        $this->assertStringContainsString('left  only: the_money_is_not_in_yet', $answer['output']);
    }

    public function test_the_asymmetry_net_says_nothing_about_two_sides_that_agree(): void
    {
        $same = <<<'PHP'
        <?php

        class Thing
        {
            public function updateStatus($request, $order)
            {
                if ($order->payment_status !== 'paid') {
                    return response()->json(['status' => 0, 'message' => translate('the_money_is_not_in_yet')]);
                }

                return response()->json(['status' => 1]);
            }
        }
        PHP;
        $this->write('left/Thing.php', $same);
        $this->write('right/Thing.php', $same);

        $answer = $this->askTheNet(self::SIDES, '', [
            'LEFT' => $this->sandbox . '/left',
            'RIGHT' => $this->sandbox . '/right',
        ]);

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringContainsString('1 files paired between', $answer['output']);
        $this->assertStringContainsString('(1 by path, 0 by class name)', $answer['output']);
        $this->assertStringContainsString('0 actions whose words differ', $answer['output']);
    }

    public function test_the_asymmetry_net_pairs_by_class_name_where_the_two_trees_file_it_at_different_depths(): void
    {
        $this->write('left/Deliveryman/ThingController.php', <<<'PHP'
        <?php

        class ThingController
        {
            public function updateStatus($request)
            {
                $this->things->update(id: $request['id'], data: ['is_active' => $request['status']]);

                return response()->json(['message' => translate('status_was_saved')]);
            }
        }
        PHP);
        $this->write('right/DeliveryMan/ThingController.php', <<<'PHP'
        <?php

        class ThingController
        {
            public function updateStatus($request, $id)
            {
                $thing = $this->things->getFirstWhere(params: ['id' => $id, 'seller_id' => auth('seller')->id()]);
                if (!$thing) {
                    return response()->json(['message' => translate('thing_not_found')], 404);
                }

                return response()->json([]);
            }
        }
        PHP);

        $answer = $this->askTheNet(self::SIDES, '', [
            'LEFT' => $this->sandbox . '/left',
            'RIGHT' => $this->sandbox . '/right',
        ]);

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringContainsString('(0 by path, 1 by class name)', $answer['output']);
        $this->assertStringContainsString('ThingController.php::updateStatus', $answer['output']);
        $this->assertStringContainsString('right only: thing_not_found', $answer['output']);
    }

    public function test_a_class_name_a_tree_files_twice_is_left_unpaired_rather_than_guessed(): void
    {
        $body = <<<'PHP'
        <?php

        class ReportController
        {
            public function index()
            {
                return response()->json(['message' => translate('here_is_the_report')]);
            }
        }
        PHP;
        $this->write('left/Report/ReportController.php', $body);
        $this->write('left/ReportController.php', $body);
        $this->write('right/Reports/ReportController.php', $body);

        $answer = $this->askTheNet(self::SIDES, '', [
            'LEFT' => $this->sandbox . '/left',
            'RIGHT' => $this->sandbox . '/right',
        ]);

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertStringContainsString('0 files paired between', $answer['output']);
        $this->assertStringContainsString('(0 by path, 0 by class name)', $answer['output']);
    }

    public function test_the_asymmetry_net_still_reads_the_two_panels(): void
    {
        $answer = $this->askTheNet(self::SIDES);

        $this->assertSame(0, $answer['status'], $answer['output']);
        $this->assertMatchesRegularExpression('/^[1-9][0-9]* files paired between/m', $answer['output']);

        // The second pairing rule carries nine of the live pairs. A zero here is the rule having silently stopped working, which
        // is the hazard this whole file exists for: an empty answer reads as "there is nothing here".
        $this->assertMatchesRegularExpression('/\([1-9][0-9]* by path, [1-9][0-9]* by class name\)/', $answer['output']);
    }
}
