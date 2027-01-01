<?php

namespace Tests\Feature\Odoo\Matching;

use App\Enums\Odoo\Matching\ProposalState;
use App\Models\Odoo\Matching\MatchingClosing;
use App\Models\Odoo\Matching\MatchingProposal;
use App\Models\Odoo\Matching\MatchingStep;
use App\Services\Odoo\Contracts\ReadsOdoo;
use App\Services\Odoo\Data\RemoteRecord;
use App\Services\Odoo\Data\RemoteRef;
use App\Services\Odoo\Matching\ClosedMonths;
use App\Services\Odoo\Matching\ClosingDesk;
use App\Services\Odoo\Matching\Contracts\ExplainsTheProfit;
use App\Services\Odoo\Matching\Data\BridgeLine;
use App\Services\Odoo\Matching\ProfitBridge;
use App\Services\Odoo\Matching\Proposals;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery;

class AMonthIsFrozenTest extends MatchingTestCase
{
    public function testAMonthIsFrozenAfterItsLastDayWhereTheCompanyIs(): void
    {
        config(['gcc.storefronts.countries.SA.timezone' => 'Asia/Riyadh']);
        $this->itAgrees();
        $this->travelTo(Carbon::parse('2027-03-31 20:59:00', 'UTC'));
        $this->assertRefused(fn () => $this->freeze());
        $this->travelTo(Carbon::parse('2027-03-31 21:00:00', 'UTC'));
        $this->assertSame(['2027-03-01', '2027-03-31', 1], [$this->freeze()->period_from->toDateString(), MatchingClosing::query()->first()->period_until->toDateString(), MatchingClosing::query()->count()]);
    }

    public function testAMonthWithADifferenceIsNotApproved(): void
    {
        $this->source->rows[1] = [$this->row('shop', 'payout:3', '100'), $this->row('odoo', 'payout:3', '105')];
        $closing = $this->freeze();
        $this->assertSame([['what' => 'differences_without_an_answer', 'count' => 1]], $closing->blockers);
        $this->assertRefused(fn () => $this->ask($closing));

        $this->answer(app(Proposals::class)->accept($this->riyadh, $this->caseOf('payout:3'), 'A known rounding of the channel', 1));
        $again = $this->freeze();
        $this->assertSame([[], 2, MatchingClosing::REPLACED], [$again->blockers, $again->version, $closing->refresh()->state]);
        $this->assertSame(ProposalState::Done, $this->ask($again, answered: true)->state);
        $this->assertSame([MatchingClosing::APPROVED, 1, 2], [$again->refresh()->state, $again->frozen_by, $again->approved_by]);
    }

    public function testAnApprovedMonthStaysAndWhatComesLateIsWrittenBesideIt(): void
    {
        $this->itAgrees();
        $closing = $this->freeze();
        $this->ask($closing, answered: true);
        $this->source->rows[1][] = $this->row('shop', 'payout:9', '12', day: '2027-03-30');
        $this->source->rows[1][1] = $this->row('odoo', 'payout:1', '90');
        $this->compare();
        $this->compare();

        $this->assertSame(1, $closing->items()->count());
        $this->assertSame('matched', $closing->items()->first()->state->value);
        $this->assertTrue(app(ClosedMonths::class)->isUntouched($closing->refresh()));
        $this->assertSame(['payout:1', 'payout:9'], MatchingStep::query()->where('what', 'came_late')->get()->map(static fn (MatchingStep $step): string => $step->after['event'])->sort()->values()->all());
    }

    public function testADifferenceThatCameAfterTheFreezeKeepsTheMonthFromBeingApproved(): void
    {
        $this->itAgrees();
        $closing = $this->freeze();
        $proposal = $this->ask($closing);
        $this->source->rows[1][1] = $this->row('odoo', 'payout:1', '90');
        $this->compare();

        $this->assertSame([ProposalState::Lapsed, MatchingClosing::FROZEN], [$this->answer($proposal)->state, $closing->refresh()->state]);
        $this->assertRefused(fn () => $this->ask($closing));
        $this->assertSame([['what' => 'differences_without_an_answer', 'count' => 1]], $this->freeze()->blockers);
    }

    public function testAnEventThatCameAfterTheFreezeKeepsTheMonthFromBeingApproved(): void
    {
        $this->itAgrees();
        $closing = $this->freeze();
        array_push($this->source->rows[1], $this->row('shop', 'payout:9', '12', day: '2027-04-02'));
        $this->compare();
        $this->assertSame(MatchingClosing::FROZEN, $closing->refresh()->state);
        array_push($this->source->rows[1], $this->row('shop', 'payout:8', '12', day: '2027-03-30'));
        $this->compare();
        $this->assertRefused(fn () => $this->ask($closing));
    }

    public function testAFrozenFigureThatWasChangedIsNotApproved(): void
    {
        $this->itAgrees();
        $closing = $this->freeze();
        $proposal = $this->ask($closing);
        DB::table('odoo_matching_closing_items')->update(['amount' => '99']);

        $this->assertFalse(app(ClosedMonths::class)->isUntouched($closing));
        $this->assertSame([ProposalState::Lapsed, MatchingClosing::FROZEN], [$this->answer($proposal)->state, $closing->refresh()->state]);
    }

    public function testASideThatWasNotReadKeepsAMonthOpen(): void
    {
        $this->source->needs = ['shop', 'odoo', 'bank'];
        $this->itAgrees();

        $this->assertSame(['sides_not_read', 'events_without_evidence'], array_column($this->freeze()->blockers, 'what'));
    }

    public function testTheTwoProfitsAreBridgedAndTheRestIsShown(): void
    {
        config(['operational_costs.base_currency' => 'SAR']);
        $this->mock(ReadsOdoo::class, static function ($odoo): void {
            $odoo->allows('has')->andReturnUsing(static fn ($scope, string $model, array $fields): bool => $fields !== ['period_lock_date']);
            $odoo->allows('one')->andReturn(new RemoteRecord(new RemoteRef('res.company', 1), ['fiscalyear_lock_date' => '2027-02-28', 'tax_lock_date' => false, 'currency_id' => [1, 'SAR']]));
            $odoo->allows('all')->with(Mockery::any(), 'account.move.line', Mockery::any(), ['balance'])->andReturn([
                new RemoteRecord(new RemoteRef('account.move.line', 1), ['balance' => '-1000']), new RemoteRecord(new RemoteRef('account.move.line', 2), ['balance' => '270.5']),
            ]);
        });
        $explains = Mockery::mock(ExplainsTheProfit::class);
        $explains->allows('lines')->andReturn([new BridgeLine(cause: BridgeLine::TIMING, words: 'rent_of_the_next_month', currency: 'SAR', amount: '700')]);
        $this->app->instance('test.bridge', $explains);
        $this->app->tag(['test.bridge'], ExplainsTheProfit::TAG);
        $this->itAgrees();
        $closing = $this->freeze();

        $this->assertSame(['fiscalyear_lock_date' => '2027-02-28'], $closing->books['locks']);
        $this->assertSame(['729.500000', '700.000000', '29.500000'], [$closing->bridge['books'], $closing->bridge['explained'], $closing->bridge['unexplained']]);
        $this->assertSame([BridgeLine::ESTIMATE, BridgeLine::TIMING], array_column($closing->bridge['lines'], 'cause'));
        $this->assertSame('2027-03-01', app(ClosedMonths::class)->firstOpenDay($this->riyadh, '2027-02-10'));
        $this->assertFalse($closing->booksAreLocked(), 'a lock until the end of February leaves March open');
        foreach ([['fiscalyear_lock_date', '2027-03-31', true], ['hard_lock_date', '2027-04-30', true], ['fiscalyear_lock_date', '2027-03-30', false], ['tax_lock_date', '2027-12-31', false], ['period_lock_date', '2027-12-31', false]] as [$lock, $day, $isLocked]) {
            $closing->books = ['locks' => [$lock => $day]] + $closing->books;
            $this->assertSame($isLocked, $closing->booksAreLocked(), "$lock $day");
        }
    }

    public function testWithoutOdooThereIsNoProfitOfTheBooksAndNoRest(): void
    {
        $this->itAgrees();
        $closing = $this->freeze();

        $this->assertSame(['not_connected', null, null], [$closing->books['state'], $closing->bridge['books'], $closing->bridge['unexplained']]);
        $this->assertInstanceOf(ProfitBridge::class, app(ProfitBridge::class));
    }

    private function itAgrees(): void
    {
        $this->source->rows[1] = [$this->row('shop', 'payout:1', '100'), $this->row('odoo', 'payout:1', '100')];
    }

    private function freeze(): MatchingClosing
    {
        return app(ClosingDesk::class)->freeze($this->riyadh, '2027-03', 1);
    }

    private function ask(MatchingClosing $closing, bool $answered = false): MatchingProposal
    {
        $proposal = app(Proposals::class)->closing($this->riyadh, $closing, 'Looked at with the accountant', 1);

        return $answered ? $this->answer($proposal) : $proposal;
    }
}
