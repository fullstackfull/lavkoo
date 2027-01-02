<?php

namespace Tests\Feature\PaymentEngine\Panel;

use App\Enums\Payments\PaymentMethodKind;
use App\Http\Middleware\EnsureAdminStepUp;
use App\Http\Middleware\EnsureSecondApprover;
use App\Models\PaymentAccountWay;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentWayPlace;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Panel\PaymentPanelPermissionService as May;
use App\Services\Payments\Panel\SettingsDesk;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\OpensThePaymentPagesOnTheEngine;
use Tests\TestCase;

/** A way, a bank, a company that lends and a plan, each with its switches, its two orders and its words in the preview and the difference. */
class ABankInsideAGatewayIsSwitchedAloneTest extends TestCase
{
    use OpensThePaymentPagesOnTheEngine;

    private const GATEWAYS = '/admin/payments/gateways';

    private const ALSO_SWITCHES = 33;

    /** @var array<string, PaymentGatewayAccount> */
    private array $held = [];

    protected function setUp(): void
    {
        parent::setUp();
        $methods = [PaymentMethodKind::CARD, PaymentMethodKind::BANK_INSTALMENTS, PaymentMethodKind::PAY_LATER];
        $this->openTheShopOnTheEngine(known: array_map(
            static fn (string $gateway): FakeConnector => new FakeConnector(['key' => $gateway, 'methods' => $gateway === 'code_pay' ? [PaymentMethodKind::CARD, PaymentMethodKind::PAY_CODE] : $methods]),
            ['first_pay', 'second_pay', 'code_pay'],
        ));
        $this->signInAsStaff(adminId: self::LAYLA);
        foreach (['first_pay', 'second_pay'] as $gateway) {
            $this->held[$gateway] = $this->aMerchant(company: $this->companyOf('AE'), gateway: $gateway);
        }
        foreach (['first_pay', 'second_pay'] as $gateway) {
            $this->keep("/$gateway/markets", [$this->held[$gateway]->id => ['', 'AE']]);
        }
        $this->publish();
    }

    public function test_the_first_line_closes_nothing_that_was_open_and_opens_nothing_new(): void
    {
        $this->assertSame(['first_pay', 'second_pay'], $this->names());
        $this->get(self::GATEWAYS . '/first_pay?section=ways')->assertOk()->assertSee(translate('this_account_is_not_divided_it_opens_the_ways_of_the_tab_before_this_one'));

        $this->add('first_pay', 'pay_later', 'valu');
        $this->assertSame(0, PaymentAccountWay::query()->count(), 'a draft is not in force');
        $this->publish();

        $this->assertSame(['bank_instalments' => true, 'card' => true, 'pay_later:valu' => false], $this->pays('first_pay'));
        $this->assertEqualsCanonicalizing(['card', 'bank_instalments', 'second_pay'], $this->names());
        $this->assertSame([], $this->pays('second_pay'));
    }

    public function test_one_bank_is_closed_while_the_others_stay_and_the_three_switches_are_their_own(): void
    {
        $this->add('first_pay', 'bank_instalments', 'bank_x');
        $this->add('first_pay', 'pay_later', 'valu');
        $this->switches('first_pay', ['pay_later|valu|' => ['pays' => '1', 'shows' => '0', 'refunds' => '0', 'min' => '500.00', 'max' => '', 'integration' => '77']]);
        $this->publish();

        $row = PaymentAccountWay::query()->where('programme', 'valu')->sole();
        $this->assertSame([true, false, false, '500.000', null, '77'], [$row->pays, $row->shows, $row->refunds, $row->min_amount, $row->max_amount, $row->integration]);
        $this->assertSame(['bank_instalments' => true, 'bank_instalments:bank_x' => false, 'card' => true, 'pay_later:valu' => true], $this->pays('first_pay'));
        $this->assertContains('pay_later:valu', $this->names(amount: '600'));
        $this->assertNotContains('pay_later:valu', $this->names(amount: '499'));

        $preview = $this->get(self::GATEWAYS . '/preview?market=AE&amount=499')->assertOk()->getContent();
        $this->assertStringContainsString(translate('payment_programme_valu'), $preview);
        $this->assertStringContainsString(translate('why_left_out_amount_below'), $preview);
        $this->assertStringContainsString(translate('not_shown_on_the_product_and_in_the_basket'), $this->get(self::GATEWAYS . '/preview?market=AE&amount=600')->getContent());
    }

    public function test_where_the_customer_finds_a_company_and_who_carries_it_are_two_numbers(): void
    {
        foreach (['first_pay', 'second_pay'] as $gateway) {
            $this->add($gateway, 'pay_later', 'valu');
            $this->switches($gateway, ['pay_later|valu|' => ['pays' => '1', 'shows' => '1', 'refunds' => '1']]);
        }
        $page = $this->get(self::GATEWAYS . '/places?market=AE')->assertOk()->getContent();
        $this->assertSame(1, substr_count($page, 'value="pay_later|valu"'), 'one company is there once');
        $this->assertSame(2, substr_count($page, '|pay_later|valu|"'), 'with both accounts beneath it');

        $this->send('/places', ['market' => 'AE', 'ways' => [['of' => 'pay_later|valu', 'position' => '1'], ['of' => 'card|', 'position' => '2']], 'carriers' => [
            ['of' => $this->key('first_pay') . '|pay_later|valu|', 'priority' => '20'],
            ['of' => $this->key('second_pay') . '|pay_later|valu|', 'priority' => '10'],
        ]]);
        $this->publish();

        $offers = $this->app->make(ListsWaysToPay::class)->list($this->question())->offers;
        $this->assertSame(['pay_later:valu', 'second_pay'], [$offers[0]->name(), $offers[0]->gateway]);
        $this->assertSame(['card', 'pay_later'], PaymentWayPlace::query()->where('market', 'AE')->orderBy('kind')->pluck('kind')->all());
    }

    public function test_a_publishing_that_speaks_of_something_else_keeps_the_lines_and_going_back_takes_them_away(): void
    {
        $this->add('first_pay', 'pay_later', 'valu');
        $this->publish();
        $this->keep('/first_pay/currencies', [$this->key('first_pay') => ['on' => '1', 'min' => '', 'max' => '900', 'from' => '', 'until' => '', 'priority' => '10', 'countries' => '', 'products' => '', 'closed' => ['']]]);
        $this->publish();
        $this->assertCount(3, $this->pays('first_pay'));

        $this->assertStringContainsString(translate('payment_programme_valu'), $this->get(self::GATEWAYS . '/history/2')->assertOk()->getContent());
        $this->send('/history/1/back');
        $this->publish();
        $this->assertSame([], $this->pays('first_pay'));
    }

    public function test_an_account_that_leaves_a_shop_takes_its_lines_with_it(): void
    {
        $this->add('first_pay', 'pay_later', 'valu');
        $this->publish();
        $this->keep('/first_pay/markets', [$this->held['first_pay']->id => ['']]);
        $this->publish();

        $this->assertSame([], $this->pays('first_pay'));
        $this->assertSame(['second_pay'], $this->names());
    }

    public function test_who_only_switches_may_switch_a_company_and_neither_add_one_nor_change_its_limits(): void
    {
        $this->add('first_pay', 'pay_later', 'valu');
        $this->publish();
        $this->insertStaffEmployee(id: self::ALSO_SWITCHES, modules: array_values(array_diff(array_keys(May::all()), [May::APPROVE_LINKS])));
        $this->signInAsStaff(adminId: self::ALSO_SWITCHES);

        $this->add('first_pay', 'pay_later', 'forsa');
        $this->switches('first_pay', ['pay_later|valu|' => ['pays' => '1', 'max' => '10']]);
        $this->assertFalse($this->app->make(SettingsDesk::class)->draft()->isBegun);

        $this->switches('first_pay', ['pay_later|valu|' => ['pays' => '1']]);
        $this->publish();
        $this->assertTrue($this->pays('first_pay')['pay_later:valu']);
    }

    public function test_a_company_is_named_rightly_and_a_lender_is_never_opened_without_a_name(): void
    {
        $form = ['of' => $this->key('first_pay'), 'kind' => 'pay_later'];
        $this->post(self::GATEWAYS . '/first_pay/another-way', ['rows' => $form])->assertSessionHasErrors('rows.programme');
        $this->post(self::GATEWAYS . '/first_pay/another-way', ['rows' => $form + ['programme' => 'Val U']])->assertSessionHasErrors('rows.programme');
        $this->post(self::GATEWAYS . '/first_pay/another-way', ['rows' => ['kind' => 'instapay'] + $form])->assertSessionHasErrors('rows.kind');

        $this->add('first_pay', 'pay_later', 'valu', plan: 'P|12.5');
        $this->publish();
        $this->assertSame(['', 'P|12.5'], PaymentAccountWay::query()->where('programme', 'valu')->orderBy('plan')->pluck('plan')->all());
    }

    public function test_an_account_whose_lines_are_all_off_leaves_the_customer_without_a_way_and_the_page_asks_first(): void
    {
        $this->keep('/second_pay/accounts', [$this->held['second_pay']->id => '0']);
        $this->add('first_pay', 'pay_later', 'valu');
        $this->switches('first_pay', ['card||' => ['pays' => '0'], 'bank_instalments||' => ['pays' => '0']]);
        $draft = $this->app->make(SettingsDesk::class)->draft();

        $this->assertNotSame([], $this->app->make(SettingsDesk::class)->takesTheLastWayFrom(before: $draft->inForce->content, after: $draft->content));
    }

    public function test_the_hours_goods_are_kept_for_a_code_outlive_another_change_and_stand_only_on_a_code(): void
    {
        $this->held['code_pay'] = $this->aMerchant(company: $this->companyOf('AE'), gateway: 'code_pay');
        $this->keep('/code_pay/markets', [$this->held['code_pay']->id => ['', 'AE']]);
        $this->publish();
        $this->add('code_pay', 'pay_code', '');
        $this->assertSame(1, substr_count($this->get(self::GATEWAYS . '/code_pay?section=ways')->assertOk()->getContent(), '[hold_hours]'));
        $this->switches('code_pay', ['pay_code||' => ['pays' => '1', 'hold_hours' => '24']]);
        $this->publish();
        $hours = static fn (): mixed => PaymentAccountWay::query()->where('kind', 'pay_code')->sole()->hold_hours;
        $this->assertSame(24, $hours());

        $this->switches('code_pay', ['pay_code||' => ['shows' => '1']]);
        $this->publish();
        $this->assertSame(24, $hours());

        $this->withoutMiddleware([EnsureAdminStepUp::class, EnsureSecondApprover::class])
            ->post(self::GATEWAYS . '/code_pay/ways', ['rows' => [['of' => $this->key('code_pay') . '|pay_code||', 'hold_hours' => '721']]])->assertSessionHasErrors('rows.0.hold_hours');
    }

    private function add(string $gateway, string $kind, string $programme, ?string $plan = null): void
    {
        $this->keep("/$gateway/another-way", ['of' => $this->key($gateway), 'kind' => $kind, 'programme' => $programme, 'plan' => $plan]);
    }

    /** @param array<string, array<string, string>> $rows by kind, programme and plan */
    private function switches(string $gateway, array $rows): void
    {
        $this->keep("/$gateway/ways", array_map(fn (string $of, array $row): array => ['of' => $this->key($gateway) . "|$of"] + $row, array_keys($rows), $rows));
    }

    private function key(string $gateway): string
    {
        return implode('|', [$this->held[$gateway]->id, 'AE', $this->companyOf('AE')->id, 'AED']);
    }

    /** @return array<string, bool> */
    private function pays(string $gateway): array
    {
        return PaymentAccountWay::query()->where('account_id', $this->held[$gateway]->id)->orderBy('kind')->orderBy('programme')->get()
            ->mapWithKeys(static fn (PaymentAccountWay $way): array => [rtrim("$way->kind:$way->programme", ':') => $way->pays])->all();
    }

    /** @return list<string> as a customer is offered them */
    private function names(string $amount = '100'): array
    {
        return array_map(static fn ($offer): string => $offer->name(), $this->app->make(ListsWaysToPay::class)->list($this->question(amount: $amount))->offers);
    }

    private function question(string $amount = '100'): PaymentContext
    {
        return $this->aContext(market: 'AE', company: $this->companyOf('AE')->id, currency: 'AED', amount: $amount);
    }

    private function publish(): void
    {
        $this->send('/draft/publish', ['seen' => $this->app->make(SettingsDesk::class)->draft()->fingerprint(), 'even_without_a_way' => '1']);
        // Each request of a browser has a desk of its own, and the version it found in force with it.
        array_map(static fn (RoutingRoute $route) => $route->flushController(), Route::getRoutes()->getRoutes());
    }

    private function keep(string $address, array $rows): void
    {
        $this->send($address, ['rows' => $rows]);
    }

    private function send(string $address, array $form = []): void
    {
        $this->withoutMiddleware([EnsureAdminStepUp::class, EnsureSecondApprover::class])->post(self::GATEWAYS . $address, $form)->assertSessionHasNoErrors()->assertRedirect();
    }
}
