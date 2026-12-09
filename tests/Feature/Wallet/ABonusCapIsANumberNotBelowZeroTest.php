<?php

namespace Tests\Feature\Wallet;

use App\Events\AddFundToWalletEvent;
use App\Http\Controllers\Admin\Customer\CustomerWalletController;
use App\Http\Requests\Admin\BonusSetupRequest;
use App\Utils\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use ReflectionMethod;
use Tests\Support\BuildsWalletTopUpWorld;
use Tests\TestCase;
use TypeError;

/**
 * The cap on a percentage top-up bonus is money, and the one rule set that writes it asked only that the field be there.
 *
 * `add_fund_bonus_categories.max_bonus_amount` is the ceiling on what a percentage band pays a customer who tops up their wallet. Two
 * admin screens write it -- `CustomerWalletController::addBonusSetup()` and `::update()` -- and both go through
 * `App\Http\Requests\Admin\BonusSetupRequest`, where the rule is `required_if:bonus_type,percentage` and nothing else. The two sibling
 * figures in the same rule set, `bonus_amount` and `min_add_money_amount`, each ask `required|numeric|min:.01`. The odd one out is the
 * only one of the three that is a cap.
 *
 * A cap below zero is a DEBIT on a top-up, and the last test here drives it: `Helpers::add_fund_to_wallet_bonus()` works out
 * `(amount * bonus_amount) / 100` for a percentage band and then, because the applied figure is greater than the cap, replaces it WITH
 * the cap; `WalletPosting::movementOf()` hands that to the `add_fund` posting as its bonus, and `CustomerWalletWriter` moves the balance
 * by `bonus + credit - debit`. A customer who pays 100 with a cap of -20 in force is credited 80.
 *
 * The form already says so: `type="number" min="0"` on the input, in both wallet-bonus blades.
 */
class ABonusCapIsANumberNotBelowZeroTest extends TestCase
{
    use BuildsWalletTopUpWorld;

    private const CAP_ON_RECORD = 5000.0;

    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildWalletTopUpWorld();
        $this->installTheTopUpRegister();
        $this->customer = $this->aCustomer(balance: 0.0);
        Event::fake([AddFundToWalletEvent::class]);
    }

    public function test_a_cap_below_zero_is_refused(): void
    {
        $this->assertSame(['max_bonus_amount'], $this->whatTheRuleSetRefuses(cap: '-20'), 'a cap of -20 was taken');
    }

    public function test_a_cap_that_is_not_a_number_is_refused(): void
    {
        $this->assertSame(['max_bonus_amount'], $this->whatTheRuleSetRefuses(cap: 'none'), 'the word "none" was taken as a cap');
    }

    public function test_the_cap_an_operator_really_types_is_still_taken(): void
    {
        $this->assertSame([], $this->whatTheRuleSetRefuses(cap: (string) self::CAP_ON_RECORD), 'a cap of 5000 was refused');
    }

    /** A fixed bonus has nothing to cap, and this screen never asked it to: that is `required_if` and it is unchanged. */
    public function test_a_fixed_bonus_is_still_asked_for_no_cap_at_all(): void
    {
        $this->assertSame([], $this->whatTheRuleSetRefuses(cap: null, bonusType: 'fixed'), 'a fixed bonus was asked for a cap');
    }

    /**
     * And a cap of zero is taken, which is not an indulgence: the edit form renders the field for every bonus type and prints
     * `usdToDefaultCurrency(...) ?? 0`, so editing a FIXED bonus posts a cap of 0. A rule of `min:.01` -- which is what the two sibling
     * figures ask -- would refuse every edit of a fixed bonus.
     */
    public function test_the_zero_the_edit_form_posts_for_a_fixed_bonus_is_still_taken(): void
    {
        $this->assertSame([], $this->whatTheRuleSetRefuses(cap: '0', bonusType: 'fixed'), 'the cap of 0 the edit form posts was refused');
        $this->assertSame([], $this->whatTheRuleSetRefuses(cap: '0'), 'a percentage band capped at nothing was refused');
    }

    /** The rule set above is only worth measuring if it is the one the screens use, so that is asked of the screens themselves. */
    public function test_both_bonus_screens_are_written_through_that_one_rule_set(): void
    {
        foreach (['addBonusSetup', 'update'] as $screen) {
            $parameter = (new ReflectionMethod(CustomerWalletController::class, $screen))->getParameters()[0];

            $this->assertSame(
                BonusSetupRequest::class,
                $parameter->getType()?->getName(),
                $screen . ' no longer asks BonusSetupRequest, so the rules measured here are not the rules it writes under',
            );
        }
    }

    /**
     * What a word did on both screens before the rule: the figure reaches `currencyConverter(float|null $amount = 0, ...)`, where a
     * non-numeric string is a TypeError -- an `Error` and not an `Exception`, so no `catch (Exception)` would have caught it, and
     * neither screen has one. The operator met a 500.
     */
    public function test_a_word_in_the_cap_is_a_type_error_in_the_converter_both_screens_use(): void
    {
        $this->expectException(TypeError::class);

        currencyConverter('none');
    }

    /** The consequence, driven end to end through the real top-up hook. */
    public function test_a_cap_below_zero_takes_money_off_what_a_customer_tops_up(): void
    {
        $this->aPercentageTopUpBonus(percent: 10.0, fromAmount: 50.0, cap: -20.0);

        $this->assertSame(-20.0, (float) Helpers::add_fund_to_wallet_bonus(100.0), 'the bonus the bands answer for a 100 top-up');

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: 100.0));

        $this->assertSame(80.0, round($this->walletBalanceOf($this->customer), 2), 'the customer paid 100 and the negative cap took 20 of it');
        $this->assertSame(
            -20.0,
            (float) DB::table('wallet_transactions')->where('user_id', $this->customer)->value('admin_bonus'),
            'and the row says so: the bonus on the top-up is a debit',
        );
    }

    /** And the same band with the cap an operator would really type pays the bonus it is meant to. */
    public function test_a_cap_above_the_bonus_leaves_the_bonus_alone(): void
    {
        $this->aPercentageTopUpBonus(percent: 10.0, fromAmount: 50.0, cap: self::CAP_ON_RECORD);

        add_fund_to_wallet_success($this->aPaidTopUp(customer: $this->customer, amount: 100.0));

        $this->assertSame(110.0, round($this->walletBalanceOf($this->customer), 2), 'a 10 per cent bonus under a 5000 cap');
    }

    /** @return list<string> the fields the rule set refused */
    private function whatTheRuleSetRefuses(?string $cap, string $bonusType = 'percentage'): array
    {
        $posted = [
            'title' => 'Ramadan', 'bonus_type' => $bonusType, 'bonus_amount' => '10', 'min_add_money_amount' => '50',
            'start_date_time' => '2026-12-01 00:00:00', 'end_date_time' => '2026-12-31 00:00:00',
        ] + ($cap === null ? [] : ['max_bonus_amount' => $cap]);

        $request = BonusSetupRequest::create('/admin/customer/wallet/bonus-setup', 'POST', $posted);

        return Validator::make($request->all(), $request->rules(), $request->messages())->errors()->keys();
    }

    /** A percentage band on every top-up of at least the given amount, capped at the given figure. */
    private function aPercentageTopUpBonus(float $percent, float $fromAmount, float $cap): void
    {
        DB::table('add_fund_bonus_categories')->insert([
            'title' => 'A percentage bonus', 'bonus_type' => 'percentage', 'bonus_amount' => $percent,
            'min_add_money_amount' => $fromAmount, 'max_bonus_amount' => $cap,
            'start_date_time' => now()->subDay(), 'end_date_time' => now()->addDay(), 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
