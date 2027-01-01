<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\PaymentSettlementItem;
use App\Services\Payments\Engine\Contracts\SettlementProfiles;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Settlements\AccountOfAnAssignment;
use App\Services\Payments\Settlements\DaysOfAProfile;
use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\ChargedHow;
use App\Services\Payments\Settlements\MoneyOfPayments;
use App\Services\Payments\Settlements\NotSettled;
use App\Services\Payments\Settlements\ProfileBook;
use App\Services\Payments\Settlements\SettlementSwitches;
use App\Services\Payments\Settlements\StatementsBesidePayments;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use LogicException;

class TheRulesOfAnAccountTest extends SettlementTestCase
{
    private function asked(int $account, string $market = 'AE', string $currency = 'AED', ?int $company = 1, string $amount = '200'): array
    {
        $this->app->instance(AccountOfAnAssignment::class, new class($account) extends AccountOfAnAssignment {
            public function __construct(private readonly int $account)
            {
            }

            public function of(int $assignment): ?int
            {
                return $this->account;
            }
        });
        $context = new PaymentContext(market: $market, company: $company, currency: $currency, amount: $amount, channel: PaymentChannel::WEB);
        $profiles = app(SettlementProfiles::class);

        return [$profiles->inForce(assignmentId: 1, context: $context), $profiles->estimate(assignmentId: 1, context: $context)];
    }

    public function test_the_exception_of_a_market_answers_before_the_general_rule_and_the_later_one_before_the_earlier(): void
    {
        $account = $this->account();
        $general = $this->profile($account, charges: [$this->fixed('3')]);
        $forKuwait = $this->profile($account, ['market' => 'KW', 'starts_on' => '2026-11-01'], [$this->fixed('4')]);
        $forDinars = $this->profile($account, ['currency' => 'KWD'], [$this->fixed('5')]);
        $notYet = $this->profile($account, ['market' => 'KW', 'starts_on' => '2026-12-11'], [$this->fixed('9')]);

        $this->assertSame($general->id, $this->asked($account->id)[0]);
        $this->assertSame($forKuwait->id, $this->asked($account->id, 'KW', 'KWD')[0]);
        $this->assertSame($forDinars->id, $this->asked($account->id, 'SA', 'KWD')[0]);
        $this->travelTo(CarbonImmutable::parse('2026-12-11 08:00:00'));
        $this->assertSame($notYet->id, $this->asked($account->id, 'KW', 'KWD')[0]);
        $this->assertNull($this->asked($this->account('QA')->id)[0]);
    }

    public function test_the_rule_of_one_company_never_answers_for_another(): void
    {
        $account = $this->account();
        $this->profile($account, ['company_id' => 5]);

        $this->assertNull($this->asked($account->id, company: 6)[0]);
        $this->assertNull($this->asked($account->id, company: null)[0]);
        $this->assertNotNull($this->asked($account->id, company: 5)[0]);
    }

    public function test_an_estimate_is_given_only_where_the_tariff_says_every_part_of_it(): void
    {
        $account = $this->account();
        $percent = ['charged_for' => ChargedFor::Collection, 'method' => ChargedHow::PercentAndFixed, 'percent' => '2.5', 'fixed' => '1', 'least' => '2', 'most' => '20'];
        $this->profile($account, charges: [$percent + ['tax_percent' => '5']]);
        $unknownTax = $this->account('KW');
        $this->profile($unknownTax, charges: [$percent]);

        $this->assertSame(['fee' => '6.300000', 'net' => '193.700000', 'currency' => 'AED'], $this->asked($account->id)[1]);
        $this->assertSame('2.100000', $this->asked($account->id, amount: '10')[1]['fee']);
        $this->assertSame('21.000000', $this->asked($account->id, amount: '5000')[1]['fee']);
        $this->assertNull($this->asked($unknownTax->id)[1]['fee']);
        $this->assertNull($this->asked($account->id, currency: 'SAR')[1]['net']);
    }

    public function test_steps_a_way_of_paying_and_a_foreign_card_each_have_a_charge_of_their_own(): void
    {
        $account = $this->account();
        $of = ['charged_for' => ChargedFor::Collection, 'tax_percent' => '0'];
        $profile = $this->profile($account, charges: [
            $of + ['method' => ChargedHow::Steps, 'steps' => [['from' => '0', 'to' => '100', 'percent' => '3'], ['from' => '100.01', 'to' => null, 'percent' => '2']]],
            $of + ['method' => ChargedHow::Percent, 'percent' => '1', 'way' => 'apple_pay'],
            $of + ['method' => ChargedHow::Percent, 'percent' => '4', 'origin' => 'foreign'],
        ]);

        $this->assertMoney('3', $this->taken($this->attempt($account, 'A', '100', profile: $profile))->expected_fee);
        $this->assertMoney('4', $this->taken($this->attempt($account, 'B', '200', profile: $profile))->expected_fee);
        $this->assertMoney('2', $this->taken($this->attempt($account, 'C', '200', profile: $profile), more: ['way' => PaymentMethodKind::APPLE_PAY])->expected_fee);
        $unsaid = PaymentSettlementItem::query()->where('attempt_key', 'A')->sole();
        $this->assertSame(['way', 'origin'], $unsaid->worked_out_by['unsure'], 'That a narrower charge exists is said, and it is not applied.');
    }

    public function test_a_fee_comes_back_with_a_refund_only_where_the_tariff_says_so(): void
    {
        foreach ([[null, '-52'], [false, '-52'], [true, '-50.5']] as $index => [$isGivenBack, $net]) {
            $account = $this->account(['AE', 'KW', 'QA'][$index]);
            $profile = $this->profile($account, charges: [$this->fixed('3', isGivenBack: $isGivenBack), $this->fixed('2', ChargedFor::Refund)]);
            $attempt = $this->attempt($account, "A{$index}", '100', profile: $profile);
            $this->taken($attempt);
            $refund = $this->givenBack($attempt, '50', "refund-{$index}");

            $this->assertMoney($net, $refund->expected_net);
            $this->assertSame($isGivenBack, $refund->worked_out_by['first_fee_comes_back']);
        }
    }

    public function test_what_was_expected_is_never_worked_out_again_at_the_rate_of_another_day(): void
    {
        $account = $this->account();
        $profile = $this->profile($account, ['books_currency' => 'SAR'], [$this->fixed('3')]);
        $payment = $this->taken($this->attempt($account, 'A', '100', 'SAR', $profile, ['market' => 'SA']), at: self::TODAY);
        $this->assertSame(['rate_of_the_shop', '2026-12-10'], [$payment->rate_from, $payment->rate_day->toDateString()]);
        $this->assertMoney('97.93', $payment->settled_amount);
        $this->assertMoney('94.93', $payment->expected_net);

        $this->app->bind(\App\Services\Fulfillment\Support\CurrencyRateSource::class, static fn () => new \Tests\Support\FakeCurrencyRates(['USD' => 1.0, 'SAR' => 3.75, 'AED' => 9.0]));
        $this->taken($this->attempt($account, 'A', '100', 'SAR', $profile, ['market' => 'SA']));
        app(StatementsBesidePayments::class)->lookAtWhatIsLate();
        $this->assertMoney('97.93', $payment->fresh()->settled_amount);

        $this->expectException(LogicException::class);
        $payment->fresh()->update(['expected_fee' => '5']);
    }

    public function test_a_payment_of_an_earlier_day_is_not_valued_at_the_rate_of_today(): void
    {
        $account = $this->account();
        $profile = $this->profile($account, ['books_currency' => 'SAR']);
        $abroad = $this->taken($this->attempt($account, 'A', '100', 'SAR', $profile), at: '2026-12-05 10:00:00');
        $atHome = $this->taken($this->attempt($account, 'B', '100', 'AED', $profile), at: '2026-12-05 10:00:00');

        $this->assertSame([null, null, null], [$abroad->settled_amount, $abroad->rate, $abroad->expected_net]);
        $this->assertMoney('97', $atHome->expected_net);
        $this->assertNull($atHome->books_amount, 'Its worth in the books waits too.');
    }

    public function test_thousandths_are_kept_for_a_dinar(): void
    {
        $account = $this->account('KW');
        $profile = $this->profile($account, ['settled_currency' => 'KWD', 'time_zone' => 'Asia/Kuwait'], [['charged_for' => ChargedFor::Collection, 'method' => ChargedHow::Percent, 'percent' => '2.5', 'tax_percent' => '0']]);
        $payment = $this->taken($this->attempt($account, 'A', '10.234', 'KWD', $profile));

        $this->assertMoney('0.256', $payment->expected_fee);
        $this->assertMoney('9.978', $payment->expected_net);
    }

    public function test_a_payment_without_rules_is_kept_waits_and_is_filled_in_by_the_rule_of_its_own_day(): void
    {
        $account = $this->account();
        $payment = $this->taken($this->attempt($account, 'A', '100'));
        $this->assertNull($payment->expected_net);
        $this->assertFalse(app(MoneyOfPayments::class)->complete($payment));

        $this->profile($account, ['starts_on' => '2026-12-06'], [$this->fixed('9')]);
        $this->assertFalse(app(MoneyOfPayments::class)->complete($payment->fresh()));
        $this->profile($account, ['starts_on' => '2026-12-01'], [$this->fixed('3')]);
        $this->assertTrue(app(MoneyOfPayments::class)->complete($payment->fresh()));
        $this->assertMoney('97', $payment->fresh()->expected_net);
    }

    public function test_nobody_agrees_to_what_they_proposed_and_an_approved_rule_is_not_changed(): void
    {
        $account = $this->account();
        $book = app(ProfileBook::class);
        $draft = $book->write(profile: null, says: ['merchant_account_id' => $account->id, 'name' => 'x', 'starts_on' => '2026-12-01', 'settled_currency' => 'AED', 'time_zone' => 'Asia/Dubai'], charges: [$this->fixed('3')]);
        $book->propose(profile: $draft, by: 1);
        try {
            $book->approve(profile: $draft, by: 1);
            $this->fail('One person proposed and approved.');
        } catch (NotSettled) {
            $this->assertSame('proposed', $draft->fresh()->state->value);
        }
        $book->approve(profile: $draft, by: 2);

        foreach ([fn () => $draft->fresh()->update(['settled_currency' => 'USD']), fn () => $draft->tariffs()->first()->update(['fixed' => '1']), fn () => $draft->fresh()->delete()] as $change) {
            try {
                $change();
                $this->fail('An approved profile was changed.');
            } catch (LogicException) {
                $this->assertMoney('3', $draft->tariffs()->first()->fixed);
            }
        }

        $again = $book->startFrom($draft->fresh());
        $this->assertSame('2026-12-10', $again->starts_on->toDateString());
        $this->assertMoney('3', $again->tariffs->sole()->fixed);
    }

    public function test_two_rules_for_the_very_same_thing_from_one_day_are_refused(): void
    {
        $account = $this->account();
        $this->profile($account);
        $this->expectException(NotSettled::class);
        $this->profile($account);
    }

    public function test_the_day_of_the_provider_and_the_day_its_money_is_due(): void
    {
        $days = app(DaysOfAProfile::class);
        $account = $this->account();
        // 20:30 in Dubai, half an hour after the provider closed its day.
        $at = CarbonImmutable::parse('2026-12-10 16:30:00', 'UTC');
        $of = fn (array $says) => $this->profile($account, $says + ['cut_off' => '20:00', 'days_to_arrive' => 1]);

        $this->assertSame('2026-12-11', $days->dayOf($of(['market' => 'AE']), $at)->toDateString());
        $this->assertSame('2026-12-12', $days->dueOn($of(['market' => 'SA']), $at)->toDateString());
        $this->assertSame('2026-12-14', $days->dueOn($of(['market' => 'KW', 'cycle' => 'weekly', 'cycle_day' => 0]), $at)->toDateString());
        $this->assertSame('2026-12-16', $days->dueOn($of(['market' => 'QA', 'cycle' => 'twice_a_month']), $at)->toDateString());
        $this->assertSame('2027-01-06', $days->dueOn($of(['market' => 'BH', 'cycle' => 'monthly', 'cycle_day' => 5]), $at)->toDateString());
        $this->assertNull($days->dueOn($of(['market' => 'OM', 'cycle' => 'when_asked']), $at));
    }

    public function test_switched_off_it_writes_nothing_asks_nothing_and_a_payment_starts_as_before(): void
    {
        $account = $this->account();
        $profile = $this->profile($account);
        $this->turn(SettlementSwitches::KEPT, false);
        $this->statements->state(self::SOURCE, 'S1', [[\App\Services\Payments\Settlements\Enums\LineKind::Receipt, '100', 'ref-A']]);

        DB::enableQueryLog();
        $money = app(MoneyOfPayments::class);
        $this->assertNull($money->taken(new \App\Services\Payments\Settlements\Data\MoneyTaken(attempt: $this->attempt($account, 'A', '100', profile: $profile), at: CarbonImmutable::now())));
        $this->assertSame([null, ['fee' => null, 'net' => null, 'currency' => null]], $this->asked($account->id));
        $this->assertSame(0, $this->look());
        $this->artisan('payments:settlements')->assertSuccessful();
        $this->assertSame([], array_values(array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => str_contains($query, 'payment_settlement'))));
        $this->assertSame(0, PaymentSettlementItem::query()->count());
    }
}
