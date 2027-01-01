<?php

namespace Tests\Feature\PaymentEngine\Panel;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Http\Middleware\EnsureAdminStepUp;
use App\Http\Middleware\EnsureSecondApprover;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentCollectionMandate;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettingsVersion;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Panel\PaymentPanelPermissionService;
use App\Services\Payments\Panel\SettingsDesk;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\Support\BuildsPaymentRequestsTable;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\OpensThePaymentPagesOnTheEngine;
use Tests\TestCase;

/** From a new account to a customer's list, by the forms of the pages and nothing else. */
class ThePagesRunOnTheEngineTest extends TestCase
{
    use BuildsPaymentRequestsTable;
    use OpensThePaymentPagesOnTheEngine;

    private const GATEWAYS = '/admin/payments/gateways';

    /** Has a page of its own that started payments before there was an engine. */
    private const RAN_BEFORE = 'tap';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOnTheEngine(known: [new FakeConnector()]);
        $this->signInAsStaff(adminId: self::LAYLA);
    }

    public function test_from_a_new_account_to_the_list_of_a_customer_by_the_forms_alone(): void
    {
        $this->send('/accounts', ['gateway' => FakeConnector::KEY, 'label' => 'Gulf', 'market' => 'AE', 'environment' => 'test', 'external_merchant' => 'M-1', 'keys' => [FakeConnector::SECRET => 'a-made-up-key']]);
        $account = PaymentGatewayAccount::query()->sole();
        $this->assertSame(['M-1', null, false], [$account->external_merchant, $account->verified_at, (bool) $account->status]);
        $this->send("/accounts/$account->id/confirm");
        $this->send('/' . FakeConnector::KEY . '/accounts', ['rows' => [$account->id => '1']]);
        $this->send('/' . FakeConnector::KEY . '/markets', ['rows' => [$account->id => ['', 'AE', 'KW']]]);
        $this->assertSame(0, PaymentSettingsVersion::query()->count(), 'a draft is not in force');

        $this->send('/draft/publish', ['seen' => $this->app->make(SettingsDesk::class)->draft()->fingerprint(), 'even_without_a_way' => '1']);

        $this->assertSame([FakeConnector::KEY], $this->offeredIn(market: 'AE', currency: 'AED'));
        $this->assertSame([], $this->offeredIn(market: 'KW', currency: 'KWD'), 'another company sells there and no paper lets this account collect for it');

        $this->send("/accounts/$account->id/paper", ['market' => 'KW', 'document' => 'AG-7', 'provider_said' => 'mail 12', 'from' => now()->toDateString()]);
        $paper = PaymentCollectionMandate::query()->sole();
        $this->insertStaffEmployee(id: 32, modules: array_keys(PaymentPanelPermissionService::all()));
        $this->send("/papers/$paper->id/approve");
        $this->assertNull($paper->refresh()->approved_at, 'nobody approves their own paper while somebody else may');

        $this->signInAsStaff(adminId: self::NOUR);
        $this->post(self::GATEWAYS . "/papers/$paper->id/approve")->assertForbidden();

        $this->signInAsStaff(adminId: 32);
        $this->send("/papers/$paper->id/approve");
        $this->assertSame([FakeConnector::KEY], $this->offeredIn(market: 'KW', currency: 'KWD'));

        $this->send("/papers/$paper->id/revoke");
        $this->assertSame([], $this->offeredIn(market: 'KW', currency: 'KWD'));
        $this->assertSame(
            ['payments.collection_paper_written', 'payments.collection_paper_approved', 'payments.collection_paper_taken_back'],
            DB::table('audit_logs')->where('action', 'like', 'payments.collection%')->orderBy('id')->pluck('action')->all(),
        );
    }

    public function test_the_only_one_who_may_approve_a_paper_approves_their_own_and_the_audit_says_so(): void
    {
        $account = $this->aMerchant(company: $this->companyOf('AE'));
        $this->anAssignment(account: $account, market: 'KW', company: $this->companyOf('KW'), currency: 'KWD');
        $this->insertStaffEmployee(id: 32, modules: array_keys(PaymentPanelPermissionService::all()));
        $this->send("/accounts/$account->id/paper", ['market' => 'KW', 'document' => 'AG-7', 'provider_said' => 'mail 12', 'from' => now()->toDateString()]);
        $paper = PaymentCollectionMandate::query()->sole();
        $button = 'action="' . route('admin.payments.gateways.papers.approve', ['paper' => $paper->id]) . '"';
        $page = fn (): string => $this->get(self::GATEWAYS . '/' . FakeConnector::KEY . '?section=markets')->assertOk()->getContent();
        $this->assertStringContainsString(translate('another_person_approves_what_you_wrote'), $page());

        DB::table('admins')->whereIn('id', [1, self::NOUR, 32])->update(['status' => 0]);
        $this->assertStringContainsString($button, $page());
        $this->send("/papers/$paper->id/approve");

        $this->assertSame(self::LAYLA, (int) $paper->refresh()->approved_by);
        $this->assertStringContainsString('approved_alone', (string) json_encode(DB::table('audit_logs')->where('action', 'payments.collection_paper_approved')->sole()));
    }

    public function test_a_gateway_is_moved_in_one_market_after_it_was_shown_and_taken_back(): void
    {
        $this->connectors(new GatewayDescription(
            key: self::PAYMOB, words: 'paymob', standing: GatewayStanding::ADDON, capabilities: [PaymentCapability::START, PaymentCapability::SEVERAL_ACCOUNTS], methods: [PaymentMethodKind::CARD],
            fields: array_map(static fn (string $name): CredentialField => new CredentialField(name: $name, words: $name), ['hmac', 'secret_key', 'public_key', 'integration_id']),
        ));
        $this->thePlatformPaymobRow();
        $currency = DB::table('currencies')->insertGetId(['code' => 'AED', 'name' => 'AED', 'symbol' => 'AED', 'exchange_rate' => 1.02, 'status' => 1]);
        foreach (['digital_payment' => json_encode(['status' => 1]), 'currency_model' => 'single_currency', 'system_default_currency' => (string) $currency] as $type => $value) {
            $this->setting(type: $type, value: $value);
        }
        Cache::flush();
        $page = self::GATEWAYS . '/' . self::PAYMOB . '/move?market=AE';
        $company = $this->companyOf('AE')->id;

        $shown = $this->get($page)->assertOk()->getContent();
        $this->assertStringNotContainsString('platform-secret-key', $shown);
        $this->assertStringNotContainsString('action="' . route('admin.payments.gateways.move.do', ['gateway' => self::PAYMOB]) . '"', $shown, 'whose account it is has to be said first');
        $this->assertStringContainsString('action="' . route('admin.payments.gateways.move.do', ['gateway' => self::PAYMOB]) . '"', $this->get("$page&owner=$company")->assertOk()->getContent());

        $router = $this->app->make(RoutesPayments::class);
        $this->send('/' . self::PAYMOB . '/move', ['market' => 'AE', 'owner' => $company]);
        $this->assertSame([true, false], [$router->governs(self::PAYMOB, 'AE'), $router->governs(self::PAYMOB, 'SA')]);
        $this->assertStringContainsString('action="' . route('admin.payments.gateways.move.back', ['gateway' => self::PAYMOB]) . '"', $this->get($page)->getContent());

        $this->send('/' . self::PAYMOB . '/move/back', ['market' => 'AE']);
        $this->assertFalse($router->governs(self::PAYMOB, 'AE'));
        $this->assertSame(['payments.gateway_moved', 'payments.gateway_taken_back'], DB::table('audit_logs')->where('action', 'like', 'payments.gateway%')->orderBy('id')->pluck('action')->all());

        $this->signInAsStaff(adminId: self::NOUR);
        $this->post(self::GATEWAYS . '/' . self::PAYMOB . '/move', ['market' => 'AE'])->assertNotFound();
        $this->assertFalse($router->governs(self::PAYMOB, 'AE'));
    }

    public function test_what_was_tied_to_a_gateway_that_still_runs_the_old_way_is_said_to_wait(): void
    {
        $this->connectors(new FakeConnector(['key' => self::RAN_BEFORE]));
        $account = $this->aMerchant(company: $this->companyOf('AE'), gateway: self::RAN_BEFORE);
        $this->anAssignment(account: $account, market: 'AE', company: $this->companyOf('AE'), currency: 'AED');
        $this->isOffered(market: 'AE', gateway: self::RAN_BEFORE);
        $link = route('admin.payments.gateways.move', ['gateway' => self::RAN_BEFORE, 'market' => 'AE']);
        $links = e($link) . '">' . translate('look_at_moving_it');

        $this->assertStringContainsString($links, $this->get(self::GATEWAYS . '/preview?market=AE')->assertOk()->getContent());
        $this->assertSame('old_settings', $this->app->make(GatewayOverview::class)->rows(content: $this->app->make(SettingsDesk::class)->inForce()->content)[0]->state);

        $this->isGoverned(gateway: self::RAN_BEFORE, market: 'AE');

        $this->assertStringNotContainsString($links, $this->get(self::GATEWAYS . '/preview?market=AE')->getContent());
        $this->assertSame('running', $this->app->make(GatewayOverview::class)->rows(content: $this->app->make(SettingsDesk::class)->inForce()->content)[0]->state);
    }

    public function test_an_account_says_that_nothing_answers_notifications_yet(): void
    {
        $this->aMerchant(company: $this->companyOf('AE'));
        $without = new RouteCollection();
        collect(Route::getRoutes()->getRoutes())->reject(static fn (RoutingRoute $one): bool => $one->getName() === NotificationAddress::ROUTE)->each($without->add(...));
        Route::setRoutes($without);

        $this->assertStringContainsString(translate('this_account_has_no_address_for_notifications_yet'), $this->get(self::GATEWAYS . '/' . FakeConnector::KEY . '?section=accounts')->assertOk()->getContent());
    }

    public function test_the_address_for_notifications_is_shown_with_what_the_gateway_says_of_it(): void
    {
        $this->connectors(new FakeConnector(['key' => 'ziina']));
        $account = $this->aMerchant(company: $this->companyOf('AE'), gateway: 'ziina');
        Route::post('pay/notify/{gateway}/{account}', static fn () => null)->name(NotificationAddress::ROUTE);
        Route::getRoutes()->refreshNameLookups();
        $shown = $this->get(self::GATEWAYS . '/ziina?section=accounts')->assertOk()->getContent();

        $this->assertStringContainsString('data-k-copy="' . route(NotificationAddress::ROUTE, ['gateway' => 'ziina', 'account' => $account->webhook_path_token]), $shown);
        $this->assertStringContainsString(translate('ziina_keeps_one_notification_address_for_an_account'), $shown);
        $this->assertStringNotContainsString(translate('this_account_has_no_address_for_notifications_yet'), $shown);
    }

    public function test_a_payment_without_an_answer_is_ended_by_who_may_and_in_their_own_market_only(): void
    {
        $this->createPaymentRequestsTable(fresh: true);
        $account = $this->aMerchant(company: $this->companyOf('AE'));
        $attempts = [];
        foreach (['AE' => ['AED', 40], 'KW' => ['KWD', 40], 'SA' => ['SAR', 5]] as $market => [$currency, $minutes]) {
            $attempts[$market] = $this->anUnansweredAttempt(account: $account, market: $market, currency: $currency, minutesAgo: $minutes);
        }
        $end = static fn (string $market): string => '/unanswered/' . $attempts[$market]->id . '/end';
        $button = static fn (string $market): string => 'action="' . route('admin.payments.gateways.unanswered.end', ['attempt' => $attempts[$market]->id]) . '"';

        $shown = $this->get(self::GATEWAYS . '/unanswered')->assertOk()->getContent();
        $this->assertStringContainsString($button('AE'), $shown);
        $this->assertStringNotContainsString($button('SA'), $shown, 'the customer may still be paying');
        $this->assertStringContainsString(translate('wait_half_an_hour_before_you_end_this_payment_the_customer_may_be_paying'), $shown);

        $this->withoutMiddleware(EnsureAdminStepUp::class)->post(self::GATEWAYS . $end('AE'), ['because' => ''])->assertSessionHasErrors('because');
        $this->send($end('SA'), ['because' => 'Too early']);
        $this->assertSame([PaymentState::UNKNOWN, PaymentState::UNKNOWN], [$attempts['AE']->refresh()->state, $attempts['SA']->refresh()->state]);

        $this->send($end('AE'), ['because' => 'Nothing of it on their page']);
        $this->assertSame([PaymentState::CANCELLED, self::LAYLA, 'Nothing of it on their page'], [$attempts['AE']->refresh()->state, $attempts['AE']->ended_by, $attempts['AE']->ended_because]);
        $this->assertSame('AE', DB::table('audit_logs')->where('action', 'payments.attempt_ended_by_hand')->sole()->storefront_country);

        $answered = $this->anUnansweredAttempt(account: $account, market: 'AE', currency: 'AED', minutesAgo: 40, basket: 'another', number: null);
        $this->send("/unanswered/$answered->id/end", ['because' => 'I looked']);
        $this->assertSame([PaymentState::FAILED, null], [$answered->refresh()->state, $answered->ended_by], 'what the gateway says now is what counts');
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'payments.attempt_ended_by_hand')->count());

        $this->insertStaffEmployee(id: 33, modules: [PaymentPanelPermissionService::END_ATTEMPTS]);
        $this->giveCountries(adminId: 33, countries: ['SA']);
        $this->signInAsStaff(adminId: 33);
        $this->assertStringNotContainsString($attempts['KW']->payment_request_id, $this->get(self::GATEWAYS . '/unanswered')->assertOk()->getContent());
        $this->post(self::GATEWAYS . $end('KW'), ['because' => 'Mine?'])->assertNotFound();

        $this->insertStaffEmployee(id: 34, modules: [PaymentPanelPermissionService::REFUND]);
        $this->signInAsStaff(adminId: 34);
        $this->post(self::GATEWAYS . $end('KW'), ['because' => 'May I?'])->assertRedirect(route('admin.dashboard.index'));
        $this->assertSame(PaymentState::UNKNOWN, $attempts['KW']->refresh()->state);
    }

    public function test_a_number_the_customer_still_holds_is_let_go_of_only_by_who_was_told_that_it_can_still_be_paid(): void
    {
        $this->createPaymentRequestsTable(fresh: true);
        $account = $this->aMerchant(company: $this->companyOf('AE'));
        $held = ['state' => PaymentState::WAITING, 'shown' => ['as' => ShownToPay::CODE, 'text' => '770011'], 'shown_until' => now()->addDay()];
        $attempt = $this->anUnansweredAttempt(account: $account, market: 'AE', currency: 'AED', minutesAgo: 40, way: PaymentMethodKind::PAY_CODE);
        $attempt->update($held);
        $over = $this->anUnansweredAttempt(account: $account, market: 'AE', currency: 'AED', minutesAgo: 40, basket: 'over', number: 'another');
        $over->update(['shown_until' => now()->subHour()] + $held);

        $this->get(self::GATEWAYS . '/unanswered')->assertOk()->assertDontSee($attempt->payment_request_id);
        $shown = $this->get(self::GATEWAYS . '/unanswered?held=1')->assertOk()->assertSee($attempt->payment_request_id)->assertDontSee($over->payment_request_id)->getContent();
        $this->assertStringContainsString(translate('nobody_can_take_this_number_back_so_the_customer_may_pay_twice'), $shown);
        $this->assertStringContainsString('name="knowing_it_is_open" value="1"', $shown);

        $this->send("/unanswered/$attempt->id/end", ['because' => 'They asked for a card']);
        $this->assertSame(PaymentState::WAITING, $attempt->refresh()->state);
        $this->assertSame($attempt->id, session('still_open'));
        $this->assertSame(0, DB::table('audit_logs')->where('action', 'payments.attempt_ended_by_hand')->count());

        $this->send("/unanswered/$attempt->id/end", ['because' => 'They asked for a card', 'knowing_it_is_open' => '1']);
        $this->assertSame([PaymentState::CANCELLED, self::LAYLA], [$attempt->refresh()->state, $attempt->ended_by]);
        $this->assertStringContainsString('"knowing_it_is_open":true', (string) DB::table('audit_logs')->where('action', 'payments.attempt_ended_by_hand')->value('after'));
    }

    public function test_a_refund_no_gateway_finishes_is_closed_by_who_may_give_back_and_in_their_own_market_only(): void
    {
        $this->createPaymentRequestsTable(fresh: true);
        $account = $this->aMerchant(company: $this->companyOf('AE'));
        $refunds = [];
        foreach (['AE' => ['AED', RefundState::CLAIMED], 'SA' => ['SAR', RefundState::UNKNOWN], 'KW' => ['KWD', RefundState::CLAIMED]] as $market => [$currency, $state]) {
            $attempt = $this->anUnansweredAttempt(account: $account, market: $market, currency: $currency, minutesAgo: 40);
            $attempt->update(['state' => PaymentState::COLLECTED]);
            $refunds[$market] = PaymentAttemptRefund::query()->create(['attempt_id' => $attempt->id, 'asked_as' => "part-$market", 'amount' => '30', 'currency' => $currency, 'state' => $state]);
        }
        $close = static fn (string $market): string => '/refunds/' . $refunds[$market]->id . '/close';
        $done = ['was_given_back' => '1', 'evidence' => 'Transfer 7781'];

        $shown = $this->get(self::GATEWAYS . '/refunds')->assertOk()->getContent();
        $this->assertStringContainsString(translate('the_gateway_cannot_give_this_back'), $shown);
        $this->assertStringContainsString(translate('the_gateway_never_said_whether_it_gave_this_back'), $shown);
        $this->withoutMiddleware(EnsureAdminStepUp::class)->post(self::GATEWAYS . $close('AE'), [])->assertSessionHasErrors(['was_given_back', 'evidence']);
        $this->assertSame(RefundState::CLAIMED, $refunds['AE']->refresh()->state);

        $this->send($close('AE'), $done);
        $this->assertSame([RefundState::BY_HAND, self::LAYLA, 'Transfer 7781'], [$refunds['AE']->refresh()->state, (int) $refunds['AE']->confirmed_by, $refunds['AE']->evidence]);
        $this->send($close('SA'), ['was_given_back' => '0', 'evidence' => 'Not on their page']);
        $this->assertSame(RefundState::REFUSED, $refunds['SA']->refresh()->state);
        $this->send($close('AE'), ['was_given_back' => '0', 'evidence' => 'Once more']);
        $this->assertSame(RefundState::BY_HAND, $refunds['AE']->refresh()->state, 'what is closed stays closed');
        $this->assertSame(['AE', 'SA'], DB::table('audit_logs')->where('action', 'payments.refund_closed_by_hand')->orderBy('storefront_country')->pluck('storefront_country')->all());

        $this->insertStaffEmployee(id: 33, modules: [PaymentPanelPermissionService::REFUND]);
        $this->giveCountries(adminId: 33, countries: ['SA']);
        $this->signInAsStaff(adminId: 33);
        $this->assertStringNotContainsString($refunds['KW']->id, $this->get(self::GATEWAYS . '/refunds')->assertOk()->getContent());
        $this->post(self::GATEWAYS . $close('KW'), $done)->assertNotFound();

        $this->insertStaffEmployee(id: 34, modules: [PaymentPanelPermissionService::END_ATTEMPTS]);
        $this->signInAsStaff(adminId: 34);
        $this->post(self::GATEWAYS . $close('KW'), $done)->assertRedirect(route('admin.dashboard.index'));
        $this->assertSame(RefundState::CLAIMED, $refunds['KW']->refresh()->state);
    }

    public function test_every_section_opens_on_the_engine(): void
    {
        $account = $this->aMerchant(company: $this->companyOf('AE'));
        foreach (['AE' => 'AED', 'KW' => 'KWD'] as $market => $currency) {
            $this->anAssignment(account: $account, market: $market, company: $this->companyOf($market), currency: $currency);
            $this->isOffered(market: $market);
        }
        foreach (['', '/places', '/preview?market=AE', '/copy', '/history', '/draft', '/unanswered', '/refunds', ...array_map(static fn (string $one): string => '/' . FakeConnector::KEY . "?section=$one", ['running', 'accounts', 'markets', 'currencies', 'channels', 'order', 'accounting', 'review'])] as $address) {
            $this->assertStringNotContainsString('a-made-up-key', $this->get(self::GATEWAYS . $address)->assertOk()->getContent(), $address);
        }
    }

    /** @param array<string, mixed> $form */
    private function send(string $address, array $form = []): void
    {
        $this->withoutMiddleware([EnsureAdminStepUp::class, EnsureSecondApprover::class])->post(self::GATEWAYS . $address, $form)->assertSessionHasNoErrors()->assertRedirect();
    }

    /** @param string|null $number the fake gateway says nothing of a number it does not know, and of none at all that nothing was paid */
    private function anUnansweredAttempt(PaymentGatewayAccount $account, string $market, string $currency, int $minutesAgo, string $basket = 'basket', ?string $number = 'no-answer', ?PaymentMethodKind $way = null): PaymentAttempt
    {
        $payment = $this->aPaymentFor(currency: $currency, amount: 100);
        $payment->save();

        return PaymentAttempt::query()->create([
            'payment_request_id' => $payment->id, 'subject' => "$basket-$market", 'market' => $market, 'company_id' => $this->companyOf($market)->id, 'gateway' => FakeConnector::KEY,
            'account_id' => $account->id, 'environment' => 'test', 'credentials_version' => 1, 'settings_version' => 1, 'amount' => '100', 'currency' => $currency, 'units' => 10000,
            'channel' => 'web', 'way' => $way?->value, 'reference_scope' => "account-$account->id", 'idempotency_key' => "$basket-$market", 'state' => PaymentState::UNKNOWN, 'provider_reference' => $number === null ? null : "$number-$market", 'sent_at' => now()->subMinutes($minutesAgo),
        ]);
    }

    /** @return list<string> */
    private function offeredIn(string $market, string $currency): array
    {
        return $this->offered($this->decide($this->aContext(market: $market, company: $this->companyOf($market), currency: $currency)));
    }
}
