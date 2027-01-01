<?php

namespace Tests\Feature\PaymentEngine\Panel;

use App\Http\Middleware\EnsureAdminStepUp;
use App\Models\ApprovalRequest;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentSettingsVersion;
use App\Services\Approvals\ApprovalAccess;
use App\Services\Approvals\SecondApprover;
use App\Services\Payments\Panel\PaymentPanelPermissionService;
use App\Services\Payments\Panel\PaymentPanelSwitch;
use App\Services\Payments\Panel\SettingsDesk;
use Illuminate\Routing\Route as RouteOfTheShop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DrivesASecondApprover;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\OpensThePaymentPagesOnTheEngine;
use Tests\TestCase;

/** Where the shop asks a second person for a switch of an integration, paying asks one as shipping and Odoo do. */
class ASwitchOfPayingWaitsForASecondPersonTest extends TestCase
{
    use DrivesASecondApprover;
    use OpensThePaymentPagesOnTheEngine;

    private const GATEWAYS = '/admin/payments/gateways';

    private const POLICY = 'second_approver_for_integration_switches';

    private const ANOTHER_PERSON = 32;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheShopOnTheEngine(known: [new FakeConnector()]);
        $this->insertStaffEmployee(id: self::ANOTHER_PERSON, modules: [PaymentPanelPermissionService::ORDER_AND_SWITCH]);
        $this->buildTheApprovalTables();
        $this->withoutMiddleware([EnsureAdminStepUp::class])->signInAsStaff(adminId: self::LAYLA);
    }

    protected function tearDown(): void
    {
        $this->dropTheApprovalTables();
        parent::tearDown();
    }

    /** @return array<string, array{0: string}> */
    public static function switches(): array
    {
        return [
            'the pages themselves' => ['admin.payments.gateways.switch'], 'the settings of the gateways' => ['admin.payments.gateways.draft.publish'],
            'a gateway moves' => ['admin.payments.gateways.move.do'], 'a gateway goes back' => ['admin.payments.gateways.move.back'],
            'the instalments' => ['admin.payments.plans.draft.publish'],
        ];
    }

    #[DataProvider('switches')]
    public function test_every_switch_of_paying_asks_for_the_password_and_the_second_person(string $name): void
    {
        $route = collect(Route::getRoutes()->getRoutes())->first(static fn (RouteOfTheShop $route): bool => $route->getName() === $name);

        $this->assertSame([], array_diff(['admin_step_up', 'second_approver:integration_switch'], $route->middleware()));
        $this->assertSame([], array_diff(ApprovalAccess::modulesOf(route: $route), ApprovalAccess::MODULES_OF_THE_INBOX), 'whoever decides it can open the inbox');
    }

    public function test_a_draft_is_published_by_two_people_and_the_second_one_reads_what_changes(): void
    {
        $this->aDraftWaits();
        $this->assertStringNotContainsString(SecondApprover::REASON_FIELD, $this->get(self::GATEWAYS . '/draft')->assertOk()->getContent(), 'with the setting off the page is as it was');

        $this->theShopSets(self::POLICY, 1);
        $this->assertStringContainsString('name="' . SecondApprover::REASON_FIELD . '"', $this->get(self::GATEWAYS . '/draft')->assertOk()->getContent());
        $this->publish(why: 'The contract begins today');
        $this->assertSame(0, PaymentSettingsVersion::query()->count(), 'one person alone publishes nothing');

        $request = ApprovalRequest::query()->sole();
        $this->assertSame('The contract begins today', $request->request_note, 'the words of the page are the reason, so nobody types them twice');
        $this->assertStringContainsString('Gulf', $request->payload['shown']['what_will_change']);
        $this->assertNull($request->country, 'a draft may be of every market');

        $request->forceFill(['status' => ApprovalRequest::STATUS_APPROVED])->save();
        $this->publish(why: 'Said in other words');
        $this->assertSame(1, PaymentSettingsVersion::query()->count());
    }

    public function test_what_was_agreed_to_is_the_draft_that_was_read_and_no_other(): void
    {
        $account = $this->aDraftWaits();
        $this->theShopSets(self::POLICY, 1);
        $this->publish(why: 'The contract begins today');
        ApprovalRequest::query()->sole()->forceFill(['status' => ApprovalRequest::STATUS_APPROVED])->save();

        $this->post(self::GATEWAYS . '/' . FakeConnector::KEY . '/markets', ['rows' => [$account->id => ['', 'AE', 'KW']]])->assertRedirect();
        $this->publish(why: 'The contract begins today');

        $this->assertSame(0, PaymentSettingsVersion::query()->count());
        $this->assertSame(2, ApprovalRequest::query()->count(), 'another draft is asked about by itself');
    }

    public function test_the_pages_are_not_switched_off_by_one_person(): void
    {
        $isOn = static fn (): string => (string) DB::table('business_settings')->where('type', PaymentPanelSwitch::SETTING)->value('value');
        $this->theShopSets(self::POLICY, 1);

        $this->post(self::GATEWAYS . '/switch', ['on' => '0', SecondApprover::REASON_FIELD => 'We go back'])->assertRedirect();

        $this->assertSame('1', $isOn());
        $this->assertSame(['the_new_pages_of_the_gateways_are_on' => false], ApprovalRequest::query()->sole()->payload['shown']);
    }

    private function aDraftWaits(): PaymentGatewayAccount
    {
        $account = $this->aMerchant(company: $this->companyOf('AE'), facts: ['label' => 'Gulf']);
        $this->post(self::GATEWAYS . '/' . FakeConnector::KEY . '/accounts', ['rows' => [$account->id => '1']])->assertRedirect();
        $this->post(self::GATEWAYS . '/' . FakeConnector::KEY . '/markets', ['rows' => [$account->id => ['', 'AE']]])->assertRedirect();
        $this->assertTrue($this->app->make(SettingsDesk::class)->draft()->isBegun);

        return $account;
    }

    private function publish(string $why): void
    {
        $seen = $this->app->make(SettingsDesk::class)->draft()->fingerprint();
        $this->post(self::GATEWAYS . '/draft/publish', ['seen' => $seen, 'even_without_a_way' => '1', 'words' => $why])->assertRedirect();
    }
}
