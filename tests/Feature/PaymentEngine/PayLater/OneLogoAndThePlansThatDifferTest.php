<?php

namespace Tests\Feature\PaymentEngine\PayLater;

use App\Enums\Bnpl\LenderDecides;
use App\Enums\Bnpl\PlanUnit;
use App\Enums\Payments\PaymentMethodKind;
use App\Services\Payments\Bnpl\Plans\DemandsItsWidget;
use App\Services\Payments\Bnpl\Plans\GivesPlansOfAWay;
use App\Services\Payments\Bnpl\Plans\PlanPayment;
use App\Services\Payments\Bnpl\Plans\PlanRhythm;
use App\Services\Payments\Bnpl\Plans\PlansOfAWay;
use App\Services\Payments\Bnpl\Plans\PlanSources;
use App\Services\Payments\Bnpl\Plans\PriceShown;
use App\Services\Payments\Bnpl\Plans\ProgrammeRegister;
use App\Services\Payments\Bnpl\Plans\ProviderPlan;
use App\Services\Payments\Bnpl\Plans\ProviderWidget;
use App\Services\Payments\Bnpl\Plans\WayShown;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ChosenWay;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The figures are made up. No provider gave them, and none is written anywhere but here. */
class OneLogoAndThePlansThatDifferTest extends TestCase
{
    private const PRICE = '2400';

    #[Test]
    public function four_equal_payments_cost_nothing_more_than_the_price(): void
    {
        $plan = $this->plan(first: '600', later: array_fill(0, 3, '600'), total: '2400', fees: '0');

        $this->assertSame([4, '0'], [$plan->numberOfPayments(), $plan->moreThan(self::PRICE)]);
    }

    #[Test]
    public function a_smaller_first_payment_and_its_fees_are_counted_once(): void
    {
        $plan = $this->plan(first: '480', later: array_fill(0, 6, '340'), total: '2520', fees: '120');

        $this->assertSame([7, '120'], [$plan->numberOfPayments(), $plan->moreThan(self::PRICE)]);
        $this->assertSame([PlanUnit::MONTH, 1, LenderDecides::WHILE_PAYING], [$plan->every->unit, $plan->every->count, $plan->decides]);
    }

    #[Test]
    public function fees_laid_on_top_of_the_total_a_second_time_are_no_plan(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->plan(first: '480', later: array_fill(0, 6, '340'), total: '2640', fees: '120');
    }

    #[Test]
    public function a_last_payment_of_another_amount_is_kept_as_it_is(): void
    {
        $plan = $this->plan(first: '800.01', later: ['800.00', '799.99'], total: '2400.00');

        $this->assertSame(['800.00', '799.99'], array_column($plan->later, 'amount'));
        $this->assertNull($plan->fees);
    }

    #[Test]
    public function a_plan_belongs_to_the_account_and_the_rules_that_gave_it_out(): void
    {
        $plan = $this->plan(account: 1);

        $this->assertTrue($plan->wasGivenOutBy(1, 'v1'));
        $this->assertFalse($plan->wasGivenOutBy(2, 'v1'));
        $this->assertFalse($plan->wasGivenOutBy(1, 'v2'));
        $this->expectException(InvalidArgumentException::class);
        new WayShown(gateway: 'one', accountId: 2, way: $this->valu(), plans: [$plan]);
    }

    #[Test]
    public function the_plan_of_a_bank_is_never_shown_as_one_of_a_company_that_lends(): void
    {
        $ofABank = $this->plan(way: new ChosenWay(kind: PaymentMethodKind::BANK_INSTALMENTS, programme: 'valu'));

        $this->expectException(InvalidArgumentException::class);
        new WayShown(gateway: 'one', accountId: 1, way: $this->valu(), plans: [$ofABank]);
    }

    #[Test]
    public function three_accounts_that_carry_one_company_are_one_logo_and_only_plans_that_differ_stay(): void
    {
        $six = ['first' => '480', 'later' => array_fill(0, 6, '340'), 'total' => '2520', 'fees' => '120'];
        $shown = app(PlansOfAWay::class)->eachOnce([
            new WayShown(gateway: 'kashier', accountId: 3, way: $this->valu()),
            new WayShown(gateway: 'one', accountId: 1, way: $this->valu(), plans: [$this->plan()]),
            new WayShown(gateway: 'two', accountId: 2, way: $this->valu(), plans: [$this->plan(gateway: 'two', account: 2, number: '91'), $this->plan(...$six, gateway: 'two', account: 2)]),
        ]);

        $this->assertSame(['pay_later:valu'], array_keys($shown));
        $plans = array_merge(...array_column($shown['pay_later:valu'], 'plans'));
        $this->assertSame([['one', 1, '2400'], ['two', 2, '2520']], array_map(static fn (ProviderPlan $plan): array => [$plan->gateway, $plan->accountId, $plan->total], $plans));
    }

    #[Test]
    public function without_any_figure_there_is_the_name_once_from_the_first_account(): void
    {
        $shown = app(PlansOfAWay::class)->eachOnce([
            new WayShown(gateway: 'kashier', accountId: 3, way: $this->valu()),
            new WayShown(gateway: 'fawrypay', accountId: 2, way: $this->valu()),
            new WayShown(gateway: 'fawrypay', accountId: 2, way: new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'forsa')),
        ]);

        $this->assertSame(['pay_later:valu' => ['kashier'], 'pay_later:forsa' => ['fawrypay']], array_map(static fn (array $ones): array => array_column($ones, 'gateway'), $shown));
    }

    #[Test]
    public function a_plan_that_has_ended_or_is_in_another_currency_is_not_shown(): void
    {
        $ended = $this->plan(until: now()->subMinute()->toDateTimeImmutable());
        $open = $this->plan(until: now()->addMinute()->toDateTimeImmutable());

        $this->assertSame([$open], $this->asked([$ended, $open])->plans);
        $this->assertNull($this->asked([$ended]), 'The gateway says nothing else of this company, so nothing is shown.');
        $this->assertNull($this->asked([$open], currency: 'SAR'));
    }

    #[Test]
    public function the_banks_of_paymob_are_drawn_by_its_widget_at_the_number_of_the_account(): void
    {
        $banks = new ChosenWay(kind: PaymentMethodKind::BANK_INSTALMENTS);
        $account = fn (array $more = [], string $region = 'egypt'): AccountInUse => new AccountInUse(
            id: 5, gateway: 'paymob_accept', environment: 'test', region: $region, externalMerchant: null,
            credentials: [...['public_key' => 'egy_pk_test_1', 'secret_key' => 'the-secret', 'integration_id_bank_instalments' => '5661185'], ...$more],
        );
        $widget = app(PlansOfAWay::class)->under($this->price($account(), amount: '1250.50'), $banks)->widget;

        $this->assertInstanceOf(ProviderWidget::class, $widget);
        $this->assertSame([5661185, 125050, false], [$widget->inputs['integrationId'], $widget->inputs['amount'], $widget->inputs['customerCanSelect']]);
        $this->assertSame(['elementId', true, true], [$widget->placeInput, $widget->placeIsAnId, $widget->isModule]);
        $this->assertStringStartsWith('sha384-', $widget->integrity);
        $this->assertStringNotContainsString('the-secret', json_encode($widget));

        $this->assertNull(app(PlansOfAWay::class)->under($this->price($account(['integration_id_bank_instalments' => ''])), $banks), 'It would take the newest number by itself.');
        $this->assertNull(app(PlansOfAWay::class)->under($this->price($account(region: 'uae')), $banks));
        $this->assertNull(app(PlansOfAWay::class)->under($this->price($account(), amount: '1250.505'), $banks));
        $this->assertNull(app(PlansOfAWay::class)->under($this->price($account()), new ChosenWay(kind: PaymentMethodKind::BANK_INSTALMENTS, programme: 'nbe')), 'The widget shows all banks.');
    }

    #[Test]
    public function tabby_alone_demands_its_line_and_for_the_product_and_the_cart(): void
    {
        $demanding = array_filter(app(PlanSources::class)->all(), static fn (object $source): bool => $source instanceof DemandsItsWidget);

        $this->assertSame(['tabby'], array_keys($demanding));
        $demand = $demanding['tabby']->demandedIn('SA');
        $this->assertSame([true, true], [$demand->isFor(PriceShown::PRODUCT), $demand->isFor(PriceShown::CART)]);
        $this->assertStringStartsWith('https://docs.tabby.ai/', $demand->source);
    }

    /** @param list<ProviderPlan> $plans */
    private function asked(array $plans, string $currency = 'EGP'): ?WayShown
    {
        $source = new class($plans) implements GivesPlansOfAWay {
            /** @param list<ProviderPlan> $plans */
            public function __construct(private readonly array $plans)
            {
            }

            public function gateway(): string
            {
                return 'one';
            }

            public function asksTheProvider(): bool
            {
                return false;
            }

            public function ofWay(PriceShown $price, ChosenWay $way): array
            {
                return $this->plans;
            }
        };
        $account = new AccountInUse(id: 1, gateway: 'one', environment: 'test', region: null, externalMerchant: null, credentials: []);

        return (new PlansOfAWay([$source], app(ProgrammeRegister::class)))->under($this->price($account, currency: $currency), $this->valu());
    }

    private function price(AccountInUse $account, string $amount = self::PRICE, string $currency = 'EGP'): PriceShown
    {
        return new PriceShown(account: $account, market: 'EG', orderCountry: 'EG', currency: $currency, amount: $amount, language: 'ar');
    }

    private function valu(?string $number = null): ChosenWay
    {
        return new ChosenWay(kind: PaymentMethodKind::PAY_LATER, programme: 'valu', plan: $number);
    }

    /** @param list<string> $later */
    private function plan(
        string $first = '600',
        array $later = ['600', '600', '600'],
        string $total = '2400',
        ?string $fees = null,
        string $gateway = 'one',
        int $account = 1,
        string $number = '12',
        ?ChosenWay $way = null,
        ?DateTimeImmutable $until = null,
    ): ProviderPlan {
        return new ProviderPlan(
            gateway: $gateway,
            product: 'valu',
            currency: 'EGP',
            first: new PlanPayment(amount: $first),
            later: array_map(static fn (string $amount): PlanPayment => new PlanPayment(amount: $amount), $later),
            total: $total,
            fees: $fees,
            validUntil: $until,
            way: $way ?? $this->valu(number: $number),
            every: new PlanRhythm(unit: PlanUnit::MONTH),
            decides: LenderDecides::WHILE_PAYING,
            accountId: $account,
            rules: 'v1',
        );
    }
}
