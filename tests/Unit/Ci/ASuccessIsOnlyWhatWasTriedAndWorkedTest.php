<?php

namespace Tests\Unit\Ci;

use InvalidArgumentException;
use Lavkoo\Validation\Dashboard;
use Lavkoo\Validation\Feature;
use Lavkoo\Validation\Report;
use Lavkoo\Validation\Results;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The figures of docs/final-validation: opening a page, a mock, and a success in another market are none of them a success. */
class ASuccessIsOnlyWhatWasTriedAndWorkedTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        require_once dirname(__DIR__, 3) . '/scripts/validation/boot.php';
        $this->folder = sys_get_temp_dir() . '/results-' . uniqid();
    }

    /** @param list<array<string, mixed>> $results */
    #[DataProvider('runs')]
    public function test_a_feature_stands_where_its_results_put_it(array $results, string $status): void
    {
        $this->assertSame($status, $this->report(results: $results)->states[$this->orders()]['status']);
    }

    /** @return array<string, array{list<array<string, mixed>>, string}> */
    public static function runs(): array
    {
        return [
            'nobody tried it' => [[], 'NOT TESTED'],
            'it works' => [[[]], 'PASSED'],
            'it was only opened' => [[['depth' => 'opens']], 'NOT TESTED'],
            'a mock answered' => [[['mock' => true]], 'BLOCKED — EXTERNAL DEPENDENCY'],
            'it works in one market and fails in another' => [[['market' => 'EG', 'status' => 'FAILED'], ['market' => 'SA']], 'FAILED'],
            'it failed, was repaired and tried again' => [[['status' => 'FAILED'], []], 'PASSED'],
            'it worked and fails now' => [[[], ['status' => 'FAILED']], 'FAILED'],
            'opened after it failed in another scenario' => [[['status' => 'FAILED'], ['scenario' => 'opened', 'depth' => 'opens']], 'FAILED'],
            'nobody may try it' => [[['status' => 'NOT AUTHORIZED']], 'NOT AUTHORIZED'],
        ];
    }

    public function test_a_success_is_counted_in_its_market_alone(): void
    {
        $markets = $this->report(results: [['market' => 'SA'], ['market' => ['AE', 'KW'], 'depth' => 'opens']])->markets();

        $this->assertSame([1, 0, 0], [$markets['SA']['PASSED'], $markets['SA']['opened'], $markets['EG']['PASSED']]);
        $this->assertSame([0, 1, 1], [$markets['AE']['PASSED'], $markets['AE']['opened'], $markets['AE']['NOT TESTED'] - 1]);
    }

    public function test_what_the_inventory_says_is_out_of_reach_is_not_counted_as_testable(): void
    {
        $totals = $this->report(results: [])->totals();

        $this->assertSame([3, 2, 0, 1], [$totals['all'], $totals['testable'], $totals['tested'], $totals[Results::BLOCKED]]);
    }

    public function test_an_address_a_run_went_through_stays_not_tested(): void
    {
        $report = new Report($this->features(), [], [], [$this->orders() => 12]);

        $this->assertSame([1, 0, 2], [$report->totals()['reached'], $report->totals()['tested'], $report->totals()['NOT TESTED']]);
    }

    public function test_a_defect_is_repaired_when_it_has_a_commit_and_passed_again(): void
    {
        $results = new Results($this->folder);
        $results->defect(['id' => 'DEF-X-1', 'class' => 'P1', 'at' => '2026-12-26T10:00:00Z']);
        $results->defect(['id' => 'DEF-X-2', 'class' => 'P1', 'at' => '2026-12-26T10:00:00Z', 'fix' => 'abc1234']);
        $results->defect(['id' => 'DEF-X-1', 'fix' => 'abc1234', 'retest' => 'PASSED', 'at' => '2026-12-26T11:00:00Z']);

        $this->assertSame(['all' => 2, 'fixed' => 1, 'remaining' => 1], (new Report($this->features(), [], $results->defects(), []))->defectsByClass()['P1']);
    }

    /** @param array<string, mixed> $result */
    #[DataProvider('refused')]
    public function test_a_result_that_shows_nothing_is_refused(array $result): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new Results($this->folder))->add('orders', $result + $this->aSuccess());
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function refused(): array
    {
        return [
            'a success without evidence' => [['evidence' => '']],
            'a status of its own' => [['status' => 'MOSTLY PASSED']],
            'a market LAVKOO does not test' => [['market' => 'XX']],
            'no feature' => [['features' => []]],
        ];
    }

    public function test_the_pages_say_what_the_files_say(): void
    {
        $empty = new Dashboard($this->report(results: []), [], [], ['A' => ['MET' => 5]]);
        $this->assertStringContainsString('لم تُختبر بعدُ أي وظيفة', $empty->markdown());
        $this->assertStringContainsString('NOT TESTED', $empty->markdown());

        $page = (new Dashboard($this->report(results: [[]]), [], [], []))->html();
        $this->assertStringContainsString('اختُبرت 1 من 2', $page);
        $this->assertStringContainsString('dir="rtl"', $page);
        $this->assertDoesNotMatchRegularExpression('#(src|href)=|url\(|@import#', $page, 'The page stands alone.');
        $this->assertStringNotContainsString('{{', $page);
    }

    /** @return array<string, array<string, mixed>> */
    private function features(): array
    {
        return array_column([
            Feature::of(kind: 'route', surface: 'admin', key: 'GET admin/orders', name: 'orders', source: 'x'),
            Feature::of(kind: 'route', surface: 'admin', key: 'GET admin/other', name: 'other', source: 'x'),
            Feature::of(kind: 'integration', surface: 'platform', key: 'payment absent', name: 'absent', source: 'x', facts: ['untestable' => 'its code is not here']),
        ], null, 'id');
    }

    private function orders(): string
    {
        return Feature::id('route', 'GET admin/orders');
    }

    /** @return array<string, mixed> */
    private function aSuccess(): array
    {
        return ['features' => ['route:GET admin/orders'], 'scenario' => 'the list', 'market' => 'SA', 'status' => 'PASSED', 'actual' => 'orders are listed', 'evidence' => 'a.png'];
    }

    /** @param list<array<string, mixed>> $results */
    private function report(array $results): Report
    {
        $written = new Results($this->folder);
        foreach ($results as $minute => $result) {
            $written->add('orders', $result + ['at' => sprintf('2026-12-26T10:%02d:00Z', $minute)] + $this->aSuccess());
        }

        return new Report($this->features(), $written->all(), [], []);
    }
}
