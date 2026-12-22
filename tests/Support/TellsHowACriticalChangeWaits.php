<?php

namespace Tests\Support;

use App\Models\ApprovalRequest;

/**
 * The whole sentence of the criterion, told of one critical change (G-14): it asks who is asking or why and, by the shop's policy, a second
 * person, whose approval lets that one change through once.
 *
 * A class that uses this names the change: the door it goes through, how it is seen in the database and the setting that asks a second person
 * for it. Every rule below is then proved of THAT door, through its real route or command, and not of a stand-in for it.
 */
trait TellsHowACriticalChangeWaits
{
    use DrivesASecondApprover;

    /**
     * Makes the change through its real door.
     *
     * @param array<string, string> $typed what the person typed beside it: the proof the door asks for, and their reason
     * @return string what they were told
     */
    abstract protected function makeTheChange(array $typed): string;

    /** Through the same door, a change that is not the one above and that no approval of it covers. */
    abstract protected function makeAnotherChange(array $typed): string;

    abstract protected function theChangeIsMade(): bool;

    abstract protected function theOtherChangeIsMade(): bool;

    /** Puts the data back as it was, so that a second change under one approval would show. */
    abstract protected function undoTheChange(): void;

    /** The shop's policy asks a second person for this change. */
    abstract protected function theShopAsksASecondPerson(): void;

    abstract protected function theOneWhoAsks(): int;

    abstract protected function theSecondPerson(): int;

    /** @return array<string, string> what the door has always asked for, switched on or not */
    protected function whatItAlwaysAsked(): array
    {
        return [];
    }

    /** @return array<string, string> the password, or whatever this door asks for in its place */
    protected function theProof(): array
    {
        return $this->theirPassword();
    }

    /** @return array<string, string> */
    protected function theProofAndTheReason(): array
    {
        return $this->theProof() + $this->theirReason();
    }

    /** @return array<string, string> the proof with nothing said about why: nothing at all at a door whose proof IS the reason */
    protected function theProofWithoutAReason(): array
    {
        return $this->theProof();
    }

    public function test_with_everything_off_it_is_made_as_it_always_was_and_no_approval_is_read(): void
    {
        $statements = $this->statementsOf(fn (): string => $this->makeTheChange($this->whatItAlwaysAsked()));

        $this->assertTrue($this->theChangeIsMade(), 'a shop that switched nothing on is the shop it was');
        $this->assertNoApprovalWasRead(statements: $statements);
        $this->assertSame(0, $this->howManyRequests());
    }

    public function test_without_the_proof_it_asks_for_nothing_is_written_and_with_it_the_change_is_made(): void
    {
        $this->askForThePasswordAgain();

        $this->makeTheChange([]);
        $this->assertFalse($this->theChangeIsMade(), 'nobody has said who they are, or why');

        $this->makeTheChange($this->theProof());
        $this->assertTrue($this->theChangeIsMade(), 'the same change with the proof is made, with no second person: none is asked for');
        $this->assertSame(0, $this->howManyRequests());
    }

    public function test_the_first_attempt_opens_one_request_and_changes_nothing(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();

        $told = $this->makeTheChange($this->theProofAndTheReason());

        $request = $this->theLastRequest();
        $this->assertFalse($this->theChangeIsMade(), 'the first attempt changes nothing');
        $this->assertNotNull($request, 'and asks a second person');
        $this->assertSame(ApprovalRequest::STATUS_PENDING, $request->status);
        $this->assertSame($this->theOneWhoAsks(), $request->requested_by);
        $this->assertSame(self::WHY, $request->request_note, 'the second person reads why');
        $this->assertStringContainsString($request->reference, $told, 'and the person who asked is told what to ask after');

        $this->makeTheChange($this->theProofAndTheReason());
        $this->assertFalse($this->theChangeIsMade());
        $this->assertSame(1, $this->howManyRequests(), 'the same change asked for again is the same request');
    }

    public function test_without_a_typed_reason_no_request_is_opened(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();

        $this->makeTheChange($this->theProofWithoutAReason());

        $this->assertFalse($this->theChangeIsMade());
        $this->assertSame(0, $this->howManyRequests(), 'a second person is not asked to agree to what nobody has explained');
    }

    public function test_the_person_who_asked_cannot_approve_it(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theProofAndTheReason());

        $this->approvedBy($this->theOneWhoAsks());

        $this->assertTrue($this->theLastRequest()->isPending(), 'one person is not two');
        $this->makeTheChange($this->theProofAndTheReason());
        $this->assertFalse($this->theChangeIsMade());
    }

    public function test_once_a_second_person_has_approved_the_same_change_goes_through_once(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theProofAndTheReason());

        $this->approvedBy($this->theSecondPerson());
        $request = $this->theLastRequest();
        $this->assertTrue($request->isApproved());
        $this->assertFalse($this->theChangeIsMade(), 'an approval is an answer and not the change');

        $this->makeTheChange($this->theProof());
        $this->assertTrue($this->theChangeIsMade(), 'the person who asked makes the same change again, and it goes through');
        $this->assertNotNull($request->fresh()->used_at, 'which spends the approval');

        $this->undoTheChange();
        $told = $this->makeTheChange($this->theProofAndTheReason());
        $this->assertFalse($this->theChangeIsMade(), 'one approval lets one change through');
        $this->assertStringContainsString($request->reference, $told);
        $this->assertSame(1, $this->howManyRequests(), 'a second click is a second click, and opens nothing');

        $this->travel(2)->minutes();
        $this->makeTheChange($this->theProofAndTheReason());
        $this->assertFalse($this->theChangeIsMade(), 'asked for later on, the same change waits for a second person of its own');
        $this->assertSame(2, $this->howManyRequests());
    }

    public function test_another_change_is_refused_under_that_approval(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theProofAndTheReason());
        $this->approvedBy($this->theSecondPerson());
        $approved = $this->theLastRequest();

        $this->makeAnotherChange($this->theProofAndTheReason());
        $this->assertFalse($this->theOtherChangeIsMade(), 'what was approved and what is done are the same thing');
        $this->assertNull($approved->fresh()->used_at, 'the approval is not spent on another change');
        $this->assertSame(2, $this->howManyRequests(), 'the other change waits for a second person of its own');

        $this->makeTheChange($this->theProof());
        $this->assertTrue($this->theChangeIsMade(), 'the change that was approved still goes through');
        $this->assertFalse($this->theOtherChangeIsMade());
    }

    public function test_an_approval_nobody_used_in_time_is_refused(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theProofAndTheReason());
        $this->approvedBy($this->theSecondPerson());
        $approved = $this->theLastRequest();

        $this->travel(25)->hours();
        $this->makeTheChange($this->theProofAndTheReason());

        $this->assertFalse($this->theChangeIsMade(), 'an approval is of that day and not for ever');
        $this->assertNull($approved->fresh()->used_at);
        $this->assertSame(2, $this->howManyRequests(), 'the change is asked for again');
    }

    public function test_a_request_nobody_answered_in_time_can_no_longer_be_approved(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theProofAndTheReason());
        $request = $this->theLastRequest();

        $this->travel(25)->hours();
        $this->approvedBy($this->theSecondPerson(), $request);

        $this->assertFalse($request->fresh()->isApproved(), 'a request that stopped counting is not answered any more');
        $this->makeTheChange($this->theProof());
        $this->assertFalse($this->theChangeIsMade());
    }

    public function test_a_rejected_request_ends_it(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();
        $this->makeTheChange($this->theProofAndTheReason());
        $rejected = $this->theLastRequest();

        $this->rejectedBy($this->theSecondPerson(), $rejected);
        $this->approvedBy($this->theSecondPerson(), $rejected);
        $this->assertSame(ApprovalRequest::STATUS_REJECTED, $rejected->fresh()->status, 'a refusal is the last word on that request');

        $this->makeTheChange($this->theProofAndTheReason());
        $this->assertFalse($this->theChangeIsMade());
        $this->assertSame(2, $this->howManyRequests(), 'asked for again, it is another request, which nobody has answered yet');
    }

    public function test_where_the_approval_tables_are_missing_it_is_refused_and_the_person_is_told_what_to_run(): void
    {
        $this->askForThePasswordAgain();
        $this->theShopAsksASecondPerson();
        $this->dropTheApprovalTables();

        $told = $this->makeTheChange($this->theProofAndTheReason());

        $this->assertFalse($this->theChangeIsMade(), 'a shop that asks for a second person and cannot keep the answer has not been answered');
        $this->assertStringContainsString(translate('a_second_person_has_to_approve_this_and_the_approval_tables_are_missing_run_the_migrations'), $told);
    }
}
