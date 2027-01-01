<?php

namespace Tests\Feature\PaymentEngine\Settlements;

use App\Enums\Payments\AttemptRaised;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Http\Middleware\ModulePermissionMiddleware;
use App\Models\Admin;
use App\Models\PaymentAttempt;
use App\Models\PaymentAttemptRefund;
use App\Models\PaymentSettlementDifference;
use App\Models\PaymentSettlementItem;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Settlements\ClaimsOnPayments;
use App\Services\Payments\Settlements\DifferenceBook;
use App\Services\Payments\Settlements\Enums\ChargedFor;
use App\Services\Payments\Settlements\Enums\DifferenceKind;
use App\Services\Payments\Settlements\Enums\DifferenceReason;
use App\Services\Payments\Settlements\Enums\DifferenceState;
use App\Services\Payments\Settlements\Enums\LineKind;
use App\Services\Payments\Settlements\NotSettled;
use App\Services\Payments\Settlements\Panel\ReportOfSettlements;
use App\Services\Payments\Settlements\Panel\SettlementQuestion;
use App\Services\Payments\Settlements\SettlementSwitches;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\BuildsStaffScopeWorld;

/** What the engine raised stands as a claim with somebody who follows it, and the report counts from the same payments. Nothing is given back by itself. */
class MoneyForAPersonIsShownTest extends SettlementTestCase
{
    use BuildsStaffScopeWorld;

    private const ENGINE = ['payment_attempt_refunds', 'payment_attempt_events', 'payment_attempts'];

    protected function middlewareToDisable(): array
    {
        return array_values(array_diff(parent::middlewareToDisable(), [ModulePermissionMiddleware::class]));
    }

    protected function setUp(): void
    {
        parent::setUp();
        array_map(Schema::dropIfExists(...), self::ENGINE);
        foreach (['2027_08_01_100300_create_the_attempts_to_take_a_payment', '2027_08_01_100600_say_who_ended_an_attempt_nobody_answered', '2026_11_25_100000_add_storefront_country_to_products'] as $migration) {
            (require database_path("migrations/{$migration}.php"))->up();
        }
        $this->runStaffScopeMigration();
        DB::table('admin_roles')->insert(['id' => 40, 'name' => 'Books', 'module_access' => json_encode(['payments_approve_settlements']), 'status' => 1]);
        DB::table('admins')->insert([
            ['id' => 41, 'name' => 'Second person', 'email' => 'second@example.test', 'admin_role_id' => 40],
            ['id' => 42, 'name' => 'Kuwait hand', 'email' => 'kuwait@example.test', 'admin_role_id' => 40],
        ]);
    }

    protected function tearDown(): void
    {
        array_map(Schema::dropIfExists(...), self::ENGINE);
        parent::tearDown();
    }

    /** @param array<string, mixed> $more */
    private function engine(string $id, string $amount, ?AttemptRaised $raised = null, array $more = []): PaymentAttempt
    {
        $row = new PaymentAttempt();
        $row->forceFill($more + [
            'id' => $id, 'payment_request_id' => 'pay-' . $id, 'subject' => 'order:1', 'market' => 'AE', 'company_id' => 1, 'gateway' => 'ziina', 'account_id' => 1, 'assignment_id' => 1, 'external_merchant' => 'M-1', 'environment' => 'live',
            'credentials_version' => 1, 'settings_version' => 1, 'amount' => $amount, 'currency' => 'AED', 'units' => 1, 'channel' => 'web', 'reference_scope' => 'ziina:M-1', 'provider_reference' => 'ref-' . $id, 'idempotency_key' => 'key-' . $id,
            'state' => PaymentState::COLLECTED, 'raised' => $raised, 'collected_at' => '2026-12-05 10:00:00',
        ])->save();

        return $row;
    }

    private function refund(PaymentAttempt $of, string $amount, RefundState $state, string $at): void
    {
        PaymentAttemptRefund::query()->forceCreate(['id' => (string) Str::uuid(), 'attempt_id' => $of->id, 'asked_as' => $state->value . $at, 'amount' => $amount, 'currency' => 'AED', 'state' => $state, 'created_at' => $at]);
    }

    /** @return array<string, string> */
    private function standing(): array
    {
        return PaymentSettlementDifference::query()->whereNotNull('in_force')->where('about', 'attempt')->orderBy('id')->get()
            ->mapWithKeys(static fn (PaymentSettlementDifference $one): array => [$one->about_key . ' ' . $one->kind->value => bcadd((string) $one->difference, '0', 2)])->all();
    }

    public function test_the_second_of_two_payments_is_the_one_owed_and_what_came_late_is_open_until_it_went_back(): void
    {
        $profile = $this->profile($account = $this->account());
        foreach (['A' => [AttemptRaised::COLLECTED_TWICE, '10:00'], 'B' => [AttemptRaised::COLLECTED_TWICE, '11:00'], 'C' => [AttemptRaised::AFTER_THE_ORDER_WAS_CANCELLED, '12:00'], 'D' => [AttemptRaised::ANOTHER_AMOUNT, '12:00']] as $id => [$raised, $at]) {
            $this->engine($id, '100', $raised, ['collected_at' => "2026-12-05 {$at}:00"]);
            $this->taken($this->attempt($account, $id, '100', profile: $profile));
        }
        $this->artisan('payments:settlements')->assertSuccessful();
        $this->artisan('payments:settlements')->assertSuccessful();
        $this->assertSame(['B paid_twice' => '100.00', 'C paid_after_cancelling' => '100.00'], $this->standing());
        $this->assertSame(0, PaymentAttemptRefund::query()->count(), 'Nothing is given back by itself.');

        $this->refund(PaymentAttempt::query()->findOrFail('B'), '60', RefundState::BY_HAND, '2026-12-06 10:00:00');
        $this->refund(PaymentAttempt::query()->findOrFail('C'), '100', RefundState::GIVEN_BACK, '2026-12-06 10:00:00');
        app(ClaimsOnPayments::class)->look();
        $this->assertSame(['B paid_twice' => '40.00'], $this->standing());
    }

    public function test_a_refused_refund_is_one_claim_however_often_it_was_tried_and_a_later_refund_ends_it(): void
    {
        $this->taken($this->attempt($account = $this->account(), 'A', '100', profile: $this->profile($account)));
        $attempt = $this->engine('A', '100');
        $this->refund($attempt, '30', RefundState::REFUSED, '2026-12-06 10:00:00');
        $this->refund($attempt, '30', RefundState::REFUSED, '2026-12-06 11:00:00');
        app(ClaimsOnPayments::class)->look();
        $this->assertSame(['A refund_refused' => '30.00'], $this->standing());

        $this->refund($attempt, '30', RefundState::BY_HAND, '2026-12-07 10:00:00');
        $this->assertSame(0, app(ClaimsOnPayments::class)->look());
        $this->assertSame([], $this->standing());
        $this->assertSame(DifferenceState::EndedByEvidence, PaymentSettlementDifference::query()->where('about', 'attempt')->sole()->state);
    }

    public function test_a_person_writes_what_the_gateway_cannot_give_back_another_follows_it_and_one_of_another_shop_reaches_neither(): void
    {
        $item = $this->taken($this->attempt($account = $this->account(), 'A', '100', profile: $this->profile($account)));
        $this->engine('A', '100');
        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 42, countries: ['KW']);
        $door = route('admin.payment-settlements.claim', $item->id);

        $this->asAdmin(42)->post($door, ['amount' => '30', 'note' => 'x'])->assertNotFound();
        foreach (['0', '-1', '101', '1e1', '30.12345'] as $wrong) {
            $this->asAdmin(1)->post($door, ['amount' => $wrong, 'note' => 'The lender takes back the whole only']);
        }
        $this->assertSame([], $this->standing());
        $this->asAdmin(1)->post($door, ['amount' => '30', 'note' => 'The lender takes back the whole only']);
        $this->asAdmin(1)->post($door, ['amount' => '30', 'note' => 'Again']);
        $claim = PaymentSettlementDifference::query()->where('about', 'attempt')->sole();
        $this->assertSame([DifferenceKind::OwedToTheCustomer, 1, 'The lender takes back the whole only'], [$claim->kind, $claim->responsible_id, $claim->note]);

        $this->asAdmin(42)->post(route('admin.payment-settlements.differences.follow', $claim->id))->assertNotFound();
        $this->asAdmin(41)->post(route('admin.payment-settlements.differences.follow', $claim->id));
        $this->assertSame(41, $claim->refresh()->responsible_id);

        app(ClaimsOnPayments::class)->look();
        $this->look();
        $this->assertSame(['A owed_to_the_customer' => '30.00'], $this->standing(), 'It waits for two people and not for a machine.');
        $book = app(DifferenceBook::class);
        $book->explain(difference: $claim, reason: DifferenceReason::Other, note: 'Paid by a bank transfer, paper 7', responsible: null, by: 41);
        try {
            $book->agree(difference: $claim, by: 41);
            $this->fail('One person closed it alone.');
        } catch (NotSettled) {
            $book->agree(difference: $claim, by: 1);
        }
        $this->assertSame(DifferenceState::Agreed, $claim->refresh()->state);
    }

    public function test_the_report_counts_attempts_apart_from_orders_and_its_lines_come_to_the_figures_of_the_payments(): void
    {
        $kashier = $this->account('EG', 'kashier');
        $ziina = $this->account('AE', 'ziina');
        $ofEgypt = $this->profile($kashier, says: ['settled_currency' => 'EGP'], charges: [$this->fixed('10'), ['way' => 'pay_later', 'programme' => 'valu'] + $this->fixed('50'), $this->fixed('5', ChargedFor::Refund, false)]);
        $ofDubai = $this->profile($ziina, says: ['statement_source_id' => 8]);
        $egypt = fn (string $id, string $amount, PaymentMethodKind $way, ?string $programme = null) => $this->attempt($kashier, $id, $amount, 'EGP', $ofEgypt, ['market' => 'EG', 'way' => new ChosenWay($way, $programme)]);
        $this->taken($card = $egypt('A', '1000', PaymentMethodKind::CARD), more: ['orderId' => 7]);
        $this->taken($egypt('B', '2000', PaymentMethodKind::PAY_LATER, 'valu'), more: ['orderId' => 8]);
        $this->taken($egypt('C', '300', PaymentMethodKind::CARD), more: ['orderId' => 8]);
        $this->givenBack($card, '400', 'R-1');
        $this->taken($this->attempt($ziina, 'D', '100', profile: $ofDubai), more: ['orderId' => 9]);
        foreach (['A' => '1000', 'B' => '2000', 'C' => '300'] as $id => $amount) {
            $this->engine($id, $amount, more: ['market' => 'EG', 'gateway' => 'kashier', 'account_id' => $kashier->id, 'currency' => 'EGP']);
        }
        $this->engine('E', '70.50', more: ['market' => 'EG', 'gateway' => 'kashier', 'account_id' => $kashier->id, 'currency' => 'EGP', 'state' => PaymentState::WAITING, 'collected_at' => null]);
        $this->engine('F', '55', more: ['market' => 'EG', 'gateway' => 'kashier', 'account_id' => $kashier->id, 'currency' => 'EGP', 'state' => PaymentState::FAILED, 'collected_at' => null]);
        // The card is stated with a fee of 12 in place of 10, and the provider holds 20 back, and the bank received the 968 that are left.
        $this->statements->state(self::SOURCE, 'S1', [[LineKind::Receipt, '1000', 'ref-A'], [LineKind::Fee, '-12', 'ref-A'], [LineKind::Held, '-20', 'ref-A']], 'EGP');
        $this->statements->transfer(self::SOURCE, 'S1', '968', '968', currency: 'EGP');
        $this->look();

        $report = fn (string $by, SettlementQuestion $asked = new SettlementQuestion()): array => app(ReportOfSettlements::class)->of(asked: $asked, by: $by)->all();
        $this->asAdmin(1);
        $shops = $report('market');
        $this->assertSame(['AE', 'EG'], array_keys($shops));
        $this->assertSame([5, 1, 3, 2], [$shops['EG']->attempts, $shops['EG']->waiting, $shops['EG']->payments, $shops['EG']->orders]);
        $this->assertMoney('70.5', $shops['EG']->waitingFor['EGP']->toStorage());
        // 12 stated, 50 and 10 expected, and 5 for the refund. Owed: 1950 and 290, less the 405 of the refund; the 968 are in the bank.
        $this->assertSame(['collected' => '3300.00', 'given_back' => '400.00', 'fees' => '77.00', 'arrived' => '968.00', 'owed' => '1835.00', 'held' => '20.00', 'differing' => 1, 'not_known' => 0], $this->figures($shops['EG']->money['EGP']));
        $this->assertSame(['collected' => '100.00', 'given_back' => '0.00', 'fees' => '3.00', 'arrived' => '0.00', 'owed' => '97.00', 'held' => '0.00', 'differing' => 0, 'not_known' => 0], $this->figures($shops['AE']->money['AED']));

        foreach (['company' => ['1'], 'account' => [(string) $kashier->id, (string) $ziina->id], 'gateway' => ['kashier', 'ziina'], 'month' => ['2026-12']] as $by => $keys) {
            $this->assertEquals($keys, array_map(strval(...), array_keys($report($by))), $by);
        }
        $ways = $report('way');
        $this->assertSame(['', 'card', 'pay_later'], array_keys($ways));
        $this->assertNull($ways['card']->attempts, 'The engine does not keep the way of an attempt yet, so it is not said to be nought.');
        $this->assertSame('1300.00', $this->figures($ways['card']->money['EGP'])['collected']);
        $this->assertSame(['valu'], array_keys($report('programme', new SettlementQuestion(way: 'pay_later'))));
        $this->assertSame(0, collect($report('market', new SettlementQuestion(until: '2026-12-04')))->sum('payments'));
    }

    public function test_the_page_of_the_report_leads_down_to_a_payment_and_shows_one_shop_to_who_works_in_it(): void
    {
        $account = $this->account();
        $item = $this->taken($this->attempt($account, 'A', '100', profile: $this->profile($account), route: ['way' => new ChosenWay(PaymentMethodKind::BANK_INSTALMENTS, 'cib')]));
        $down = ['way' => 'bank_instalments', 'programme' => 'cib', 'market' => 'AE'];
        foreach (ReportOfSettlements::BY as $by) {
            $this->asAdmin(1)->get(route('admin.payment-settlements.report', ['by' => $by]))->assertOk()->assertSee(amountWithCode('100', 'AED'));
        }
        $this->asAdmin(1)->get(route('admin.payment-settlements.report', ['by' => 'market', 'way' => 'bank_instalments']))->assertSee('market=AE', false)->assertSee('way=bank_instalments', false);
        $this->asAdmin(1)->get(route('admin.payment-settlements.index', $down))->assertOk()->assertSee(route('admin.payment-settlements.show', $item->id), false);
        $this->asAdmin(1)->get(route('admin.payment-settlements.index', ['programme' => 'valu']))->assertOk()->assertDontSee(route('admin.payment-settlements.show', $item->id), false);

        $this->switchStaffScopesOn();
        $this->giveCountries(adminId: 42, countries: ['KW']);
        $this->asAdmin(42)->get(route('admin.payment-settlements.report'))->assertOk()->assertDontSee(amountWithCode('100', 'AED'));
        $this->turn(SettlementSwitches::KEPT, false);
        $this->asAdmin(1)->get(route('admin.payment-settlements.report'))->assertNotFound();
    }

    private function asAdmin(int $id): static
    {
        return $this->actingAs(Admin::findOrFail($id), 'admin');
    }

    /** @param array<string, mixed> $sums @return array<string, string|int> */
    private function figures(array $sums): array
    {
        return array_map(static fn (mixed $sum): string|int => is_int($sum) ? $sum : bcadd($sum->toStorage(), '0', 2), $sums);
    }
}
