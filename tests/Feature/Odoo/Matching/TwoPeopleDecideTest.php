<?php

namespace Tests\Feature\Odoo\Matching;

use App\Enums\Odoo\Matching\CaseState;
use App\Enums\Odoo\Matching\ProposalState;
use App\Models\Odoo\Matching\MatchingClosing;
use App\Models\Odoo\Matching\MatchingLimit;
use App\Models\Odoo\Matching\MatchingShare;
use App\Models\Odoo\Matching\MatchingStep;
use App\Services\Odoo\Matching\Contracts\TakesCorrections;
use App\Services\Odoo\Matching\Proposals;

class TwoPeopleDecideTest extends MatchingTestCase
{
    private Proposals $proposals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->proposals = app(Proposals::class);
    }

    public function testNobodyAgreesToWhatTheyAskedFor(): void
    {
        $this->fiveTooMuch();
        $proposal = $this->proposals->accept($this->riyadh, $this->caseOf('payout:3'), 'The channel rounds each line', 1);
        $this->assertRefused(fn () => $this->answer($proposal, by: 1));
        $this->assertSame([ProposalState::Asked, CaseState::Open], [$proposal->refresh()->state, $this->caseOf('payout:3')->state]);

        $this->answer($proposal);
        $this->assertSame([ProposalState::Done, 2, CaseState::Explained], [$proposal->refresh()->state, $proposal->answered_by, $this->caseOf('payout:3')->state]);
        $this->assertSame(['differs', 'amount_differs', '5.000000'], $this->said('payout:3'), 'what was agreed to stays the difference it is');
    }

    public function testAnAgreementHoldsForTheFiguresThatWereSeen(): void
    {
        $this->fiveTooMuch();
        $accepted = $this->answer($this->proposals->accept($this->riyadh, $this->caseOf('payout:3'), 'Agreed', 1));
        $this->compare();
        $this->assertSame([ProposalState::Done, CaseState::Explained], [$accepted->state, $this->caseOf('payout:3')->state]);
        $this->fiveTooMuch('106');
        $this->assertSame(CaseState::Open, $this->caseOf('payout:3')->state);

        $late = $this->proposals->accept($this->riyadh, $this->caseOf('payout:3'), 'Agreed', 1);
        $this->fiveTooMuch('107');
        $this->assertSame([ProposalState::Lapsed, CaseState::Open], [$this->answer($late)->state, $this->caseOf('payout:3')->state]);
    }

    public function testWhatIsMissingOrThereTwiceCannotBeLeftAsItIs(): void
    {
        $this->source->rows[1] = [$this->row('shop', 'payout:1', '100'), $this->row('shop', 'payout:2', '100'), $this->row('odoo', 'payout:2', '100', id: 1), $this->row('odoo', 'payout:2', '100', reference: 'again', id: 2)];
        $this->compare();
        foreach (['payout:1', 'payout:2'] as $event) {
            $this->assertRefused(fn () => $this->proposals->accept($this->riyadh, $this->caseOf($event), 'Leave it', 1));
        }
        $this->assertSame(0, $this->waitingRequests());
    }

    public function testATieIsMadeOnceAndForNoMoreThanIsOpen(): void
    {
        $this->source->needs = ['channel', 'bank'];
        $this->source->rows[1] = [
            $this->row('channel', 'payout:1', '300'), $this->row('channel', 'payout:2', '200'), $this->row('bank', 'bank:main:17', '450', reference: 'T-17', id: 17),
        ];
        $this->compare();
        $this->assertSame(['money_nobody_expected', 'not_transferred_yet'], [$this->said('bank:main:17')[1], $this->said('payout:1')[1]]);
        $this->assertRefused(fn () => $this->proposals->tie($this->riyadh, $this->item('bank:main:17'), 0, 'payout:1', '451', 'Number on the statement', 1));
        $this->assertRefused(fn () => $this->proposals->tie($this->riyadh, $this->item('bank:main:17'), 0, 'payout:9', '300', 'Number on the statement', 1));

        $first = $this->answer($this->proposals->tie($this->riyadh, $this->item('bank:main:17'), 0, 'payout:1', '300', 'Number on the statement', 1));
        $this->assertSame([ProposalState::Done, 'matched', ['missing_here', 'money_nobody_expected', '150.000000']], [$first->state, $this->said('payout:1')[0], $this->said('bank:main:17')]);
        $this->assertRefused(fn () => $this->proposals->tie($this->riyadh, $this->item('bank:main:17'), 0, 'payout:2', '200', 'The same transfer', 1));
        $this->answer($this->proposals->tie($this->riyadh, $this->item('bank:main:17'), 0, 'payout:2', '150', 'The same transfer', 1));
        $said = fn (): array => [$this->said('payout:1')[0], $this->said('payout:2'), $this->said('bank:main:17')];
        $wanted = ['matched', ['partial', 'less_than_expected', '-50.000000'], ['not_applicable', 'tied_to_another_event', null]];
        $this->assertSame($wanted, $said());
        $this->compare();
        $this->assertSame($wanted, $said(), 'a run reads the same ties');
        $this->assertSame(2, MatchingShare::query()->whereNotNull('odoo_matching_proposal_id')->count());
    }

    public function testATieThatWaitedWhileTheRecordWasUsedDoesNothing(): void
    {
        $this->source->needs = ['channel', 'bank'];
        $this->source->rows[1] = [$this->row('channel', 'payout:1', '300'), $this->row('channel', 'payout:2', '300'), $this->row('bank', 'bank:main:17', '300', id: 17)];
        $this->compare();
        $one = $this->proposals->tie($this->riyadh, $this->item('bank:main:17'), 0, 'payout:1', '300', 'A', 1);
        $other = $this->proposals->tie($this->riyadh, $this->item('bank:main:17'), 0, 'payout:2', '300', 'B', 1);

        $this->assertSame([ProposalState::Done, ProposalState::Lapsed], [$this->answer($one)->state, $this->answer($other)->state]);
        $this->assertSame(['matched', 'awaiting_transfer'], [$this->said('payout:1')[0], $this->said('payout:2')[0]]);
    }

    public function testACorrectionGoesToThePartThatOwnsTheDocumentAndIsComparedAgain(): void
    {
        $this->app->tag([FakeMatchingRows::class], TakesCorrections::TAG);
        MatchingClosing::query()->create(['odoo_scope_id' => 1, 'legal_entity_id' => 1, 'period_from' => '2027-03-01', 'period_until' => '2027-03-31', 'timezone' => 'Asia/Riyadh', 'version' => 1, 'state' => MatchingClosing::APPROVED, 'odoo_matching_run_id' => 0, 'totals' => [], 'blockers' => [], 'digest' => '']);
        $this->fiveTooMuch();
        $proposal = $this->answer($this->proposals->correct($this->riyadh, $this->caseOf('payout:3'), 'The fee was booked twice', 1));

        $this->assertSame([ProposalState::Done, "reversal-{$proposal->id}", CaseState::HandedOver], [$proposal->state, $proposal->reference, $this->caseOf('payout:3')->state]);
        [$correction] = $this->source->corrections;
        $this->assertSame(['payout:3', '5.000000', '2027-04-01', 'account.move', 1, 2], [$correction->event, $correction->difference, $correction->bookOn, $correction->remote->model, $correction->proposedBy, $correction->approvedBy]);
        $this->fiveTooMuch('100');
        $this->assertSame(CaseState::Settled, $this->caseOf('payout:3')->state);
        $this->assertSame(['came_late', 'came_late'], MatchingStep::query()->where('about', 'closing')->pluck('what')->all(), 'the approved month is told of each change once');
    }

    public function testACorrectionNobodyTakesWaitsForItsOwner(): void
    {
        $this->fiveTooMuch();
        $proposal = $this->answer($this->proposals->correct($this->riyadh, $this->caseOf('payout:3'), 'Booked twice', 1));

        $this->assertSame([ProposalState::WaitsForItsOwner, CaseState::Open], [$proposal->state, $this->caseOf('payout:3')->state]);
    }

    public function testALimitOfRoundingIsAgreedToByTwoAndKeptWhenItEnds(): void
    {
        $this->fiveTooMuch('100.04');
        foreach (['0', '1.01', '0.005', '-0.05'] as $wrong) {
            $this->assertRefused(fn () => $this->proposals->limit($this->riyadh, 'channel_settlements', 'SAR', $wrong, 'Rounding', 1));
        }
        $asked = $this->proposals->limit($this->riyadh, 'channel_settlements', 'SAR', '0.05', 'The channel rounds to five', 1);
        $this->compare();
        $this->assertSame('differs', $this->said('payout:3')[0], 'one person is not enough');
        $this->answer($asked);
        $this->compare();
        $this->assertSame(['matched_within_rounding', 'within_the_approved_rounding', '0.040000'], $this->said('payout:3'));
        $this->assertSame([[1, 2]], MatchingLimit::query()->get()->map(static fn (MatchingLimit $limit): array => [$limit->proposed_by, $limit->approved_by])->all());
        $this->answer($this->proposals->limit($this->riyadh, 'channel_settlements', 'SAR', '0.01', 'It does not any more', 1));
        $this->compare();
        $this->assertSame(['differs', 2, 1], [$this->said('payout:3')[0], MatchingLimit::query()->count(), MatchingLimit::query()->whereNull('ended_at')->count()]);
    }

    public function testTheSameIsAskedForOnce(): void
    {
        $this->fiveTooMuch();
        $first = $this->proposals->accept($this->riyadh, $this->caseOf('payout:3'), 'Agreed', 1);
        $this->assertRefused(fn () => $this->proposals->accept($this->riyadh, $this->caseOf('payout:3'), 'Agreed', 1));
        $this->assertSame(1, $this->waitingRequests());
        $this->assertSame(ProposalState::Refused, $this->answer($first, agrees: false)->state);
        $this->proposals->accept($this->riyadh, $this->caseOf('payout:3'), 'Now with the paper', 1);
        $this->assertSame(1, $this->waitingRequests());
    }

    private function fiveTooMuch(string $there = '105'): void
    {
        $this->source->rows[1] = [$this->row('shop', 'payout:3', '100'), $this->row('odoo', 'payout:3', $there)];
        $this->compare();
    }
}
