<?php

namespace Tests\Unit\Odoo\Matching;

use App\Enums\Odoo\Matching\Aspect;
use App\Enums\Odoo\Matching\ReadState;
use App\Enums\Odoo\MatchState;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Data\MatchingRow;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Matching\Data\AspectVerdict;
use App\Services\Odoo\Matching\Data\SideRead;
use App\Services\Odoo\Matching\Data\Verdict;
use App\Services\Odoo\Matching\EventComparison;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Figures worked out by hand, one event at a time. */
class EventComparisonTest extends TestCase
{
    private const EVENT = 'channel_settlement:7';

    public function testAPayoutThatCameTenShortLeavesTenOpenAndWhatIsHeldIsNoFee(): void
    {
        // 1000 sold, less 100 commission, 90 shipping, 30 tax on them and 50 held back, is 730; the bank has 720.
        $verdict = $this->compare([
            $this->row('shop', '730', ['held' => '50']), $this->row('channel', '730', ['fee' => '100', 'held' => '50']), $this->row('bank', '720'), $this->row('odoo', '730'),
        ], needs: ['shop', 'channel', 'bank', 'odoo']);

        $this->assertSame([MatchState::Partial, 'less_than_expected'], [$verdict->state, $verdict->reason]);
        $this->assertSame(['730.000000', '720.000000', '-10.000000'], [$verdict->headline->amount, $verdict->headline->other, $verdict->headline->difference]);
        $this->assertSame('50.000000', $verdict->headline->parts['held']);
        $this->assertSame(MatchState::Matched, $this->aspect($verdict, Aspect::Settlement)->state);
        $this->assertSame(MatchState::Matched, $this->aspect($verdict, Aspect::Document)->state);
    }

    public function testEachEndIsAskedAndTheSignSaysWhichSideHasMore(): void
    {
        $here = $this->compare([$this->row('shop', '115')]);
        $there = $this->compare([$this->row('odoo', '40')]);
        $twice = $this->compare([$this->row('shop', '115'), $this->row('odoo', '115', id: 1), $this->row('odoo', '115', id: 2, reference: 'INV/2')]);
        $oneNumber = $this->compare([$this->row('shop', '115'), $this->row('odoo', '60', id: 1), $this->row('odoo', '55', id: 2)]);

        $this->assertSame([MatchState::MissingInOdoo, '-115.000000'], [$here->state, $here->headline->difference]);
        $this->assertSame([MatchState::MissingHere, '40.000000'], [$there->state, $there->headline->difference]);
        $this->assertSame([MatchState::Duplicate, 'there_twice', '115.000000'], [$twice->state, $twice->reason, $twice->headline->difference]);
        $this->assertSame(MatchState::Duplicate, $oneNumber->state, 'two documents of one number are one too many even where their sum is right');
    }

    public function testFiveMoreAndFiveLessAreTwoDifferences(): void
    {
        $more = $this->compare([$this->row('shop', '100'), $this->row('odoo', '105')]);
        $less = $this->compare([$this->row('shop', '100'), $this->row('odoo', '95')]);

        $this->assertSame([MatchState::Differs, '5.000000', MatchState::Differs, '-5.000000'], [$more->state, $more->headline->difference, $less->state, $less->headline->difference]);
    }

    #[DataProvider('sidesThatWereNotRead')]
    public function testASideThatWasNotReadToItsEndIsNoEvidence(ReadState $state, ?string $until, string $reason): void
    {
        $rows = $state === ReadState::NotToTheEnd ? [$this->row('shop', '100'), $this->row('odoo', '100')] : [$this->row('shop', '100')];
        $verdict = $this->compare($rows, reads: ['odoo' => new SideRead(side: 'odoo', state: $state, until: $until)]);

        $this->assertSame([MatchState::NoEvidence, $reason, null], [$verdict->state, $verdict->reason, $verdict->headline->difference]);
        $this->assertFalse($verdict->agrees());
    }

    public static function sidesThatWereNotRead(): array
    {
        return [
            'broken off, though what came agrees' => [ReadState::NotToTheEnd, null, 'read_is_not_complete'],
            'not read' => [ReadState::NotRead, null, 'side_was_not_read'],
            'not connected' => [ReadState::NotConnected, null, 'side_is_not_connected'],
            'read to the day before' => [ReadState::UntilADay, '2027-03-09', 'not_read_up_to_this_day'],
        ];
    }

    public function testAnApprovedRoundingCoversAnAmountAndNothingElse(): void
    {
        $limits = ['SAR' => ['id' => 9, 'amount' => '0.050000']];
        $within = $this->compare([$this->row('shop', '100'), $this->row('odoo', '100.05')], limits: $limits);
        $beyond = $this->compare([$this->row('shop', '100'), $this->row('odoo', '100.06')], limits: $limits);
        $without = $this->compare([$this->row('shop', '100'), $this->row('odoo', '100.05')]);

        $this->assertSame([MatchState::MatchedWithinRounding, 9, '0.050000'], [$within->state, $within->headline->limitId, $within->headline->difference]);
        $this->assertSame([MatchState::Differs, MatchState::Differs], [$beyond->state, $without->state]);
        foreach (['company' => 'another_company', 'party' => 'another_party', 'document' => 'another_document'] as $name => $reason) {
            $wrong = $this->compare([$this->row('shop', '100', [$name => '1']), $this->row('odoo', '100.01', [$name => '2'])], limits: $limits);
            $this->assertSame([MatchState::Differs, $reason], [$wrong->state, $wrong->reason]);
        }
        $quantity = $this->compare([$this->row('shop', '100', ['quantity' => '1', 'product' => '5']), $this->row('odoo', '100.01', ['quantity' => '1.01', 'product' => '5'])], limits: $limits);
        $class = $this->compare([$this->row('shop', '100', ['tax' => '13.04', 'tax_class' => 'standard']), $this->row('odoo', '100', ['tax' => '13.04', 'tax_class' => 'zero'])], limits: $limits);
        $duplicate = $this->compare([$this->row('shop', '0.02'), $this->row('odoo', '0.02', id: 1), $this->row('odoo', '0.02', id: 2)], limits: $limits);
        $this->assertSame(['quantity_differs', 'another_tax_class', MatchState::Duplicate], [$quantity->reason, $class->reason, $duplicate->state]);
    }

    public function testAnAmountOfAnotherCurrencyIsNeverComparedByItsFigure(): void
    {
        $document = $this->compare([$this->row('shop', '100'), $this->row('odoo', '100', currency: 'USD')]);
        $bank = $this->compare([$this->row('channel', '200', currency: 'USD'), $this->row('bank', '750')], needs: ['channel', 'bank']);
        $withRate = $this->compare([$this->row('channel', '200', ['company_amount' => '750'], currency: 'USD'), $this->row('bank', '745')], needs: ['channel', 'bank']);

        $this->assertSame(['another_currency', null], [$document->reason, $document->headline->difference]);
        $this->assertSame([MatchState::NoEvidence, 'no_documented_rate'], [$bank->state, $bank->reason]);
        $this->assertSame([MatchState::Partial, 'SAR', '-5.000000'], [$withRate->state, $withRate->currency, $withRate->headline->difference]);
    }

    public function testADifferenceOfExchangeIsShownApart(): void
    {
        $verdict = $this->compare([$this->row('shop', '200', ['company_amount' => '750'], currency: 'USD'), $this->row('odoo', '200', ['company_amount' => '751.2'], currency: 'USD')]);

        $this->assertSame([MatchState::Differs, 'exchange_difference', '0.000000', '1.200000'], [$verdict->state, $verdict->reason, $verdict->headline->difference, $verdict->headline->companyDifference]);
    }

    public function testThreeDecimalsAreKeptToTheLastOne(): void
    {
        $verdict = $this->compare([$this->row('shop', '12.345', currency: 'KWD'), $this->row('odoo', '12.344', currency: 'KWD')], companyCurrency: 'KWD');

        $this->assertSame([MatchState::Differs, '-0.001000'], [$verdict->state, $verdict->headline->difference]);
    }

    public function testOneFeeKnownFromAnAnswerAndAFileIsOneFee(): void
    {
        $fromTheAnswer = $this->row('channel', '-10', ['fee' => '10'], id: 4);
        $verdict = $this->compare([$fromTheAnswer, $this->row('channel', '-10', id: 4), $this->row('odoo', '-10')], needs: ['channel', 'odoo']);
        $itSaysAnother = $this->compare([$fromTheAnswer, $this->row('channel', '-12', id: 4), $this->row('odoo', '-10')], needs: ['channel', 'odoo']);

        $this->assertSame([MatchState::Matched, 2], [$verdict->state, count($verdict->evidence)]);
        $this->assertSame([MatchState::Differs, 'one_record_says_two_things'], [$itSaysAnother->state, $itSaysAnother->reason]);
    }

    public function testATransferIsATimeToWaitUntilItsDay(): void
    {
        $rows = [$this->row('channel', '730', ['due_on' => '2027-03-20'])];
        $waiting = $this->compare($rows, needs: ['channel', 'bank'], today: '2027-03-20');
        $late = $this->compare($rows, needs: ['channel', 'bank'], today: '2027-03-21');

        $this->assertSame([MatchState::AwaitingTransfer, 'not_transferred_yet', '2027-03-20'], [$waiting->state, $waiting->reason, $waiting->dueOn]);
        $this->assertSame([MatchState::AwaitingTransfer, 'overdue'], [$late->state, $late->reason]);
    }

    public function testTwoTransfersOfOnePayoutAreAddedUp(): void
    {
        $verdict = $this->compare([$this->row('channel', '730'), $this->row('bank', '500', id: 1, reference: 'T1'), $this->row('bank', '230', id: 2, reference: 'T2')], needs: ['channel', 'bank']);

        $this->assertSame([MatchState::Matched, '730.000000'], [$verdict->state, $verdict->headline->other]);
    }

    public function testADraftIsNeitherThereNorAgreed(): void
    {
        $draftThere = $this->compare([$this->row('shop', '100'), $this->row('odoo', '100', isFinal: false)]);
        $draftHere = $this->compare([$this->row('shop', '100', isFinal: false)]);

        $this->assertSame([MatchState::MissingInOdoo, 'only_a_draft_there'], [$draftThere->state, $draftThere->reason]);
        $this->assertSame([true, MatchState::NoEvidence], [$draftHere->isPending, $draftHere->state]);
    }

    public function testATaxOrQuantityOnlyOneSideNamesIsNotZero(): void
    {
        $verdict = $this->compare([$this->row('shop', '115', ['tax' => '15', 'quantity' => '2']), $this->row('odoo', '115')]);
        $another = $this->compare([$this->row('shop', '115', ['quantity' => '2', 'delivered' => '2']), $this->row('odoo', '115', ['quantity' => '2'])]);

        $this->assertSame([MatchState::Matched, MatchState::NoEvidence, MatchState::NoEvidence], [$this->aspect($verdict, Aspect::Document)->state, $this->aspect($verdict, Aspect::Tax)->state, $this->aspect($verdict, Aspect::Stock)->state]);
        $this->assertSame([MatchState::NoEvidence, 'only_one_side_names_a_part'], [$verdict->state === $another->state ? $another->state : null, $another->reason]);
    }

    public function testATaxWhoseClassOnlyOneSideNamesIsNeverCalledAgreedAndItsDifferenceIsSeen(): void
    {
        $tax = fn (string $amount, array $figures = []): array => ['tax' => $amount] + $figures;
        $alike = $this->compare([$this->row('shop', '15', $tax('15', ['tax_class' => 'S15'])), $this->row('odoo', '15', $tax('15'))]);
        $apart = $this->compare([$this->row('shop', '15', $tax('15', ['tax_class' => 'S15'])), $this->row('odoo', '15', $tax('14.5'))]);

        $this->assertSame([MatchState::NoEvidence, 'only_one_side_names_a_part'], [$this->aspect($alike, Aspect::Tax)->state, $this->aspect($alike, Aspect::Tax)->reason]);
        $this->assertSame([MatchState::Differs, 'tax_differs', '-0.500000'], [$this->aspect($apart, Aspect::Tax)->state, $this->aspect($apart, Aspect::Tax)->reason, $this->aspect($apart, Aspect::Tax)->difference]);
    }

    public function testASumDividedInAnotherWayIsADifferenceOfNothing(): void
    {
        $verdict = $this->compare([$this->row('shop', '100', ['net' => '90', 'fee' => '10']), $this->row('odoo', '100', ['net' => '95', 'fee' => '5'])]);

        $this->assertSame([MatchState::Differs, 'divided_in_another_way'], [$verdict->state, $verdict->reason]);
        $this->assertSame(['net' => '5.000000', 'fee' => '-5.000000'], $verdict->headline->parts['differs']);
    }

    public function testTheMarkChangesOnlyWhenSomethingOfItDoes(): void
    {
        $rows = [$this->row('shop', '100'), $this->row('odoo', '105')];
        $first = $this->compare($rows)->mark;

        $this->assertSame($first, $this->compare(array_reverse($rows))->mark, 'the order in which they were read is nothing');
        $this->assertNotSame($first, $this->compare([$rows[0], $this->row('odoo', '105.01')])->mark);
    }

    /** @param list<MatchingRow> $rows @param list<string> $needs @param array<string, SideRead> $reads @param array<string, array{id: int, amount: string}> $limits */
    private function compare(array $rows, array $needs = ['shop', 'odoo'], array $reads = [], array $limits = [], string $today = '2027-03-15', string $companyCurrency = 'SAR'): Verdict
    {
        $whole = [];
        foreach (EventComparison::SIDES as $side) {
            $whole[$side] = new SideRead(side: $side, state: ReadState::Whole);
        }

        return (new EventComparison())->of(rows: $rows, needs: $needs, reads: $reads + $whole, today: $today, companyCurrency: $companyCurrency, limits: $limits);
    }

    /** @param array<string, string> $figures */
    private function row(string $side, string $amount, array $figures = [], string $currency = 'SAR', int $id = 1, ?string $reference = null, bool $isFinal = true): MatchingRow
    {
        return new MatchingRow(
            side: $side, event: self::EVENT, reference: $reference ?? "$side-1", currency: $currency, amount: $amount, happenedOn: '2027-03-10', figures: $figures,
            local: $side === 'odoo' ? null : new LocalRef(type: "{$side}_record", id: (string) $id), remote: $side === 'odoo' ? new RemoteRef(model: 'account.move', id: $id) : null, isFinal: $isFinal,
        );
    }

    private function aspect(Verdict $verdict, Aspect $aspect): AspectVerdict
    {
        return $verdict->aspects[$aspect->value];
    }
}
