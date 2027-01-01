<?php

namespace Tests\Feature\PaymentEngine\Panel;

use App\Enums\Payments\PaymentState;
use App\Http\Middleware\EnsureAdminStepUp;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptDecision;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\AttemptRegister;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Panel\PaymentPanelPermissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Support\BuildsPaymentRequestsTable;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\OpensThePaymentPagesOnTheEngine;
use Tests\TestCase;

/** One employee writes what the gateway shows, another approves it, and both stand in the audit. */
final class MoneyPutAsideIsDecidedOnItsPageTest extends TestCase
{
    use BuildsPaymentRequestsTable;
    use OpensThePaymentPagesOnTheEngine;

    private const GATEWAYS = '/admin/payments/gateways';

    private const ANOTHER_PERSON = 32;

    private Attempt $attempt;

    protected function setUp(): void
    {
        parent::setUp();
        CountsWhatWasPaidFor::forget();
        $this->openTheShopOnTheEngine(known: [new FakeConnector()]);
        $this->createPaymentRequestsTable(fresh: true);
        $account = $this->aMerchant(company: $this->companyOf('AE'));
        $this->anAssignment(account: $account, market: 'AE', company: $this->companyOf('AE'), currency: 'AED');
        $this->isOffered(market: 'AE');
        $this->attempt = app(AsksTheProvider::class)->start(attemptId: $this->anAttempt()->id, returnTo: 'https://shop.example.invalid', notifyAt: '');
        app(AttemptRegister::class)->hear($this->attempt, new ProviderAnswer(state: PaymentState::COLLECTED, reference: $this->attempt->providerReference, units: 10000));
        $this->insertStaffEmployee(id: self::ANOTHER_PERSON, modules: array_keys(PaymentPanelPermissionService::all()));
        $this->signInAsStaff(adminId: self::LAYLA);
    }

    public function test_one_writes_another_approves_and_the_order_is_paid_once(): void
    {
        $this->assertStringContainsString(translate('it_is_the_money_of_this_order'), $this->page());
        $this->send("/put-aside/{$this->attempt->id}", $this->form(['amount' => '90']));
        $this->assertSame(0, PaymentAttemptDecision::query()->count());

        $this->send("/put-aside/{$this->attempt->id}", $this->form());
        $decision = PaymentAttemptDecision::query()->sole();
        $this->assertStringContainsString(translate('another_person_approves_what_you_wrote'), $this->page());
        $this->send("/put-aside/decisions/$decision->id/agree");
        $this->assertSame(PaymentState::IN_REVIEW, $this->row()->state, 'nobody approves their own word while somebody else may');

        $this->signInAsStaff(adminId: self::ANOTHER_PERSON);
        $this->assertStringContainsString('Statement, line 4', $this->page());
        $this->send("/put-aside/decisions/$decision->id/agree");

        $this->assertSame([PaymentState::COLLECTED, [$this->attempt->paymentRequestId => 1]], [$this->row()->state, CountsWhatWasPaidFor::$times]);
        $audit = DB::table('audit_logs')->where('action', 'like', 'payments.money_put_aside%')->orderBy('id')->get();
        $this->assertSame(['payments.money_put_aside_proposed', 'payments.money_put_aside_decided'], $audit->pluck('action')->all());
        $this->assertStringNotContainsString('approved_alone', (string) json_encode($audit));
        $this->assertStringContainsString(translate('no_money_is_put_aside'), $this->page());
    }

    public function test_the_only_one_who_may_decide_does_so_alone_and_the_audit_says_it(): void
    {
        $this->send("/put-aside/{$this->attempt->id}", ['is_its_money' => '0', 'evidence' => 'The panel shows another customer']);
        DB::table('admins')->whereIn('id', [1, self::NOUR, self::ANOTHER_PERSON])->update(['status' => 0]);
        $this->send('/put-aside/decisions/' . PaymentAttemptDecision::query()->sole()->id . '/agree');

        $this->assertSame([PaymentState::CANCELLED, []], [$this->row()->state, CountsWhatWasPaidFor::$times]);
        $this->assertStringContainsString('approved_alone', (string) json_encode(DB::table('audit_logs')->where('action', 'payments.money_put_aside_decided')->sole()));
    }

    public function test_it_is_closed_to_whoever_may_not_end_payments_and_approval_asks_for_the_password(): void
    {
        $this->assertContains('admin_step_up', Route::getRoutes()->getByName('admin.payments.gateways.put-aside.agree')->gatherMiddleware());
        $this->insertStaffEmployee(id: 33, modules: [PaymentPanelPermissionService::SEE_ACCOUNTS]);
        $this->signInAsStaff(adminId: 33);

        $this->assertNotSame(200, $this->get(self::GATEWAYS . '/put-aside')->getStatusCode());
        $this->post(self::GATEWAYS . "/put-aside/{$this->attempt->id}", $this->form());

        $this->assertSame(0, PaymentAttemptDecision::query()->count());
    }

    /** @param array<string, string> $instead @return array<string, string> */
    private function form(array $instead = []): array
    {
        return [...['is_its_money' => '1', 'reference' => (string) $this->attempt->providerReference, 'amount' => '100', 'currency' => 'AED', 'evidence' => 'Statement, line 4'], ...$instead];
    }

    /** @param array<string, string> $form */
    private function send(string $address, array $form = []): void
    {
        $this->withoutMiddleware([EnsureAdminStepUp::class])->post(self::GATEWAYS . $address, $form)->assertSessionHasNoErrors()->assertRedirect();
    }

    private function page(): string
    {
        return $this->get(self::GATEWAYS . '/put-aside')->assertOk()->getContent();
    }

    private function row(): PaymentAttempt
    {
        return PaymentAttempt::query()->findOrFail($this->attempt->id);
    }
}
