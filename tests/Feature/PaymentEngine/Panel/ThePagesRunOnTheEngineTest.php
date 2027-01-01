<?php

namespace Tests\Feature\PaymentEngine\Panel;

use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Http\Middleware\EnsureAdminStepUp;
use App\Http\Middleware\EnsureSecondApprover;
use App\Models\PaymentCollectionMandate;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettingsVersion;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\NotificationAddress;
use App\Services\Payments\Panel\GatewayOverview;
use App\Services\Payments\Panel\PaymentPanelPermissionService;
use App\Services\Payments\Panel\SettingsDesk;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\OpensThePaymentPagesOnTheEngine;
use Tests\TestCase;

/** From a new account to a customer's list, by the forms of the pages and nothing else. */
class ThePagesRunOnTheEngineTest extends TestCase
{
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
        $this->send("/papers/$paper->id/approve");
        $this->assertNull($paper->refresh()->approved_at, 'nobody approves their own paper');

        $this->signInAsStaff(adminId: self::NOUR);
        $this->post(self::GATEWAYS . "/papers/$paper->id/approve")->assertForbidden();

        $this->insertStaffEmployee(id: 32, modules: array_keys(PaymentPanelPermissionService::all()));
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

    public function test_every_section_opens_on_the_engine(): void
    {
        $account = $this->aMerchant(company: $this->companyOf('AE'));
        foreach (['AE' => 'AED', 'KW' => 'KWD'] as $market => $currency) {
            $this->anAssignment(account: $account, market: $market, company: $this->companyOf($market), currency: $currency);
            $this->isOffered(market: $market);
        }
        foreach (['', '/places', '/preview?market=AE', '/copy', '/history', '/draft', ...array_map(static fn (string $one): string => '/' . FakeConnector::KEY . "?section=$one", ['running', 'accounts', 'markets', 'currencies', 'channels', 'order', 'accounting', 'review'])] as $address) {
            $this->assertStringNotContainsString('a-made-up-key', $this->get(self::GATEWAYS . $address)->assertOk()->getContent(), $address);
        }
    }

    /** @param array<string, mixed> $form */
    private function send(string $address, array $form = []): void
    {
        $this->withoutMiddleware([EnsureAdminStepUp::class, EnsureSecondApprover::class])->post(self::GATEWAYS . $address, $form)->assertSessionHasNoErrors()->assertRedirect();
    }

    /** @return list<string> */
    private function offeredIn(string $market, string $currency): array
    {
        return $this->offered($this->decide($this->aContext(market: $market, company: $this->companyOf($market), currency: $currency)));
    }
}
