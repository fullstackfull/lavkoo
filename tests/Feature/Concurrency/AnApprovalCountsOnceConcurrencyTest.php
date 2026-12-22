<?php

namespace Tests\Feature\Concurrency;

use App\Models\ApprovalDecision;
use App\Models\ApprovalRequest;
use App\Services\ApprovalEngine;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsFulfillmentSchema;
use Tests\Support\Concurrency\ApprovalOperations;
use Tests\Support\Concurrency\ConcurrentRunner;
use Tests\Support\DrivesASecondApprover;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * Two people, or one person twice, at the same moment (g:297): a request is decided once, and one approval lets one change through.
 *
 * Each process sends a form of the panel through its own route, on a real engine. The interleaving is arranged ({@see ApprovalOperations}) and
 * not hoped for: a decision is raced while the other one holds the row, and a change while both processes have read the approval as unused.
 *
 * Needs a real MySQL or MariaDB — SQLite in memory is private to one process, so there is nothing to race.
 */
class AnApprovalCountsOnceConcurrencyTest extends TestCase
{
    use BuildsFulfillmentSchema;
    use DrivesASecondApprover;
    use RestoresLanguageFiles;

    private const THE_ONE_WHO_ASKS = 1;

    /** Long enough for the other process to send its form while the row is held, on a machine that has other things to do. */
    private const HELD_FOR = 1_500_000;

    private const A_ROLE = ['name' => 'Weekend desk', 'modules' => ['orders']];

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();

        if (!ConcurrentRunner::available()) {
            $this->markTestSkipped('Needs a real MySQL or MariaDB: SQLite in memory is private to one process, so two decisions cannot race.');
        }

        $this->rememberLanguageFiles();
        $this->openThePanel();
        $this->first = $this->anotherMaster('First answer');
        $this->second = $this->anotherMaster('Second answer');
        $this->theShopSets('second_approver_for_role_changes', 1);
    }

    protected function tearDown(): void
    {
        if (ConcurrentRunner::available()) {
            $this->restoreLanguageFiles();
        }

        parent::tearDown();
    }

    // ---- one decision per request -----------------------------------------------------------------------------------------

    public function test_two_people_who_approve_at_once_decide_once(): void
    {
        $request = $this->aRequestWaits();

        $reports = $this->whileTheFirstHoldsTheRow($request, firstAnswer: 'approve', secondAnswer: 'approve');

        $this->assertSame([[$this->first, 'approve']], $this->decisionsOn($request), 'the second one finds a request that is decided');
        $this->assertSame([ApprovalRequest::STATUS_APPROVED, 1], [$request->fresh()->status, $request->fresh()->approvals_count]);
        $this->assertStringContainsString(translate('not_pending'), $reports[1]['result']['told']);
    }

    public function test_a_refusal_and_an_approval_at_once_are_whichever_came_first(): void
    {
        $refused = $this->aRequestWaits();
        $this->whileTheFirstHoldsTheRow($refused, firstAnswer: 'reject', secondAnswer: 'approve');
        $this->assertSame([[$this->first, 'reject']], $this->decisionsOn($refused));
        $this->assertSame(ApprovalRequest::STATUS_REJECTED, $refused->fresh()->status);

        $approved = $this->aRequestWaits();
        $this->whileTheFirstHoldsTheRow($approved, firstAnswer: 'approve', secondAnswer: 'reject');
        $this->assertSame([[$this->first, 'approve']], $this->decisionsOn($approved));
        $this->assertSame(ApprovalRequest::STATUS_APPROVED, $approved->fresh()->status);
    }

    /** Where two people have to agree, a double click of one of them is one of the two. */
    public function test_a_double_click_of_one_person_counts_once(): void
    {
        $request = $this->aRequestWaits(approvals: 2);

        $reports = $this->whileTheFirstHoldsTheRow($request, firstAnswer: 'approve', secondAnswer: 'approve', secondPerson: $this->first);

        $this->assertSame([[$this->first, 'approve']], $this->decisionsOn($request));
        $this->assertSame([ApprovalRequest::STATUS_PENDING, 1], [$request->fresh()->status, $request->fresh()->approvals_count]);
        $this->assertStringContainsString(translate('already_decided_by_this_actor'), $reports[1]['result']['told']);
    }

    /** The lock makes them wait for each other and refuses neither: two different people who both have to agree both count. */
    public function test_two_people_who_both_have_to_agree_both_count(): void
    {
        $request = $this->aRequestWaits(approvals: 2);

        $this->whileTheFirstHoldsTheRow($request, firstAnswer: 'approve', secondAnswer: 'approve');

        $this->assertSame([[$this->first, 'approve'], [$this->second, 'approve']], $this->decisionsOn($request));
        $this->assertSame([ApprovalRequest::STATUS_APPROVED, 2], [$request->fresh()->status, $request->fresh()->approvals_count]);
    }

    // ---- one change per approval ------------------------------------------------------------------------------------------

    public function test_one_approval_used_twice_at_once_lets_one_change_through(): void
    {
        $this->theyAddTheRole();
        $this->approvedBy($this->first);
        $this->assertSame(0, $this->howManyRolesOfThatName());

        $reports = $this->bothAddTheRoleAtOnce();

        $this->assertSame(1, $this->howManyRolesOfThatName(), 'one approval, one role');
        $this->assertNotNull($this->theLastRequest()->used_at);
        $this->assertCount(1, $this->refusedOf($reports), 'and the other form was told that nothing more has changed');
        $this->assertStringContainsString(translate('this_approval_has_already_been_used_and_nothing_more_has_changed'), $this->refusedOf($reports)[0]['told']);
        $this->assertSame(1, $this->howManyRequests(), 'which opens no second request either');
    }

    /** Two first attempts at once: neither has found a request, and one is opened. */
    public function test_the_same_change_asked_for_twice_at_once_is_one_request(): void
    {
        $reports = $this->bothAddTheRoleAtOnce();

        $this->assertSame([1, 0], [$this->howManyRequests(), $this->howManyRolesOfThatName()]);
        $this->assertCount(2, $this->refusedOf($reports));
        foreach ($this->refusedOf($reports) as $refused) {
            $this->assertStringContainsString($this->theLastRequest()->reference, $refused['told'], 'both are told what to ask after');
        }
    }

    // ---- what the tests arrange and read ----------------------------------------------------------------------------------

    private function aRequestWaits(int $approvals = 1): ApprovalRequest
    {
        return app(ApprovalEngine::class)->open(
            workflow: 'panel_role_change',
            requiredApprovals: $approvals,
            requestedBy: self::THE_ONE_WHO_ASKS,
            requestedByType: 'admin',
            note: self::WHY,
            permission: 'people',
            liveKey: bin2hex(random_bytes(32)),
            expiresAt: now()->addDay(),
        );
    }

    /** The second process sends its answer while the first one has the row and has written nothing yet. */
    private function whileTheFirstHoldsTheRow(ApprovalRequest $request, string $firstAnswer, string $secondAnswer, ?int $secondPerson = null): array
    {
        $reports = ConcurrentRunner::run('approvals.send_a_form', [
            ['admin' => $this->first, 'uri' => $this->addressOf($firstAnswer, $request), 'holds_the_row_for' => self::HELD_FOR],
            ['admin' => $secondPerson ?? $this->second, 'uri' => $this->addressOf($secondAnswer, $request), 'waits_for_the_row' => true],
        ]);

        return $this->finished($reports);
    }

    private function bothAddTheRoleAtOnce(): array
    {
        $form = ['admin' => self::THE_ONE_WHO_ASKS, 'uri' => '/admin/custom-role/add', 'data' => self::A_ROLE + $this->theirReason(), 'meets_the_other' => true];

        return $this->finished(ConcurrentRunner::run('approvals.send_a_form', [$form, $form]));
    }

    private function theyAddTheRole(): void
    {
        $this->signedInAs(self::THE_ONE_WHO_ASKS)->post('/admin/custom-role/add', self::A_ROLE + $this->theirReason());
    }

    private function addressOf(string $answer, ApprovalRequest $request): string
    {
        return "/admin/marketplace/approvals/{$request->id}/{$answer}";
    }

    /** @param list<array<string, mixed>> $reports */
    private function finished(array $reports): array
    {
        foreach ($reports as $index => $report) {
            $this->assertTrue($report['ok'], "worker {$index}: " . ($report['error'] ?? '') . ' ' . ($report['message'] ?? ''));
        }
        $this->assertTrue(ConcurrentRunner::ranAtTheSameTime($reports), 'the processes really ran at the same time');

        return $reports;
    }

    /** @return list<array{status: int, told: string}> what the forms that changed nothing were told */
    private function refusedOf(array $reports): array
    {
        return array_values(array_filter(array_column($reports, 'result'), static fn (array $answer): bool => $answer['status'] === 403));
    }

    /** @return list<array{0: int, 1: string}> who decided what, in the order they did */
    private function decisionsOn(ApprovalRequest $request): array
    {
        return ApprovalDecision::query()->where('approval_request_id', $request->id)->orderBy('id')->get()
            ->map(static fn (ApprovalDecision $decision): array => [(int) $decision->actor_id, $decision->decision])->all();
    }

    private function howManyRolesOfThatName(): int
    {
        return DB::table('admin_roles')->where('name', self::A_ROLE['name'])->count();
    }
}
