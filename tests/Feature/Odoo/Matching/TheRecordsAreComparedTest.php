<?php

namespace Tests\Feature\Odoo\Matching;

use App\Enums\Odoo\Matching\CaseState;
use App\Enums\Odoo\Matching\ReadState;
use App\Models\Odoo\Matching\MatchingItem;
use App\Models\Odoo\Matching\MatchingRun;
use App\Models\Odoo\Matching\MatchingSetting;
use App\Models\Odoo\Matching\MatchingShare;
use App\Models\Odoo\Matching\MatchingStep;
use App\Services\Odoo\Data\LocalRef;
use App\Services\Odoo\Matching\Data\SideRead;
use App\Services\Odoo\Matching\MatchingBoard;
use App\Services\Odoo\Matching\MatchingRefused;
use App\Services\Odoo\Matching\MatchingRuns;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TheRecordsAreComparedTest extends MatchingTestCase
{
    public function testWhatIsHereAndNotThereAndThereAndNotHere(): void
    {
        $this->source->rows[1] = [
            $this->row('shop', 'payout:1', '100'), $this->row('odoo', 'payout:1', '100'), $this->row('shop', 'payout:2', '40'), $this->row('odoo', 'odoo:account.move:77', '25', id: 77),
            $this->row('shop', 'payout:3', '100'), $this->row('odoo', 'payout:3', '105'), $this->row('shop', 'payout:4', '100'), $this->row('odoo', 'payout:4', '95'),
        ];
        $run = $this->compare();

        $this->assertSame(['matched', 'agrees', '0.000000'], $this->said('payout:1'));
        $this->assertSame(['missing_in_odoo', 'here_and_not_there', '-40.000000'], $this->said('payout:2'));
        $this->assertSame(['missing_here', 'there_and_not_here', '25.000000'], $this->said('odoo:account.move:77'));
        $this->assertSame([MatchingRun::WHOLE, '20.0'], [$run->state, MatchingRuns::percentage($run->totals['channel_settlements'])]);
        // Five more and five less are ten apart, whatever they come to together: 40 + 25 + 5 + 5, and -40 + 25 + 5 - 5.
        $this->assertSame([['currency' => 'SAR', 'count' => 4, 'apart' => '75.000000', 'together' => '-15.000000']], app(MatchingBoard::class)->sums($this->riyadh));
    }

    public function testTenTimesTheSameWritesOnce(): void
    {
        $this->source->rows[1] = [$this->row('shop', 'payout:3', '100'), $this->row('odoo', 'payout:3', '105')];
        $this->compare();
        $said = [MatchingItem::query()->get()->makeHidden(['last_run_id', 'compared_at', 'updated_at'])->toArray(), MatchingStep::query()->count()];
        foreach (range(1, 9) as $again) {
            $this->compare();
        }

        $this->assertSame($said, [MatchingItem::query()->get()->makeHidden(['last_run_id', 'compared_at', 'updated_at'])->toArray(), MatchingStep::query()->count()]);
        $this->assertSame([1, 1], [MatchingItem::query()->count(), DB::table('odoo_matching_cases')->count()]);
    }

    public function testAReadingThatIsBrokenOffChangesNothingAndSaysNoPercentage(): void
    {
        $this->source->rows[1] = [$this->row('shop', 'payout:1', '100'), $this->row('odoo', 'payout:1', '100')];
        $this->compare();
        $this->source->rows[1][] = $this->row('shop', 'payout:2', '50');
        $this->source->breaksAfter = 1;
        $run = $this->compare();

        $this->assertSame([MatchingRun::WITH_GAPS, null], [$run->state, MatchingRuns::percentage($run->totals['channel_settlements'])]);
        $this->assertSame(['matched', 'agrees', '0.000000'], $this->said('payout:1'));
        $this->assertSame(1, MatchingItem::query()->count());
        $this->assertSame([ReadState::NotToTheEnd], $run->reads->pluck('state')->unique()->values()->all());
        $this->source->breaksAfter = null;
        $this->assertSame(MatchingRun::WHOLE, $this->compare()->state);
        $this->assertSame('missing_in_odoo', $this->said('payout:2')[0]);
    }

    public function testANeededSideThatSaysNothingIsNoEvidence(): void
    {
        $this->source->rows[1] = [$this->row('shop', 'payout:1', '100')];
        $run = $this->compare();
        $this->assertSame(['no_evidence', 'side_was_not_read', null], $this->said('payout:1'));
        $this->assertSame([MatchingRun::WITH_GAPS, null, null], [$run->state, MatchingRuns::percentage($run->totals['channel_settlements']), $this->caseOf('payout:1')]);

        $this->source->reads = [new SideRead(side: 'odoo', state: ReadState::Whole)];
        $this->compare();
        $this->assertSame('missing_in_odoo', $this->said('payout:1')[0]);
    }

    public function testAPartThatIsSwitchedOffIsNamedAndNeitherAgreesNorHoldsUpTheRest(): void
    {
        $taxes = new FakeMatchingRows(kind: 'taxes', needs: ['shop', 'odoo']);
        $taxes->isOn = false;
        $this->app->instance('test.taxes', $taxes);
        $this->app->tag(['test.taxes'], 'odoo.matching');
        $this->source->rows[1] = [$this->row('shop', 'payout:1', '100'), $this->row('odoo', 'payout:1', '100')];
        $run = $this->compare();

        $this->assertSame([MatchingRun::WHOLE, true, null, 0], [$run->state, $run->totals['taxes']['is_off'], MatchingRuns::percentage($run->totals['taxes']), $taxes->asked]);
        $this->assertSame('100', MatchingRuns::percentage($run->totals['channel_settlements']));
        $this->source->isOn = false;
        $this->assertSame(MatchingRun::WITH_GAPS, $this->compare()->state, 'where everything is off nothing was compared');
        $this->get(route('admin.accounting.odoo.matching.index'))->assertOk()->assertSee(translate('odoo_matching_switched_off'));
    }

    public function testARunThatDiedInTheMiddleIsGoneOverAgain(): void
    {
        $this->source->rows[1] = [$this->row('shop', 'payout:1', '100'), $this->row('odoo', 'payout:1', '100')];
        MatchingSetting::query()->update(['held_by' => 'a run that died', 'held_since' => now()->subMinutes(30)]);
        $dead = MatchingRun::query()->create(['odoo_scope_id' => 1, 'legal_entity_id' => 1, 'purpose' => 'daily', 'state' => MatchingRun::RUNNING, 'period_from' => '2027-03-01', 'period_until' => '2027-03-31', 'timezone' => 'Asia/Riyadh']);
        try {
            $this->compare();
            $this->fail('two compared one company at once');
        } catch (MatchingRefused) {
            $this->assertSame(0, MatchingItem::query()->count());
        }
        $this->travelTo(now()->addHours(2));
        $this->compare();

        $this->assertSame([MatchingRun::CUT, 1, null], [$dead->refresh()->state, MatchingItem::query()->count(), MatchingSetting::query()->value('held_by')]);
    }

    public function testACaseFollowsItsRecords(): void
    {
        $shop = $this->row('shop', 'payout:3', '100');
        $this->source->rows[1] = [$shop, $this->row('odoo', 'payout:3', '105')];
        $this->compare();
        $this->assertSame([CaseState::Open, 2, '2027-03-10'], [$this->caseOf('payout:3')->state, $this->caseOf('payout:3')->weight, $this->caseOf('payout:3')->opened_on->toDateString()]);
        $this->source->rows[1] = [$shop, $this->row('odoo', 'payout:3', '100')];
        $this->compare();
        $this->assertSame(CaseState::Settled, $this->caseOf('payout:3')->state);
        $this->source->rows[1] = [$shop, $this->row('odoo', 'payout:3', '99')];
        $this->compare();
        $this->assertSame(CaseState::Open, $this->caseOf('payout:3')->state);
        $this->source->rows[1] = [];
        $this->source->reads = [new SideRead(side: 'odoo', state: ReadState::Whole), new SideRead(side: 'shop', state: ReadState::Whole)];
        $this->compare();
        $this->assertSame(['no_evidence', 'not_seen_again'], array_slice($this->said('payout:3'), 0, 2));
        $this->assertSame(CaseState::Open, $this->caseOf('payout:3')->state, 'an empty list settles nothing');
        $this->assertSame(['opened', 'settled', 'opened_again', 'cannot_be_seen'], MatchingStep::query()->where('about', 'case')->orderBy('id')->pluck('what')->all());
    }

    public function testOneTransferForTwoPayoutsIsUsedOnceAndTheRestStaysOpen(): void
    {
        $this->source->needs = ['shop', 'bank'];
        $this->source->rows[1] = [
            $this->row('shop', 'payout:1', '300'), $this->row('bank', 'payout:1', '300', ['whole' => '520'], 'T-9', id: 9), $this->row('shop', 'payout:2', '200'), $this->row('bank', 'payout:2', '200', ['whole' => '520'], 'T-9', id: 9),
        ];
        $this->compare();
        $this->compare();
        $rest = 'rest:bank:l:bank_record:9:';
        $this->assertSame([['matched', 'matched'], ['missing_here', 'money_nobody_expected', '20.000000']], [[$this->said('payout:1')[0], $this->said('payout:2')[0]], $this->said($rest)]);

        $this->source->rows[1][] = $this->row('shop', 'payout:3', '21');
        $this->source->rows[1][] = $this->row('bank', 'payout:3', '21', ['whole' => '520'], 'T-9', id: 9);
        $this->compare();
        $this->assertSame(['duplicate', 'used_for_more_than_it_is'], array_slice($this->said('payout:3'), 0, 2), 'five hundred and twenty was used for five hundred and twenty-one');
        $this->assertSame('duplicate', $this->said('payout:1')[0]);
    }

    public function testOneTransferGivenToTwoEventsInFullIsSeen(): void
    {
        $this->source->needs = ['shop', 'bank'];
        $this->source->rows[1] = [$this->row('shop', 'payout:1', '300'), $this->row('bank', 'payout:1', '300', reference: 'T-9', id: 9)];
        $this->compare();
        $this->assertSame('matched', $this->said('payout:1')[0]);
        // The month after, another event claims the same money, and the first is not read with it.
        $this->source->rows[1] = [$this->row('shop', 'payout:2', '300'), $this->row('bank', 'payout:2', '300', reference: 'T-9', id: 9)];
        $this->compare();

        $this->assertSame(['duplicate', 'used_for_more_than_it_is'], array_slice($this->said('payout:2'), 0, 2));
        $this->assertSame(2, MatchingShare::query()->count());
    }

    public function testOneCompanyNeverSeesOrTouchesAnother(): void
    {
        $this->turnOn($this->kuwait);
        $this->source->rows = [1 => [$this->row('shop', 'payout:1', '100'), $this->row('odoo', 'payout:1', '105')], 2 => [$this->row('shop', 'payout:1', '12.345', currency: 'KWD'), $this->row('odoo', 'payout:1', '12.344', currency: 'KWD')]];
        $this->compare();
        $this->compare($this->kuwait);

        $this->assertSame([['differs', 'amount_differs', '5.000000'], ['differs', 'amount_differs', '-0.001000']], [$this->said('payout:1'), $this->said('payout:1', $this->kuwait)]);
        $this->assertSame([1, 1], [app(MatchingBoard::class)->speakingOf('payout', '1', [1])->count(), app(MatchingBoard::class)->speakingOf('payout', '1', [2])->count()]);
    }

    public function testWhileItIsOffNothingIsAskedAndNothingIsWritten(): void
    {
        $this->turnOn($this->riyadh, ['is_on' => false]);
        $this->source->rows[1] = [$this->row('shop', 'payout:1', '100')];
        $this->artisan('odoo:match', ['--days' => 30])->assertSuccessful();
        $this->assertSame(0, app(MatchingRuns::class)->again($this->riyadh, new LocalRef(type: 'payout', id: '1')));

        $this->assertSame([0, 0, 0], [$this->source->asked, MatchingRun::query()->count(), MatchingItem::query()->count()]);
        $this->expectException(MatchingRefused::class);
        $this->compare();
    }

    public function testEachCompanyIsComparedOnceADayInTheMorningOfItsOwnDays(): void
    {
        $this->turnOn($this->riyadh, ['is_on' => true, 'runs_daily' => true]);
        $this->turnOn($this->kuwait, ['is_on' => true, 'runs_daily' => false]);
        $this->travelTo(Carbon::parse('2027-04-20 00:30:00', 'UTC'));
        config(['gcc.storefronts.countries.SA.timezone' => 'Asia/Riyadh']);
        $this->artisan('odoo:match')->assertSuccessful();
        $this->assertSame(0, MatchingRun::query()->count(), 'half past three in Riyadh is too early');
        $this->travelTo(Carbon::parse('2027-04-20 01:30:00', 'UTC'));
        $this->artisan('odoo:match')->assertSuccessful();
        $this->artisan('odoo:match')->assertSuccessful();
        $this->assertSame([['daily', '2027-04-20', 1]], MatchingRun::query()->get()->map(static fn (MatchingRun $run): array => [$run->purpose, $run->period_until->toDateString(), $run->odoo_scope_id])->all());
        $this->travelTo(Carbon::parse('2027-05-02 03:00:00', 'UTC'));
        $this->artisan('odoo:match')->assertSuccessful();
        $this->assertSame([['2027-04-01', '2027-04-30']], MatchingRun::query()->where('purpose', 'month')->get()->map(static fn (MatchingRun $run): array => [$run->period_from->toDateString(), $run->period_until->toDateString()])->all());
    }

    public function testARecordIsComparedAgainByItself(): void
    {
        $this->source->rows[1] = [$this->row('shop', 'payout:1', '100'), $this->row('odoo', 'payout:1', '105'), $this->row('shop', 'payout:2', '100'), $this->row('odoo', 'payout:2', '105')];
        $this->compare();
        $this->source->rows[1] = [$this->row('shop', 'payout:1', '100'), $this->row('odoo', 'payout:1', '100'), $this->row('shop', 'payout:2', '100'), $this->row('odoo', 'payout:2', '100')];

        $this->assertSame(1, app(MatchingRuns::class)->again($this->riyadh, new LocalRef(type: 'payout', id: '1')));
        $this->assertSame(['matched', 'differs'], [$this->said('payout:1')[0], $this->said('payout:2')[0]]);
    }
}
