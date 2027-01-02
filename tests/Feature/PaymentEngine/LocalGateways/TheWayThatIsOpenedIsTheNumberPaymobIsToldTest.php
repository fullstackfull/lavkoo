<?php

namespace Tests\Feature\PaymentEngine\LocalGateways;

use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Exceptions\PaymentIsStillDecidedException;
use App\Exceptions\PaymentSettingsRefusedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAccountWay;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Attempts\AsksTheProvider;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\Contracts\ListsWaysToPay;
use App\Services\Payments\Engine\Data\Attempt;
use App\Services\Payments\Engine\Data\ChosenWay;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\RoutingOffer;
use App\Services\Payments\Engine\Data\ShownToPay;
use App\Services\Payments\Engine\Routing\PlanMark;
use App\Services\Payments\Engine\Routing\WhatNobodyCanEnd;
use App\Services\Payments\Engine\Settings\SettingsDocument;
use App\Services\Payments\Engine\Settings\SettingsProblem;
use App\Services\Payments\Engine\Settings\SettingsVersions;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Payments\Local\Paymob\PaymobConnector;
use App\Services\Payments\Local\Paymob\PaymobWay;
use DomainException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Illuminate\Support\Facades\Http;
use Tests\Support\Payments\OpensLocalAccounts;
use Tests\Support\Payments\SimulatedPaymob;
use Tests\Support\Payments\WalksALocalPayment;

/** From the way a shop opens to the number Paymob is told and the money given back, through the engine, with Saudi Arabia beside Egypt. */
final class TheWayThatIsOpenedIsTheNumberPaymobIsToldTest extends PaymentEngineTestCase
{
    use OpensLocalAccounts;
    use WalksALocalPayment;

    private SimulatedPaymob $paymob;

    private PaymentGatewayAccount $egypt;

    private int $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connectors(app(PaymobConnector::class));
        $this->paymob = SimulatedPaymob::open();
        Http::preventStrayRequests();
        $keys = static fn (string $at): array => ['public_key' => "{$at}_pk_test_1", 'secret_key' => "{$at}_sk_test_1", 'api_key' => "api-$at", 'hmac' => "hmac-$at"];
        $numbers = array_combine(array_column(PaymobWay::cases(), 'value'), array_map(self::numberOf(...), PaymobWay::cases()));
        $this->paymob->merchant('501', 'https://accept.paymob.com', 'egy_sk_test_1', 'api-egy', 'hmac-egy', array_fill_keys(array_values($numbers), ['currency' => 'EGP', 'live' => false]));
        $this->paymob->merchant('601', 'https://ksa.paymob.com', 'sau_sk_test_1', 'api-sau', 'hmac-sau', [31 => ['currency' => 'SAR', 'live' => false]]);
        $this->paymob->bankPlans = [self::numberOf(PaymobWay::BANK_INSTALMENTS) => [125050 => [
            ['bank_name' => 'NBE', 'installment_plans' => [['id' => 123, 'tenure' => 12, 'installment_amount' => 10421]]],
        ]]];
        $this->egypt = $this->aLocalShop('EG', 'EGP', PaymobConnector::KEY, '501', [...$keys('egy'), ...array_map(strval(...), $numbers)], ['region' => 'egypt'], array_values(array_filter(
            app(PaymobConnector::class)->describe()->methods,
            static fn (PaymentMethodKind $kind): bool => $kind !== PaymentMethodKind::HOSTED_PAGE,
        )));
        $this->aLocalShop('SA', 'SAR', PaymobConnector::KEY, '601', [...$keys('sau'), 'integration_id' => '31'], ['region' => 'saudi_arabia']);
        $this->order = $this->anOrderOf('EG', (int) $this->egypt->legal_entity_id, 1250.50);
    }

    /** @return array<string, array{PaymobWay}> */
    public static function waysOfEgypt(): array
    {
        $ways = array_filter(PaymobWay::cases(), static fn (PaymobWay $way): bool => $way !== PaymobWay::GOOGLE_PAY);

        return array_combine(array_column($ways, 'name'), array_map(static fn (PaymobWay $way): array => [$way], $ways));
    }

    #[DataProvider('waysOfEgypt')]
    public function test_the_way_a_shop_opens_is_the_number_paymob_is_told(PaymobWay $way): void
    {
        $this->opens($way, ['integration' => (string) self::numberOf($way)]);
        $this->assertSame([$this->nameOf($way)], $this->listed());

        $attempt = $this->started($this->begun($way));
        $saudi = $this->started($this->aPaymobAttempt('SA', 'SAR', 90));

        $sent = $this->paymob->intentions[$attempt->id];
        $this->assertSame([[self::numberOf($way)], 125050, 'EGP'], [$sent['payment_methods'], $sent['amount'], $sent['currency']]);
        $this->assertSame((string) self::numberOf($way), $attempt->route->way->integration);
        $this->assertSame([[31], 9000], [$this->paymob->intentions[$saudi->id]['payment_methods'], $this->paymob->intentions[$saudi->id]['amount']]);

        $paid = [$this->paymob->pay($attempt->id), $this->paymob->pay($saudi->id)];
        $this->comesBack($attempt);
        $this->comesBack($saudi);
        $this->assertSettledOnce($attempt, (string) $paid[0]);
        $this->assertSettledOnce($saudi, (string) $paid[1]);
        $this->assertSame((string) self::numberOf($way), $this->rowOf($attempt)->toAttempt()->kept[PaymobConnector::KEPT_NUMBER_USED]);
    }

    public function test_a_way_the_shop_did_not_open_is_not_begun(): void
    {
        $this->opens(PaymobWay::VALU);

        $this->expectException(PaymentWayNotOfferedException::class);
        $this->begun(PaymobWay::FORSA);
    }

    public function test_why_a_way_cannot_be_opened_is_told_before_it_is(): void
    {
        app(MerchantAccounts::class)->renewKeys(account: $this->egypt, secrets: ['integration_id_valu' => 'USD 901']);
        $account = app(MerchantAccounts::class)->open(account: $this->egypt->refresh());
        $wallet = new ChosenWay(PaymentMethodKind::MOBILE_WALLET);
        $page = new ChosenWay(PaymentMethodKind::HOSTED_PAGE);

        $this->assertSame([
            'pay_later:valu' => 'paymob_has_no_number_for_this_way_in_this_currency',
            'pay_later:forsa' => 'paymob_number_of_this_way_is_not_the_one_on_the_account',
            'google_pay' => 'paymob_does_not_have_this_way_at_this_account',
            'pay_later:octo' => 'paymob_does_not_have_this_way_at_this_account',
            'hosted_page' => 'paymob_page_would_show_a_way_this_shop_closed',
        ], app(PaymobConnector::class)->whyNotOpen(account: $account, currency: 'EGP', closed: [$wallet], open: [
            new ChosenWay(PaymentMethodKind::CARD),
            new ChosenWay(PaymentMethodKind::BANK_INSTALMENTS),
            new ChosenWay(PaymentMethodKind::PAY_LATER, 'sympl', integration: (string) self::numberOf(PaymobWay::SYMPL)),
            new ChosenWay(PaymentMethodKind::PAY_LATER, 'valu'),
            new ChosenWay(PaymentMethodKind::PAY_LATER, 'forsa', integration: '100'),
            new ChosenWay(PaymentMethodKind::GOOGLE_PAY),
            new ChosenWay(PaymentMethodKind::PAY_LATER, 'octo'),
            $page,
        ]));
        $this->assertSame([], app(PaymobConnector::class)->whyNotOpen(account: $account, currency: 'EGP', open: [$page, $wallet]));
        $this->assertSame([], $this->paymob->asked, 'Nobody is called for it.');
    }

    /** @return array<string, array{array<string, mixed>, ?string}> */
    public static function rowsOfASetting(): array
    {
        return [
            'a lender with a number' => [['kind' => 'pay_later', 'programme' => 'forsa'], null],
            'a lender without one' => [['kind' => 'pay_later', 'programme' => 'valu'], 'paymob_has_no_number_for_this_way_in_this_currency'],
            'the number of another lender' => [['kind' => 'pay_later', 'programme' => 'forsa', 'integration' => '100'], 'paymob_number_of_this_way_is_not_the_one_on_the_account'],
            'Google Pay' => [['kind' => 'google_pay'], 'paymob_does_not_have_this_way_at_this_account'],
            'a code of Fawry' => [['kind' => 'pay_code', 'programme' => 'fawry'], 'paymob_does_not_have_this_way_at_this_account'],
        ];
    }

    /** @param array<string, mixed> $row */
    #[DataProvider('rowsOfASetting')]
    public function test_a_way_without_its_number_is_refused_at_publishing_with_the_reason(array $row, ?string $why): void
    {
        app(MerchantAccounts::class)->renewKeys(account: $this->egypt, secrets: ['integration_id_valu' => 'USD 901']);
        $document = app(SettingsDocument::class)->inForce();
        $document['ways'] = [['account_id' => $this->egypt->id, 'market' => 'EG', 'company_id' => $this->egypt->legal_entity_id, 'currency' => 'EGP', 'programme' => '', 'plan' => '', 'pays' => true, 'shows' => true, ...$row]];
        $refused = [];

        try {
            app(SettingsVersions::class)->draft(by: 1, document: $document);
        } catch (PaymentSettingsRefusedException $exception) {
            $refused = array_map(static fn (SettingsProblem $one): array => [$one->words, $one->rows], $exception->problems);
        }

        // The assignment of Saudi Arabia stands in the same document and is refused nothing.
        $this->assertSame($why === null ? [] : [[$why, ['ways.0']]], $refused);
        $this->assertSame([], $this->paymob->asked);
    }

    public function test_the_number_is_filled_in_from_the_account_and_one_it_lost_starts_nothing(): void
    {
        $this->opens(PaymobWay::VALU);
        $this->assertSame((string) self::numberOf(PaymobWay::VALU), $this->begun(PaymobWay::VALU)->route->way->integration);

        app(MerchantAccounts::class)->renewKeys(account: $this->egypt->refresh(), secrets: ['integration_id_valu' => 'USD 901']);
        $this->order = $this->anOrderOf('EG', (int) $this->egypt->legal_entity_id, 1250.50);
        $this->expectException(PaymentWayNotOfferedException::class);
        $this->begun(PaymobWay::VALU);
    }

    public function test_a_link_is_made_once_through_the_engine_and_ended_before_another_way_opens(): void
    {
        $this->opens(PaymobWay::VALU);
        $this->opens(PaymobWay::CARD);
        $link = $this->begun(PaymobWay::VALU);
        $endsAt = now()->addHour()->startOfSecond();

        foreach (range(1, 2) as $ignored) {
            app(AsksTheProvider::class)->startAsALink(attemptId: $link->id, endsAt: $endsAt, notifyAt: '');
        }
        $this->assertSame([1, [self::numberOf(PaymobWay::VALU)], 125050], [count($this->paymob->links), $this->paymob->links[$link->id]['payment_methods'], $this->paymob->links[$link->id]['amount']]);
        $this->assertSame([PaymentState::WAITING, ShownToPay::LINK], [$this->rowOf($link)->state, $this->rowOf($link)->toAttempt()->shown->as]);

        $card = $this->started($this->begun(PaymobWay::CARD));
        $this->assertSame([PaymentState::CANCELLED, true, PaymentState::WAITING], [$this->rowOf($link)->state, $this->paymob->links[$link->id]['ended'], $card->state]);
    }

    public function test_an_account_is_asked_only_for_the_numbers_of_its_region(): void
    {
        $asked = static fn (string $region): array => array_values(array_intersect(
            array_column(PaymobWay::cases(), 'value'),
            array_column(array_filter(app(PaymobConnector::class)->describe()->fields, static fn (CredentialField $field): bool => $field->isOf(region: $region)), 'name'),
        ));

        $this->assertSame(['integration_id', 'integration_id_wallet', 'integration_id_apple_pay'], $asked('saudi_arabia'));
        $this->assertSame(['integration_id', 'integration_id_apple_pay', 'integration_id_google_pay'], $asked('uae'));
        $this->assertSame(array_values(array_diff(array_column(PaymobWay::cases(), 'value'), ['integration_id_google_pay'])), $asked('egypt'));
    }

    public function test_the_plan_of_a_bank_is_asked_for_again_and_goes_with_the_payment(): void
    {
        $this->opens(PaymobWay::BANK_INSTALMENTS);

        $attempt = $this->started($this->begun(PaymobWay::BANK_INSTALMENTS, $this->planOf('123')));
        $this->assertSame([[self::numberOf(PaymobWay::BANK_INSTALMENTS)], 123], [$this->paymob->intentions[$attempt->id]['payment_methods'], $this->paymob->intentions[$attempt->id]['pre_selected_plan']]);
    }

    public function test_a_plan_that_is_gone_ends_the_payment_and_one_nobody_confirms_may_be_tried_again(): void
    {
        $this->opens(PaymobWay::BANK_INSTALMENTS);
        $gone = $this->started($this->begun(PaymobWay::BANK_INSTALMENTS, $this->planOf('999')));
        $this->assertSame([PaymentState::FAILED, []], [$gone->state, $this->paymob->intentions]);

        $plans = $this->paymob->bankPlans;
        $this->paymob->bankPlans = null;
        $unheard = $this->started($this->begun(PaymobWay::BANK_INSTALMENTS, $this->planOf('123')));
        $this->assertSame([PaymentState::CREATED, []], [$unheard->state, $this->paymob->intentions]);

        $this->paymob->bankPlans = $plans;
        $this->assertSame(PaymentState::WAITING, $this->started($unheard)->state);
    }

    public function test_a_kiosk_holds_the_next_way_back_because_nothing_says_its_number_has_ended(): void
    {
        $this->opens(PaymobWay::KIOSK);
        $this->opens(PaymobWay::CARD);
        $kiosk = $this->started($this->begun(PaymobWay::KIOSK));

        try {
            $this->started($this->begun(PaymobWay::CARD));
            $this->fail('A second payment was opened beside a number that can still be paid.');
        } catch (PaymentIsStillDecidedException $refusal) {
            $this->assertSame($kiosk->id, $refusal->attemptId);
        }
        $this->assertCount(1, $this->paymob->intentions);
    }

    public function test_only_a_kiosk_is_said_to_stay_open_before_it_is_chosen(): void
    {
        $nobodyEnds = app(WhatNobodyCanEnd::class);
        $staysOpen = array_filter(
            PaymobWay::cases(),
            static fn (PaymobWay $way): bool => $nobodyEnds->is(gateway: PaymobConnector::KEY, way: new ChosenWay(kind: $way->kind(), programme: $way->programme())),
        );

        $this->assertSame([PaymobWay::KIOSK], array_values($staysOpen));
    }

    public function test_a_customer_who_left_the_card_page_may_choose_another_way_until_the_card_paid(): void
    {
        $this->opens(PaymobWay::CARD);
        $this->opens(PaymobWay::VALU);
        $card = $this->started($this->begun(PaymobWay::CARD));
        $valu = $this->started($this->begun(PaymobWay::VALU));
        $this->assertSame([self::numberOf(PaymobWay::VALU)], $this->paymob->intentions[$valu->id]['payment_methods']);

        $this->paymob->pay($card->id);
        try {
            $this->begun(PaymobWay::VALU);
            $this->fail('What was paid by card was to be paid again.');
        } catch (PaymentIsStillDecidedException $refusal) {
            $this->assertSame([$card->id, true], [$refusal->attemptId, $refusal->isTaken]);
        }
    }

    /** @return array<string, array{PaymobWay, string, string}> */
    public static function whatIsNotGivenBack(): array
    {
        return [
            'a part through Premium' => [PaymobWay::PREMIUM, '100', 'this_gateway_gives_back_the_whole_payment_only'],
            'a part through Seven' => [PaymobWay::SEVEN, '100', 'this_gateway_gives_back_the_whole_payment_only'],
            'the whole of a kiosk' => [PaymobWay::KIOSK, '1250.50', 'money_paid_this_way_does_not_go_back_through_the_gateway'],
        ];
    }

    #[DataProvider('whatIsNotGivenBack')]
    public function test_what_paymob_cannot_give_back_becomes_a_claim_and_never_the_whole(PaymobWay $way, string $amount, string $why): void
    {
        $this->opens($way);
        $attempt = $this->started($this->begun($way));
        $this->paymob->pay($attempt->id);
        $this->comesBack($attempt);
        $asked = new RefundAsked(attempt: $this->rowOf($attempt), amount: $amount, askedAs: 'desk-1', by: 9);
        $before = count($this->paymob->asked);

        try {
            app(GivesMoneyBack::class)->ask($asked);
            $this->fail('It was sent.');
        } catch (DomainException $refusal) {
            $this->assertSame($why, $refusal->getMessage());
        }
        $claim = app(GivesMoneyBack::class)->claim(new RefundAsked(attempt: $this->rowOf($attempt), amount: $amount, askedAs: 'desk-2', by: 9));

        $this->assertSame(RefundState::CLAIMED, $claim->state);
        $this->assertSame([0, $before], [bccomp('1250.50', app(GivesMoneyBack::class)->left($this->rowOf($attempt)), 2), count($this->paymob->asked)], 'Nothing went back and Paymob was asked nothing.');
    }

    public function test_the_whole_of_premium_and_a_part_of_valu_go_back(): void
    {
        foreach ([[PaymobWay::PREMIUM, '1250.50', 125050], [PaymobWay::VALU, '100', 10000]] as [$way, $amount, $units]) {
            $this->order = $this->anOrderOf('EG', (int) $this->egypt->legal_entity_id, 1250.50);
            $this->opens($way);
            $attempt = $this->started($this->begun($way));
            $this->paymob->pay($attempt->id);
            $this->comesBack($attempt);

            $given = app(GivesMoneyBack::class)->ask(new RefundAsked(attempt: $this->rowOf($attempt), amount: $amount, askedAs: 'desk-' . $way->name, by: 9));
            $this->assertSame([RefundState::GIVEN_BACK, $units], [$given->state, $given->units]);
        }
    }

    private static function numberOf(PaymobWay $way): int
    {
        return 100 + array_search($way, PaymobWay::cases(), true);
    }

    private function nameOf(PaymobWay $way): string
    {
        return ChosenWay::nameOf(kind: $way->kind()->value, programme: $way->programme());
    }

    /** @param array<string, mixed> $more */
    private function opens(PaymobWay $way, array $more = []): void
    {
        PaymentAccountWay::query()->create([
            'account_id' => $this->egypt->id, 'market' => 'EG', 'company_id' => $this->egypt->legal_entity_id, 'currency' => 'EGP',
            'kind' => $way->kind()->value, 'programme' => (string) $way->programme(), 'pays' => true, 'shows' => true, ...$more,
        ]);
    }

    /** @return list<string> */
    private function listed(): array
    {
        $context = $this->aContext(market: 'EG', company: (int) $this->egypt->legal_entity_id, currency: 'EGP', amount: '1250.50');

        return array_map(static fn (RoutingOffer $offer): ?string => $offer->way?->name(), app(ListsWaysToPay::class)->list($context)->offers);
    }

    private function begun(PaymobWay $way, ?string $plan = null): Attempt
    {
        $payment = $this->aPaymentFor(currency: 'EGP', amount: 1250.50, order: $this->order, gateway: PaymobConnector::KEY);
        $payment->payer_information = json_encode(['name' => 'Mona Said', 'email' => 'mona@example.test', 'phone' => '+201001234567']);
        $payment->additional_data = json_encode([...json_decode($payment->additional_data, true), StartsAPayment::WAY => array_filter(['kind' => $way->kind()->value, 'programme' => $way->programme(), 'plan' => $plan])]);
        $this->inStorefront('EG', static fn (): string => app(StartsAPayment::class)->begin(payment: $payment));

        return PaymentAttempt::query()->where('payment_request_id', $payment->id)->firstOrFail()->toAttempt();
    }

    /** The plan as the shop hands it to the customer. */
    private function planOf(string $plan): string
    {
        return app(PlanMark::class)->onto(
            plan: $plan,
            accountId: $this->egypt->id,
            context: $this->aContext(market: 'EG', company: (int) $this->egypt->legal_entity_id, currency: 'EGP', amount: '1250.50'),
            way: new ChosenWay(PaymentMethodKind::BANK_INSTALMENTS),
        );
    }
}
