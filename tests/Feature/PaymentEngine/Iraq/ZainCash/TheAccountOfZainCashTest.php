<?php

namespace Tests\Feature\PaymentEngine\Iraq\ZainCash;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentCapability;
use App\Enums\Payments\PaymentMethodKind;
use App\Enums\Payments\PaymentState;
use App\Models\PaymentGatewayMove;
use App\Models\PaymentGatewayOffer;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\AmountNotExact;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ProviderAnswer;
use App\Services\Payments\Iraq\ZainCash\ZainCashConnector;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Payments\SimulatedZainCash;

/** What an account of ZainCash is checked with, where it is shown and which of the two hosts it reaches. Against a simulator alone. */
final class TheAccountOfZainCashTest extends ZainCashTestCase
{
    public function test_while_it_is_off_it_is_shown_to_nobody_and_hears_nothing(): void
    {
        $context = $this->aContext(market: 'IQ', company: $this->account->legal_entity_id, currency: 'IQD', amount: '25000');
        // No row has to move it from an older page, because it never had one.
        PaymentGatewayMove::query()->delete();
        $this->assertSame(['zaincash'], $this->offered($this->decide($context)));

        PaymentGatewayOffer::query()->where('gateway', 'zaincash')->update(['is_on' => false]);
        $this->assertSame([], $this->offered($this->decide($context)));
        $this->assertSame([], $this->zain->asked);
    }

    public function test_an_amount_with_a_fraction_is_not_offered_and_says_why(): void
    {
        $decision = $this->decide($this->aContext(market: 'IQ', company: $this->account->legal_entity_id, currency: 'IQD', amount: '25000.250'));

        $this->assertSame([], $this->offered($decision));
        $this->assertContains(ExclusionReason::AMOUNT_NOT_EXACT->value, $this->reasons($decision));
        $this->assertSame([], $this->zain->asked);
    }

    public function test_dinars_are_counted_whole_and_never_multiplied(): void
    {
        $zain = app(ZainCashConnector::class);
        $this->assertSame([25000, 25000], [$zain->amount(amount: '25000', currency: 'IQD')->units, $zain->amount(amount: '25000.000', currency: 'IQD')->units]);
        foreach ([['25000.001', 'IQD'], ['25000', 'USD']] as [$amount, $currency]) {
            try {
                $zain->amount(amount: $amount, currency: $currency);
                $this->fail("$amount $currency was taken.");
            } catch (AmountNotExact) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_it_says_what_it_cannot_do_and_offers_no_instalments(): void
    {
        $zain = app(ZainCashConnector::class)->describe();

        $this->assertSame([PaymentMethodKind::HOSTED_PAGE, PaymentMethodKind::MOBILE_WALLET], $zain->methods);
        $this->assertSame([false, false], [$zain->can(PaymentCapability::FIND_BY_OUR_REFERENCE), $zain->can(PaymentCapability::CANCEL)]);
    }

    public function test_the_check_asks_for_a_token_alone_and_knows_wrong_keys_and_missing_rights(): void
    {
        $accounts = app(MerchantAccounts::class);
        $good = $accounts->check(account: $this->account);
        $this->assertSame([true, true, 'zaincash_check_answered'], [$good->asked, $good->passed, $good->words]);

        $wrong = $accounts->check(account: $this->account, secrets: ['client_secret' => 'another']);
        $this->assertSame([true, false, 'zaincash_check_refused'], [$wrong->asked, $wrong->passed, $wrong->words]);

        $this->zain->client('C-1', rights: ['payment:read', 'payment:write']);
        $this->assertSame('zaincash_check_rights_missing', $accounts->check(account: $this->account)->words);

        $this->zain->loseTheAnswerTo('token');
        $this->assertSame('zaincash_check_no_clear_answer', $accounts->check(account: $this->account)->words);
        $this->assertSame([], $this->zain->calls());
    }

    #[DataProvider('liveAddresses')]
    public function test_a_live_account_reaches_the_host_it_was_given_and_never_the_one_for_tests(string $written, ?string $host): void
    {
        $check = app(ZainCashConnector::class)->check(account: $this->anAccount('live', [...$this->zain->client('C-L', live: true), 'base_url' => $written]));

        $this->assertSame($host === null ? [] : [$host], array_column($this->zain->asked, 'host'));
        $this->assertSame($host === null ? 'zaincash_check_live_address_missing' : 'zaincash_check_answered', $check->words);
    }

    public static function liveAddresses(): array
    {
        return [
            'as it was given' => ['https://' . SimulatedZainCash::LIVE_HOST . '/', SimulatedZainCash::LIVE_HOST],
            'the host alone' => [SimulatedZainCash::LIVE_HOST, SimulatedZainCash::LIVE_HOST],
            'nothing' => ['', null],
            'the host for tests' => ['https://' . SimulatedZainCash::TEST_HOST, null],
            'somebody else' => ['https://zaincash.iq.example.test', null],
            'a name that only ends alike' => ['https://notzaincash.iq', null],
            'without a lock' => ['http://' . SimulatedZainCash::LIVE_HOST, null],
        ];
    }

    public function test_a_test_account_reaches_the_host_for_tests_whatever_is_written_on_it(): void
    {
        app(ZainCashConnector::class)->check(account: $this->anAccount('test', [...$this->zain->client('C-5'), 'base_url' => 'https://' . SimulatedZainCash::LIVE_HOST]));

        $this->assertSame([SimulatedZainCash::TEST_HOST], array_column($this->zain->asked, 'host'));
    }

    public function test_an_attempt_is_never_taken_to_another_account_or_environment(): void
    {
        $attempt = $this->opened();
        foreach ([['live', $attempt->route->accountId, 'not_sent_another_environment'], ['test', 999, 'not_sent_another_account']] as [$environment, $id, $why]) {
            $answer = app(ZainCashConnector::class)->start(
                account: $this->anAccount($environment, $this->zain->client('C-1', live: $environment === 'live'), $id),
                attempt: $attempt,
                returnTo: 'https://shop.example.test/back',
                notifyAt: '',
            );
            $this->assertEquals(new ProviderAnswer(state: PaymentState::FAILED, said: $why), $answer);
        }
        $this->assertSame([], $this->zain->asked);
    }

    /** @param array<string, string> $fields */
    private function anAccount(string $environment, array $fields, int $id = 1): AccountInUse
    {
        return new AccountInUse(id: $id, gateway: 'zaincash', environment: $environment, region: null, externalMerchant: null, credentials: $fields);
    }
}
