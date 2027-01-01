<?php

namespace Tests\Feature\Odoo\Channels;

use App\Enums\Odoo\MatchState;
use App\Models\ChannelBankUse;
use App\Models\ChannelPayout;
use App\Models\ChannelStatement;
use App\Models\ChannelStatementLine;
use App\Services\Odoo\Channels\Bank\BankBook;
use App\Services\Odoo\Channels\Bank\WhereAPayoutStands;
use App\Services\Odoo\Channels\MovementGroup;
use App\Services\Odoo\Channels\NotTaken;
use App\Services\Odoo\Channels\Statements\PayoutBook;
use Illuminate\Support\Facades\DB;
use Tests\Support\FakeCurrencyRates;

/** The four records of a settlement, each beside the others. Every sum is worked out by hand beside its test. */
class WhatIsOwedAndWhatArrivedTest extends SettlementTestCase
{
    private function announce(ChannelStatement $statement, string $amount, string $reference = 'PAY-1', ?array $parts = null): ChannelPayout
    {
        return app(PayoutBook::class)->announce(source: $statement->source, reference: $reference, amount: $amount, on: '2027-01-10', parts: $parts ?? [$statement->id => $amount], by: 1);
    }

    private function stateOf(ChannelPayout $payout): MatchState
    {
        return app(WhereAPayoutStands::class)->of(ChannelPayout::query()->whereKey($payout->id)->get())[$payout->id]['state'];
    }

    public function test_730_are_owed_720_arrive_10_stay_open_and_the_50_held_back_are_no_fee(): void
    {
        $bank = $this->bank();
        $statement = $this->take($this->source(['bank_account_id' => $bank->id]), self::A_WEEK);
        $figures = $this->figures($statement);

        $this->assertSame(['1000.000000', '-100.000000', '-120.000000', '50.000000', '730.000000'], [
            $figures->of(MovementGroup::Sale)->toStorage(), $figures->of(MovementGroup::Refund)->toStorage(), $figures->of(MovementGroup::Fee)->toStorage(), $figures->held()->toStorage(), $figures->payable()->toStorage(),
        ]);

        $payout = $this->announce($statement, '730');
        [$line] = $this->bankLines($bank, "2027-01-11,TRANSFER PAY-1,720.00\n");
        app(BankBook::class)->payout(line: $line, payout: $payout, told: [], by: 1);

        $after = $this->figures($statement);
        $this->assertSame(['720.000000', '10.000000', '50.000000', '-120.000000', '1000.000000'], [
            $after->arrived->toStorage(), $after->open()->toStorage(), $after->held()->toStorage(), $after->of(MovementGroup::Fee)->toStorage(), $after->of(MovementGroup::Sale)->toStorage(),
        ]);
        $this->assertSame(MatchState::Partial, $this->stateOf($payout));
        $this->assertSame(6, ChannelStatementLine::count(), 'the transfer made a line of its own');
        $this->assertSame(0, DB::table('operational_cost_entries')->count());
        $this->assertSame(0, DB::table('sales_channel_events')->count());
    }

    public function test_one_settlement_comes_in_two_transfers(): void
    {
        $bank = $this->bank();
        $statement = $this->take($this->source(['bank_account_id' => $bank->id]), self::A_WEEK);
        $first = $this->announce($statement, '430', 'PAY-1');
        $second = $this->announce($statement, '300', 'PAY-2');
        [$one, $two] = $this->bankLines($bank, "2027-01-11,PAY-1,430\n2027-01-15,PAY-2,300\n");
        $book = app(BankBook::class);
        $book->payout(line: $one, payout: $first, told: [], by: 1);
        $this->assertSame('300.000000', $this->figures($statement)->open()->toStorage());
        $book->payout(line: $two, payout: $second, told: [], by: 1);

        $this->assertSame('0.000000', $this->figures($statement)->open()->toStorage());
        $this->assertSame([MatchState::Matched, MatchState::Matched], [$this->stateOf($first), $this->stateOf($second)]);
    }

    public function test_one_transfer_pays_two_settlements_and_a_part_of_it_says_nothing_of_either(): void
    {
        $bank = $this->bank();
        $source = $this->source(['bank_account_id' => $bank->id]);
        $first = $this->take($source, self::A_WEEK);
        $second = $this->take($source, self::HEADER . "S-2,2027-01-08,Sale,1003,270,SAR\n", name: 'next.csv');
        $payout = $this->announce($first, '1000', 'PAY-9', [$first->id => '730', $second->id => '270']);
        [$one, $two] = $this->bankLines($bank, "2027-01-11,PAY-9,900\n2027-01-12,PAY-9 REST,100\n");

        app(BankBook::class)->payout(line: $one, payout: $payout, told: [], by: 1);
        $this->assertNull($this->figures($first)->open());
        $this->assertNull($this->figures($second)->open());

        app(BankBook::class)->payout(line: $two, payout: $payout, told: [], by: 1);
        $this->assertSame(['0.000000', '0.000000'], [$this->figures($first)->open()->toStorage(), $this->figures($second)->open()->toStorage()]);
    }

    /** 1,000 riyals at 0.0820 are 82.000 dinars. 81.400 came and the bank says it kept 0.500, so the exchange took 0.100. */
    public function test_another_currency_shows_the_fee_of_the_bank_and_the_exchange_apart(): void
    {
        $bank = $this->bank(['currency' => 'KWD']);
        $statement = $this->take($this->source(['bank_account_id' => $bank->id]), self::HEADER . "S-1,2027-01-04,Sale,1001,1000,SAR\n");
        $payout = $this->announce($statement, '1000');
        [$line] = $this->bankLines($bank, "2027-01-11,PAY-1,81.400,0.500\n", "Date,Description,Amount,Charges\n");

        $use = app(BankBook::class)->payout(line: $line, payout: $payout, told: ['rate' => '0.0820', 'rate_day' => '2027-01-10'], by: 1);

        $this->assertSame(['81.400000', '1000.000000', 'SAR', '0.500000', '-0.100000', '2027-01-10', 'told'], [
            $use->amount, $use->settled, $use->settled_currency, $use->bank_fee, $use->exchange_difference, $use->rate_day->toDateString(), $use->rate_from,
        ]);
        $this->assertSame('0.000000', $this->figures($statement)->open()->toStorage());
        $this->assertSame('0.000000', app(BankBook::class)->leftOf($line->fresh())->toStorage());
        $this->app->bind(\App\Services\Fulfillment\Support\CurrencyRateSource::class, static fn () => new FakeCurrencyRates());
        $this->assertSame('0.0820000000', number_format((float) $use->fresh()->rate, 10, '.', ''), 'the rate is kept and not looked up again');
    }

    public function test_the_bank_kept_10_and_says_so_then_nothing_stays_open(): void
    {
        $bank = $this->bank();
        $statement = $this->take($this->source(['bank_account_id' => $bank->id]), self::A_WEEK);
        $payout = $this->announce($statement, '730');
        [$line] = $this->bankLines($bank, "2027-01-11,PAY-1,720,10\n", "Date,Description,Amount,Charges\n");
        $use = app(BankBook::class)->payout(line: $line, payout: $payout, told: [], by: 1);

        $this->assertSame(['730.000000', '10.000000', null], [$use->settled, $use->bank_fee, $use->exchange_difference]);
        $this->assertSame(MatchState::Matched, $this->stateOf($payout));
    }

    public function test_an_amount_that_was_used_is_not_used_again(): void
    {
        $bank = $this->bank();
        $statement = $this->take($this->source(['bank_account_id' => $bank->id]), self::A_WEEK);
        $first = $this->announce($statement, '400', 'PAY-1');
        $second = $this->announce($statement, '330', 'PAY-2');
        [$line] = $this->bankLines($bank, "2027-01-11,PAY-1,500\n");
        $book = app(BankBook::class);
        $book->payout(line: $line, payout: $first, told: ['amount' => '400'], by: 1);

        foreach (range(1, 10) as $again) {
            foreach ([[$first, '400'], [$first, '100'], [$second, '330']] as [$payout, $amount]) {
                try {
                    $book->payout(line: $line, payout: $payout, told: ['amount' => $amount], by: 1);
                    $this->fail('an amount was used twice');
                } catch (NotTaken) {
                }
            }
        }
        $this->assertSame(1, ChannelBankUse::count());
        $this->assertSame('100.000000', $book->leftOf($line)->toStorage());

        $book->takeBack(ChannelBankUse::sole());
        $this->assertSame('500.000000', $book->leftOf($line)->toStorage());
        $this->assertSame('730.000000', $this->figures($statement)->open()->toStorage());
    }

    public function test_without_a_line_of_the_bank_nobody_says_that_it_arrived_or_that_it_did_not(): void
    {
        $bank = $this->bank();
        $statement = $this->take($this->source(['bank_account_id' => $bank->id]), self::A_WEEK);
        $payout = $this->announce($statement, '730');
        $this->assertSame(MatchState::NoEvidence, $this->stateOf($payout));

        $this->bankLines($bank, "2027-01-02,SOMETHING ELSE,12\n");
        $this->assertSame(MatchState::NoEvidence, $this->stateOf($payout), 'the file ends before the day of the payout');

        $this->bankLines($bank, "2027-01-09,RENT,-900\n2027-01-20,SOMETHING ELSE,30\n");
        $this->assertSame(MatchState::AwaitingTransfer, $this->stateOf($payout));

        app(PayoutBook::class)->endAs($payout, 'failed');
        $this->assertSame(MatchState::NotApplicable, $this->stateOf($payout));
        $this->assertSame('730.000000', $this->figures($statement)->closing()->toStorage(), 'a payout that failed is owed again');
    }

    public function test_a_line_the_bank_took_back_pays_nothing(): void
    {
        $bank = $this->bank();
        $statement = $this->take($this->source(['bank_account_id' => $bank->id]), self::A_WEEK);
        $payout = $this->announce($statement, '730');
        [$came, $back] = $this->bankLines($bank, "2027-01-11,PAY-1,730\n2027-01-13,PAY-1 RETURNED,-730\n");
        $book = app(BankBook::class);
        $book->payout(line: $came, payout: $payout, told: [], by: 1);
        $book->reverse($came, $back);

        $this->assertSame('730.000000', $this->figures($statement)->open()->toStorage());
        $this->assertSame(['0.000000', '0.000000'], [$book->leftOf($came->fresh())->toStorage(), $book->leftOf($back->fresh())->toStorage()]);
        $this->expectException(NotTaken::class);
        $book->payout(line: $came, payout: $payout, told: [], by: 1);
    }

    public function test_the_same_amount_is_offered_and_never_tied_by_itself(): void
    {
        $bank = $this->bank();
        $statement = $this->take($this->source(['bank_account_id' => $bank->id]), self::A_WEEK);
        $this->announce($statement, '365', 'PAY-1');
        $this->announce($statement, '300', 'PAY-10');
        [$line] = $this->bankLines($bank, "2027-01-11,REF PAY-10 THANKS,365\n");

        $may = app(BankBook::class)->mayHavePaid($line);
        $this->assertSame([['PAY-10', true], ['PAY-1', false]], $may->map(static fn (array $one): array => [$one['payout']->reference, $one['is_named']])->all());
        $this->assertSame(0, ChannelBankUse::count());
    }

    public function test_money_of_another_country_pays_nothing_here(): void
    {
        $abroad = $this->bank(['storefront_country' => 'KW']);
        $statement = $this->take($this->source(), self::A_WEEK);
        $payout = $this->announce($statement, '730');
        [$line] = $this->bankLines($abroad, "2027-01-11,PAY-1,730\n");

        $this->assertCount(0, app(BankBook::class)->mayHavePaid($line));
        $this->expectException(NotTaken::class);
        app(BankBook::class)->payout(line: $line, payout: $payout, told: [], by: 1);
    }

    public function test_a_payout_gives_no_more_than_it_has_and_no_more_than_is_owed(): void
    {
        $statement = $this->take($this->source(), self::A_WEEK);
        $payouts = app(PayoutBook::class);
        $payout = $this->announce($statement, '500', 'PAY-1', []);
        $payouts->giveTo($payout, $statement, '500');
        $payouts->giveTo($payout, $statement, '450');
        $this->assertSame('280.000000', $this->figures($statement)->closing()->toStorage());

        $large = $this->announce($statement, '900', 'PAY-2', []);
        foreach ([[$payout, '501'], [$large, '281'], [$large, '0'], [$large, '-1']] as [$from, $amount]) {
            try {
                $payouts->giveTo($from, $statement, $amount);
                $this->fail('too much was given');
            } catch (NotTaken) {
            }
        }
        $this->assertSame('280.000000', $this->figures($statement)->closing()->toStorage());
    }

    /** 12.345 less 0.617 is 11.728. */
    public function test_a_dinar_keeps_its_three_places(): void
    {
        $statement = $this->take($this->source(['currency' => 'KWD', 'storefront_country' => 'KW']), "Statement Number,Date,Type,Order ID,Amount,Currency\nK-1,2027-01-04,Sale,1,12.345,KWD\nK-1,2027-01-04,Commission,1,-0.617,KWD\n");
        $this->assertSame('11.728000', $this->figures($statement)->payable()->toStorage());
    }
}
