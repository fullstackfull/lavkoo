<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Models\LegalEntity;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayMove;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentRequest;
use App\Models\PaymentSettingsVersion;
use App\Services\Payments\Engine\Compare\ComparesTheChoices;
use App\Services\Payments\Engine\Contracts\PaymentAttempts;
use App\Services\Payments\Engine\Contracts\RoutesPayments;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Move\CarriesOldAccountsOver;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\Move\MoveAsked;
use App\Services\Payments\Engine\Move\MovePlan;
use App\Services\Payments\Engine\Move\MovesAGateway;
use App\Services\Payments\Engine\Move\OldAccount;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\Gateways\AccountOfThePayment;
use App\Services\Payments\Gateways\WhoseAccount;
use App\Services\Payments\SettlesAConfirmedPayment;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\Payments\FakeConnectorWithNumbers;

/** docs/payments/PROGRAM.md, rule 11: preview, move, move again, take back, and leave what is not plain. */
final class AGatewayIsMovedAndTakenBackTest extends PaymentEngineTestCase
{
    private const KEYS = ['hmac' => 'made-up-hmac', 'secret_key' => 'made-up-key', 'public_key' => 'made-up-public', 'integration_id' => '33'];

    private LegalEntity $company;

    protected function setUp(): void
    {
        parent::setUp();
        config(['gcc.storefronts.currency.enabled' => true]);
        Http::preventStrayRequests();
        $this->connectors($this->paymobAsItStands());
        $this->thePlatformPaymobRow();
        $this->company = $this->aCompanyIn('AE');
    }

    public function test_the_account_of_a_country_keeps_its_number_and_moving_twice_is_moving_once(): void
    {
        $account = $this->anAccountFor(country: 'AE', secrets: self::KEYS);
        $asked = $this->asked();

        $plan = $this->moves()->plan($asked);
        self::assertSame([MovePlan::FROM_AN_ACCOUNT, $account->id, 'AED', []], [$plan->from, $plan->accountId, $plan->currency, $plan->problems]);
        self::assertSame(0, PaymentGatewayMove::query()->count() + PaymentAccountAssignment::query()->count());

        $this->moves()->move(asked: $asked, by: 7);
        $once = $this->allThatIsStored();
        $this->moves()->move(asked: $asked, by: 7);

        self::assertSame($once, $this->allThatIsStored());
        self::assertTrue($this->moves()->plan($asked)->isMoved);
        self::assertSame($account->id, $this->decide($this->aContext('AE', $this->company, 'AED'))->offerOf(self::PAYMOB)->accountId);
        self::assertFalse(app(RoutesPayments::class)->governs(self::PAYMOB, 'SA'), 'Another shop is as it was.');
    }

    public function test_it_is_taken_back_without_losing_what_its_payments_point_at(): void
    {
        $account = $this->anAccountFor(country: 'AE', secrets: self::KEYS);
        $before = $this->withoutDates($account);
        $this->moves()->move(asked: $this->asked(), by: 7);
        $payment = $this->aPaymentStartedIn(country: 'AE', currency: 'AED', amount: 100.0);
        $assignment = PaymentAccountAssignment::query()->sole()->id;

        $this->moves()->takeBack(gateway: self::PAYMOB, market: 'AE', by: 7);

        self::assertSame($before, $this->withoutDates($account->refresh()));
        self::assertFalse(app(RoutesPayments::class)->governs(self::PAYMOB, 'AE'));
        $later = $this->aPaymentStartedIn(country: 'AE', currency: 'AED', amount: 100.0);
        self::assertSame($account->id, $this->theRecordOf($later)->accountId);
        self::assertNull(app(PaymentAttempts::class)->ofPayment($later->id));

        self::assertNotNull(app(SettlesAConfirmedPayment::class)->settle(gateway: self::PAYMOB, paymentId: $payment->id, reference: '555', minorUnits: 10000, currency: 'AED'));
        $attempt = PaymentAttempt::query()->sole();
        self::assertSame([PaymentState::COLLECTED, $account->id, $assignment], [$attempt->state, $attempt->account_id, $attempt->assignment_id]);

        $this->moves()->move(asked: $this->asked(), by: 7);
        self::assertSame([$assignment, true], [PaymentAccountAssignment::query()->sole()->id, PaymentAccountAssignment::query()->sole()->is_on]);
    }

    public function test_a_payment_that_was_open_before_the_move_is_settled_after_it_with_the_account_it_was_opened_with(): void
    {
        $account = $this->anAccountFor(country: 'AE', secrets: self::KEYS);
        $ofTheAccount = PaymentRequest::query()->findOrFail($this->aPaymentStartedIn(country: 'AE', currency: 'AED', amount: 100.0)->id);
        $ofTheShops = PaymentRequest::query()->findOrFail($this->aPaymentStartedIn(country: 'SA', currency: 'SAR', amount: 100.0)->id);

        $this->moves()->move(asked: $this->asked(), by: 7);

        $whose = app(AccountOfThePayment::class);
        self::assertSame((int) $account->id, (int) $whose->of(gateway: self::PAYMOB, payment: $ofTheAccount->refresh())->id);
        self::assertSame(WhoseAccount::TheShops, $whose->of(gateway: self::PAYMOB, payment: $ofTheShops->refresh()));
        $settles = app(SettlesAConfirmedPayment::class);
        self::assertNotNull($settles->settle(gateway: self::PAYMOB, paymentId: $ofTheAccount->id, reference: '701', minorUnits: 10000, currency: 'AED'));

        $this->moves()->takeBack(gateway: self::PAYMOB, market: 'AE', by: 7);
        self::assertNotNull($settles->settle(gateway: self::PAYMOB, paymentId: $ofTheShops->id, reference: '702', minorUnits: 10000, currency: 'SAR'));
        self::assertSame([1, 1], [(int) $ofTheAccount->refresh()->is_paid, (int) $ofTheShops->refresh()->is_paid]);
        self::assertSame(0, PaymentAttempt::query()->count(), 'What was open before the move is not made into an attempt of the engine.');
    }

    public function test_the_keys_all_shops_share_become_one_account_for_all_of_them(): void
    {
        $first = new MoveAsked(gateway: self::PAYMOB, market: 'AE');
        self::assertSame(['say_whose_merchant_account_this_is'], $this->moves()->plan($first)->problems);
        $plan = $this->moves()->plan(new MoveAsked(gateway: self::PAYMOB, market: 'AE', owner: $this->company->id));
        self::assertSame([MovePlan::FROM_THE_SHARED_SETTINGS, ['hmac', 'secret_key', 'public_key', 'integration_id']], [$plan->from, $plan->namesOfTheKeys()]);
        self::assertStringNotContainsString('platform-secret-key', print_r($plan, true) . serialize($plan) . json_encode($plan));

        $row = DB::table('addon_settings')->where('key_name', self::PAYMOB)->first();
        $this->moves()->move(asked: new MoveAsked(gateway: self::PAYMOB, market: 'AE', owner: $this->company->id), by: 7);

        $account = PaymentGatewayAccount::query()->sole();
        self::assertSame('platform-secret-key', app(GatewayAccountSecrets::class)->read(account: $account, name: 'secret_key'));
        self::assertEquals($row, DB::table('addon_settings')->where('key_name', self::PAYMOB)->first(), 'The shared settings stay for the other shops.');

        $this->aCompanyIn('SA');
        $second = $this->moves()->plan(new MoveAsked(gateway: self::PAYMOB, market: 'SA'));
        self::assertSame($account->id, $second->accountId);
        $this->moves()->takeBack(gateway: self::PAYMOB, market: 'AE', by: 7);
        $this->moves()->move(asked: $first, by: 7);
        self::assertSame(1, PaymentGatewayAccount::query()->count(), 'It is not copied a second time.');
    }

    public function test_what_is_not_plain_is_left_as_it_was(): void
    {
        DB::table('addon_settings')->where('key_name', self::PAYMOB)->update(['test_values' => json_encode(['hmac' => 'x', 'secret_key' => ''])]);
        $asked = new MoveAsked(gateway: self::PAYMOB, market: 'AE', owner: $this->company->id);
        self::assertSame(['a_payment_needs_keys_the_shared_settings_do_not_hold'], $this->moves()->plan($asked)->problems);

        try {
            $this->moves()->move(asked: $asked, by: 7);
            self::fail('It was moved.');
        } catch (DomainException $refusal) {
            self::assertSame('a_payment_needs_keys_the_shared_settings_do_not_hold', $refusal->getMessage());
        }
        self::assertSame([0, 0, 0], [PaymentGatewayAccount::query()->count(), PaymentSettingsVersion::query()->count(), PaymentGatewayMove::query()->count()]);
        self::assertSame([self::PAYMOB], $this->offered($this->decide($this->aContext('AE', $this->company, 'AED'))));
    }

    public function test_only_the_ways_its_account_has_a_number_for_are_moved(): void
    {
        $connector = new FakeConnectorWithNumbers([...get_object_vars($this->paymobAsItStands()), 'methods' => [PaymentMethodKind::HOSTED_PAGE, PaymentMethodKind::CARD, PaymentMethodKind::PAY_CODE]]);
        $connector->numbers = ['AED' => [new ChosenWay(kind: PaymentMethodKind::CARD, integration: '33')]];
        $this->connectors($connector);
        $this->anAccountFor(country: 'AE', secrets: self::KEYS);

        $this->moves()->move(asked: $this->asked(), by: 7);

        self::assertEqualsCanonicalizing(['hosted_page', 'card'], PaymentAccountAssignment::query()->sole()->methods);
    }

    /** Its controller reads the account it is handed, but it has no page a payment could be started at, so the choice would hide it once it was moved. */
    public function test_a_gateway_the_choice_could_not_start_is_not_moved(): void
    {
        $this->connectors(new GatewayDescription(...[...get_object_vars($this->paymobAsItStands()), 'key' => 'later_without_a_page']));

        $plan = $this->moves()->plan(new MoveAsked(gateway: 'later_without_a_page', market: 'AE', owner: $this->company->id));

        self::assertSame(['this_gateway_cannot_serve_several_shops_yet'], $plan->problems);
    }

    public function test_an_account_of_another_company_is_not_moved_before_somebody_approved_it(): void
    {
        $other = $this->aCompanyIn('KW');
        $account = $this->anAccountFor(country: 'AE', secrets: self::KEYS);
        $account->forceFill(['legal_entity_id' => $other->id])->save();

        self::assertSame(
            ['another_company_owns_this_account_and_nobody_approved_that_it_collects'],
            $this->moves()->plan($this->asked())->problems,
        );
    }

    public function test_an_account_that_serves_other_shops_since_is_not_given_back_to_one_country(): void
    {
        $account = $this->anAccountFor(country: 'AE', secrets: self::KEYS);
        $this->moves()->move(asked: $this->asked(), by: 7);
        $this->anAssignment($account->refresh(), 'KW', $this->company, 'KWD');

        $this->expectExceptionMessage('this_account_serves_other_shops_now_so_take_those_back_first');
        $this->moves()->takeBack(gateway: self::PAYMOB, market: 'AE', by: 7);
    }

    public function test_both_ways_answer_the_same_for_payments_nobody_makes(): void
    {
        $account = $this->anAccountFor(country: 'AE', secrets: self::KEYS);
        $compares = app(ComparesTheChoices::class);
        $contexts = $compares->invented(market: 'AE', company: $this->company->id, currency: 'AED', limits: ['250']);
        self::assertCount(7 * count(PaymentChannel::cases()), $contexts);
        $stored = $this->allThatIsStored();

        foreach ($compares->asIfMoved(asked: $this->asked(), contexts: $contexts) as $comparison) {
            self::assertSame([], $comparison->differences());
            self::assertSame([$account->id, 'test', 'AED'], [$comparison->after[self::PAYMOB]->accountId, $comparison->after[self::PAYMOB]->environment, $comparison->after[self::PAYMOB]->currency]);
        }
        self::assertSame($stored, $this->allThatIsStored(), 'It was only looked at.');
        self::assertFalse(app(RoutesPayments::class)->governs(self::PAYMOB, 'AE'));

        $this->moves()->move(asked: $this->asked(), by: 7);
        self::assertTrue($compares->compare($contexts[0])->isTheSame());
        PaymentGatewayOffer::query()->update(['is_on' => false]);
        self::assertSame([self::PAYMOB => ['offered']], $compares->compare($contexts[0])->differences());
        self::assertSame(0, PaymentAttempt::query()->count());
    }

    public function test_an_old_account_that_names_no_company_waits_for_a_person_to_say_whose_it_is(): void
    {
        $this->anAccountFor(country: 'AE', secrets: self::KEYS);

        self::assertSame(['say_whose_merchant_account_this_is'], $this->moves()->plan(new MoveAsked(gateway: self::PAYMOB, market: 'AE'))->problems);
    }

    public function test_every_old_account_that_is_plain_gets_an_equal_assignment_and_the_others_stay_closed(): void
    {
        $plain = $this->anAccountFor(country: 'AE', secrets: self::KEYS);
        $plain->forceFill(['legal_entity_id' => $this->company->id])->save();
        $this->aCompanyIn('SA');
        $keyless = $this->anAccountFor(country: 'SA', secrets: ['hmac' => 'made-up-hmac']);
        $this->aCompanyIn('QA');
        $unused = $this->anAccountFor(country: 'QA', secrets: self::KEYS);
        $off = $this->anAccountFor(country: 'KW', secrets: self::KEYS);
        $off->forceFill(['status' => false])->save();
        $stored = $this->allThatIsStored();
        $contexts = app(ComparesTheChoices::class)->invented(market: 'AE', company: $this->company->id, currency: 'AED');

        $found = app(CarriesOldAccountsOver::class)->look();
        self::assertSame($stored, $this->allThatIsStored(), 'It was only looked at.');
        self::assertSame([
            $plain->id => [],
            $keyless->id => ['say_whose_merchant_account_this_is', 'a_payment_needs_keys_this_account_does_not_hold'],
            $unused->id => ['no_payment_goes_through_this_account_today'],
            $off->id => ['this_merchant_account_is_switched_off'],
        ], array_column(array_map(static fn (OldAccount $one): array => [$one->accountId, $one->problems], $found), 1, 0));

        app(CarriesOldAccountsOver::class)->carryOver(by: 7);

        self::assertSame([$plain->id], PaymentAccountAssignment::query()->pluck('account_id')->all());
        foreach ($contexts as $context) {
            self::assertTrue(app(ComparesTheChoices::class)->compare($context)->isTheSame());
        }
        foreach ([$keyless, $unused, $off] as $account) {
            self::assertFalse($account->refresh()->isGovernedByAssignments());
        }
        self::assertNotContains($plain->id, array_column(app(CarriesOldAccountsOver::class)->look(), 'accountId'), 'Once is enough.');
    }

    public function test_an_account_that_would_be_chosen_otherwise_than_today_is_named_and_left(): void
    {
        $account = $this->anAccountFor(country: 'AE', secrets: self::KEYS);
        $account->forceFill([
            'legal_entity_id' => $this->company->id,
            'agreed_currencies' => ['AED' => ['minimum' => '50', 'maximum' => null, 'confirmed_by' => 'A made-up person', 'confirmed_on' => '2026-12-31', 'reference' => null]],
        ])->save();

        $found = app(CarriesOldAccountsOver::class)->carryOver(by: 7)[0];

        self::assertSame([['another_choice_would_be_made_than_today'], [self::PAYMOB . ': offered']], [$found->problems, $found->differences]);
        self::assertSame(0, PaymentAccountAssignment::query()->count() + PaymentGatewayMove::query()->count());
        self::assertFalse($account->refresh()->isGovernedByAssignments());
    }

    private function asked(): MoveAsked
    {
        return new MoveAsked(gateway: self::PAYMOB, market: 'AE', owner: $this->company->id);
    }

    private function moves(): MovesAGateway
    {
        return app(MovesAGateway::class);
    }

    /** @return array<string, string> */
    private function allThatIsStored(): array
    {
        $tables = ['payment_gateway_accounts', 'payment_account_assignments', 'payment_gateway_offers', 'payment_gateway_moves', 'payment_settings_versions', 'payment_attempts'];

        return array_combine($tables, array_map(static fn (string $table): string => DB::table($table)->orderBy('id')->get()->toJson(), $tables));
    }

    /** @return array<string, mixed> */
    private function withoutDates(PaymentGatewayAccount $account): array
    {
        return array_diff_key($account->refresh()->getAttributes(), array_flip(['updated_at', 'verified_at', 'verified_by']));
    }
}
