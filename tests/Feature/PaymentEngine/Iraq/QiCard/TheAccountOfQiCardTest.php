<?php

namespace Tests\Feature\PaymentEngine\Iraq\QiCard;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentGatewayMove;
use App\Models\PaymentGatewayOffer;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Iraq\QiCard\QiCardConnector;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\SimulatedQiCard;

/** What an account of Qi Card is checked with, where it is shown and which of the two hosts it reaches. Against a simulator alone. */
final class TheAccountOfQiCardTest extends QiCardTestCase
{
    public function test_while_it_is_off_it_is_shown_to_nobody_and_hears_nothing(): void
    {
        $context = $this->aContext(market: 'IQ', company: $this->account->legal_entity_id, currency: 'IQD', amount: '25000');
        // No row has to move it from an older page, because it never had one.
        PaymentGatewayMove::query()->delete();
        $this->assertSame(['qi_card'], $this->offered($this->decide($context)));

        PaymentGatewayOffer::query()->where('gateway', 'qi_card')->update(['is_on' => false]);
        $this->assertSame([], $this->offered($this->decide($context)));
        $this->assertSame([], $this->qi->asked);
    }

    public function test_an_amount_with_a_fraction_is_not_offered_and_says_why(): void
    {
        $decision = $this->decide($this->aContext(market: 'IQ', company: $this->account->legal_entity_id, currency: 'IQD', amount: '25000.250'));

        $this->assertSame([], $this->offered($decision));
        $this->assertContains(ExclusionReason::AMOUNT_NOT_EXACT->value, $this->reasons($decision));
        $this->assertSame([], $this->qi->asked);
    }

    public function test_dinars_are_counted_whole_and_never_multiplied(): void
    {
        $qi = app(QiCardConnector::class);
        foreach (['25000' => 25000, '25000.000' => 25000, '1' => 1] as $amount => $units) {
            $this->assertSame($units, $qi->amount(amount: (string) $amount, currency: 'IQD')->units);
        }
        foreach ([['25000.001', 'IQD'], ['0.5', 'IQD'], ['25000', 'USD']] as [$amount, $currency]) {
            try {
                $qi->amount(amount: $amount, currency: $currency);
                $this->fail("$amount $currency was taken.");
            } catch (AmountNotExact) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_it_declares_no_instalments_and_no_way_of_superqi(): void
    {
        $this->assertSame([PaymentMethodKind::HOSTED_PAGE, PaymentMethodKind::CARD], app(QiCardConnector::class)->describe()->methods);
    }

    public function test_the_check_makes_no_payment_and_knows_wrong_keys(): void
    {
        $accounts = app(MerchantAccounts::class);
        $good = $accounts->check(account: $this->account);
        $this->assertSame([true, true, 'qi_card_check_answered', 'T-1'], [$good->asked, $good->passed, $good->words, $good->externalMerchant]);

        $wrong = $accounts->check(account: $this->account, secrets: ['api_password' => 'another']);
        $this->assertSame([true, false, 'qi_card_check_refused'], [$wrong->asked, $wrong->passed, $wrong->words]);
        $this->assertSame([['find', 'find'], []], [$this->qi->calls(), $this->qi->payments]);

        $this->qi->loseTheAnswerTo('find');
        $this->assertSame('qi_card_check_no_clear_answer', $accounts->check(account: $this->account)->words);
    }

    #[DataProvider('liveAddresses')]
    public function test_a_live_account_reaches_the_host_of_its_contract_and_never_the_one_for_tests(string $written, ?string $host): void
    {
        $fields = [...$this->qi->terminal('T-L', live: true), 'base_url' => $written];
        $check = app(QiCardConnector::class)->check(account: $this->anAccount('live', $fields));

        $this->assertSame($host !== null, $check->asked);
        $this->assertSame($host === null ? [] : [$host], array_column($this->qi->asked, 'host'));
        $this->assertSame($host === null ? 'qi_card_check_live_address_missing' : 'qi_card_check_answered', $check->words);
    }

    public static function liveAddresses(): array
    {
        return [
            'as the contract writes it' => ['https://' . SimulatedQiCard::LIVE_HOST . '/api/v1', SimulatedQiCard::LIVE_HOST],
            'the host alone' => [SimulatedQiCard::LIVE_HOST, SimulatedQiCard::LIVE_HOST],
            'nothing' => ['', null],
            'the host for tests' => ['https://' . SimulatedQiCard::TEST_HOST . '/api/v1', null],
            'somebody else' => ['https://qi.iq.example.test', null],
            'a name that only ends alike' => ['https://notqi.iq', null],
            'without a lock' => ['http://' . SimulatedQiCard::LIVE_HOST, null],
            'another door of the host' => ['https://' . SimulatedQiCard::LIVE_HOST . ':8443', null],
            'a name before the host' => ['https://someone@' . SimulatedQiCard::LIVE_HOST, null],
        ];
    }

    public function test_a_test_account_reaches_the_host_for_tests_whatever_is_written_on_it(): void
    {
        app(QiCardConnector::class)->check(account: $this->anAccount('test', [...$this->qi->terminal('T-5'), 'base_url' => 'https://' . SimulatedQiCard::LIVE_HOST]));

        $this->assertSame([SimulatedQiCard::TEST_HOST], array_column($this->qi->asked, 'host'));
    }

    public function test_an_attempt_is_never_taken_to_another_account_or_environment(): void
    {
        $attempt = $this->opened();
        $asked = fn (string $environment, int $id): ProviderAnswer => app(QiCardConnector::class)->start(
            account: $this->anAccount($environment, [...$this->qi->terminal('T-1', live: $environment === 'live')], $id),
            attempt: $attempt,
            returnTo: 'https://shop.example.test/back',
            notifyAt: '',
        );

        foreach ([['live', $attempt->route->accountId, 'not_sent_another_environment'], ['test', 999, 'not_sent_another_account']] as [$environment, $id, $why]) {
            $this->assertEquals(new ProviderAnswer(state: PaymentState::FAILED, said: $why), $asked($environment, $id));
        }
        $this->assertSame([], $this->qi->asked);
    }

    /** @param array<string, string> $fields */
    private function anAccount(string $environment, array $fields, int $id = 1): AccountInUse
    {
        return new AccountInUse(id: $id, gateway: 'qi_card', environment: $environment, region: null, externalMerchant: null, credentials: $fields);
    }
}
