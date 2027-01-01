<?php

namespace Tests\Feature\Odoo\Matching;

use App\Models\Odoo\Matching\MatchingCase;
use App\Models\Odoo\Matching\MatchingItem;
use App\Models\Odoo\Matching\MatchingRun;
use App\Models\Odoo\Matching\MatchingStep;
use App\Services\Odoo\Matching\Proposals;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\Concurrency\OdooMatchingOperations;

/** Several processes at the same instant, against a real MySQL or MariaDB. */
class TwoAtOnceTest extends MatchingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process.');
        }
    }

    public function testFourComparisonsOfOneCompanyAreOneAtATime(): void
    {
        $said = $this->resultsOf('odoo_matching.compare', array_fill(0, 4, []));
        $this->assertContains(MatchingRun::WHOLE, $said);
        $this->assertSame([], array_diff($said, [MatchingRun::WHOLE, 'refused']));
        $this->assertSame(count(array_keys($said, MatchingRun::WHOLE, true)), MatchingRun::query()->count());
        $this->assertSame([OdooMatchingOperations::EVENTS, 1, 1], [MatchingItem::query()->count(), MatchingCase::query()->count(), MatchingStep::query()->where('what', 'opened')->count()]);
    }

    public function testOneCorrectionThatIsAnsweredFourTimesAtOnceIsHandedOverOnce(): void
    {
        OdooMatchingOperations::world();
        $this->compare();
        $proposal = app(Proposals::class)->correct($this->riyadh, MatchingCase::query()->sole(), 'The transfer was short', 1);
        $this->resultsOf('odoo_matching.answer', array_fill(0, 4, ['proposal' => $proposal->id, 'by' => 2]));

        $this->assertSame('done', $proposal->refresh()->state->value);
        $this->assertSame([1, 1], [MatchingStep::query()->where('what', 'handed_over')->count(), MatchingStep::query()->where('what', 'answered_done')->count()]);
    }

    /** @param list<array<string, mixed>> $arguments @return list<string> */
    private function resultsOf(string $operation, array $arguments): array
    {
        $reports = ConcurrentRunner::run($operation, $arguments);
        $this->assertSame([], array_values(array_filter($reports, static fn (array $report): bool => !$report['ok'])));

        return array_column($reports, 'result');
    }
}
