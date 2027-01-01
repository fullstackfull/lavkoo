<?php

namespace Tests\Feature\PaymentEngine\PayLater;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentChannel;
use App\Enums\Payments\PaymentMethodKind;
use App\Models\BnplPaymentAttempt;
use App\Models\LegalEntity;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayOffer;
use App\Services\Payments\Bnpl\BnplMode;
use App\Services\Payments\Bnpl\Providers\TabbyRegion;
use App\Services\Payments\Bnpl\Providers\TamaraCountry;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;
use Tests\Support\Payments\BuildsAPayLaterShop;

/** The table of 11.5, on the simulators: which contract an order goes to is a matter of settings, and no payment ever leaves the contract it began with. */
class EveryContractIsKeptToItsOwnTest extends ApiAddressTestCase
{
    use BuildsAPayLaterShop;
    use BuildsAuditLogTable;
    use BuildsOrderCurrencySurfaces;
    use BuildsOrderMoneyRowCurrency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePayLaterShop();
    }

    protected function tearDown(): void
    {
        $this->dropThePaymentEngineWorld();
        parent::tearDown();
    }

    /** @return array<string, array{string, string, string, string}> gateway, country of the contract, market, currency */
    public static function documented(): array
    {
        $rows = [];
        foreach (TabbyRegion::cases() as $region) {
            $rows["Tabby {$region->value}"] = ['tabby', $region->value, $region->value, $region->currency()];
        }
        foreach (TamaraCountry::cases() as $country) {
            $rows["Tamara {$country->value}"] = ['tamara', $country->value, $country->value, $country->currency()];
        }

        return $rows;
    }

    private function aContract(string $gateway, string $country, string $market, string $currency, array $instead = []): PaymentGatewayAccount
    {
        $company = $this->aCompanyIn($market);
        $account = $gateway === 'tabby' ? $this->aTabbyMerchant($company, $country) : $this->aTamaraMerchant($company, $country);
        $this->takes($account, $market, $company, $currency, $instead);

        return $account;
    }

    #[DataProvider('documented')]
    public function test_every_documented_country_is_served_by_settings_alone(string $gateway, string $country, string $market, string $currency): void
    {
        $account = $this->aContract($gateway, $country, $market, $currency);
        $attempt = $this->goesToTheProvider($gateway, $market);
        $promise = $this->isPromised($account, $attempt);

        $this->assertSame([$market, $currency, $account->id, 'authorised'], [$attempt->route->market, $attempt->route->currency, $attempt->route->accountId, $promise->status]);
        $this->assertSame(1, $this->ordersPlaced());
    }

    /** @return array<string, array{string, string, string, string}> every pair of a documented contract and a market whose money or country is another */
    public static function refused(): array
    {
        $rows = [];
        foreach (self::documented() as $name => [$gateway, $country, , $currency]) {
            foreach (['SA' => 'SAR', 'AE' => 'AED', 'KW' => 'KWD', 'BH' => 'BHD', 'OM' => 'OMR'] as $market => $charged) {
                if ($market !== $country && ($gateway === 'tabby' || $charged !== $currency)) {
                    $rows["{$name} for an order of {$market}"] = [$gateway, $country, $market, $currency];
                }
            }
        }

        return $rows;
    }

    #[DataProvider('refused')]
    public function test_a_contract_of_another_country_takes_no_order_of_this_market(string $gateway, string $country, string $market, string $currency): void
    {
        $this->aContract($gateway, $country, $market, $currency);

        $this->asksToPayLater($gateway, $market)->assertForbidden();

        $this->assertSame([0, []], [PaymentAttempt::query()->count(), [...$this->tabby->asked, ...$this->tamara->asked]], 'nobody was asked');
    }

    public function test_an_emirati_contract_serves_a_saudi_order_only_when_all_agree(): void
    {
        $saudi = $this->aCompanyIn('SA');
        $emirati = $this->aCompanyIn('AE');
        $account = $this->aTabbyMerchant($emirati, 'AE');
        $this->takes($account, 'SA', $saudi, 'SAR');

        $this->assertSame([ExclusionReason::ANOTHER_COMPANY->value], array_values($this->reasons($this->decide($this->aContext('SA', $saudi, 'SAR', gateway: 'tabby')))), 'the company that sells has no contract and no mandate');
        $this->asksToPayLater('tabby', 'SA')->assertForbidden();

        // Somebody writes the same merchant under the company that sells: the merchant's region is still the Emirates, and Tabby is not asked.
        PaymentGatewayAccount::query()->whereKey($account->id)->update(['legal_entity_id' => $saudi->id]);
        $this->asksToPayLater('tabby', 'SA')->assertOk();
        $attempt = PaymentAttempt::query()->sole();
        $this->get(route('payments.attempt.start', ['attempt' => $attempt->id]));
        $this->assertSame(['failed', 'not_sent_order_of_another_country', []], [
            $attempt->refresh()->state->value, DB::table('payment_attempt_events')->where('attempt_id', $attempt->id)->value('said'), $this->tabby->asked,
        ]);
    }

    public function test_two_contracts_for_one_market_are_told_apart_by_the_channel(): void
    {
        $company = $this->aCompanyIn('SA');
        $ofTheWeb = $this->aTabbyMerchant($company, 'SA', key: 'sk_test_web', code: 'shop_web');
        $ofTheApp = $this->aTabbyMerchant($company, 'SA', key: 'sk_test_app', code: 'shop_app');
        $this->takes($ofTheWeb, 'SA', $company, 'SAR', ['channels' => [PaymentChannel::WEB->value]]);
        $this->takes($ofTheApp, 'SA', $company, 'SAR', ['channels' => [PaymentChannel::ANDROID->value, PaymentChannel::IOS->value]]);

        $attempt = $this->goesToTheProvider('tabby', 'SA');

        $this->assertSame([$ofTheApp->id, 'shop_app', []], [$attempt->route->accountId, $this->tabby->payments[$attempt->providerReference]['merchant_code'], $this->tabby->hostsAskedWith('sk_test_web')]);
        $this->assertSame($ofTheWeb->id, $this->decide($this->aContext('SA', $company, 'SAR', gateway: 'tabby'))->offers[0]->accountId);
    }

    public function test_the_same_words_to_two_accounts_are_news_of_the_one_they_are_about(): void
    {
        $saudi = $this->aContract('tabby', 'SA', 'SA', 'SAR');
        $emirati = $this->aContract('tabby', 'AE', 'AE', 'AED');
        $attempt = $this->goesToTheProvider('tabby', 'SA');
        $this->tabby->agrees($attempt->id);

        $this->assertNull($this->notifies($emirati, $attempt), 'signed by the other account and sent to this one: it knows no such payment');
        $this->assertSame([0, []], [$this->ordersPlaced(), $this->tabby->hostsAskedWith('sk_test_of-ae')]);
        $this->assertNull($this->notifies($saudi, $attempt, secret: self::SAID_BETWEEN_US . 'AE'));

        $this->notifies($saudi, $attempt);
        $this->assertSame(1, $this->ordersPlaced());
    }

    #[DataProvider('documented')]
    public function test_an_old_payment_is_followed_taken_and_given_back_on_its_own_contract(string $gateway, string $country, string $market, string $currency): void
    {
        $old = $this->aContract($gateway, $country, $market, $currency);
        $attempt = $this->goesToTheProvider($gateway, $market);

        // While the customer is at the provider the shop signs another contract, closes the old one and takes the gateway off the page.
        $company = $this->aCompanyOf($old);
        $new = $gateway === 'tabby' ? $this->aTabbyMerchant($company, $country, key: 'sk_test_new', code: 'new') : $this->aTamaraMerchant($company, $country, key: 'new-token', code: 'new');
        DB::table('payment_account_assignments')->update(['is_on' => false]);
        $this->takes($new, $market, $company, $currency);
        app(MerchantAccounts::class)->switch(account: $old, on: false);
        PaymentGatewayOffer::query()->update(['is_on' => false]);

        $promise = $this->isPromised($old, $attempt);
        $this->openTheAdminPanel();
        $this->theOperatorAsks('capture', (string) $promise->requested_amount);
        $this->theOperatorAsks('refund', '10');

        $this->assertSame(['captured', 10.0, 'collected'], [$promise->refresh()->status, (float) $promise->refunded_amount, $this->rowOf($attempt)->state->value]);
        $this->assertSame([], ($gateway === 'tabby' ? $this->tabby : $this->tamara)->hostsAskedWith($gateway === 'tabby' ? 'sk_test_new' : 'new-token'));
        $this->asksToPayLater($gateway, $market)->assertForbidden();
    }

    public function test_a_test_key_never_reaches_a_live_payment(): void
    {
        $company = $this->aCompanyIn('SA');
        $account = $this->aTabbyMerchant($company, 'SA', environment: 'live', key: 'sk_test_by-mistake');
        $check = app(PaymentConnectors::class)->connector('tabby')->check(app(MerchantAccounts::class)->open(account: $account));
        $this->assertSame([false, 'paying_later_check_keys_of_another_environment'], [$check->passed, $check->words]);

        $this->takes($account, 'SA', $company, 'SAR');
        $this->asksToPayLater('tabby', 'SA')->assertOk();
        $this->get(route('payments.attempt.start', ['attempt' => PaymentAttempt::query()->sole()->id]));

        $this->assertSame(['failed', []], [PaymentAttempt::query()->sole()->state->value, $this->tabby->asked]);
    }

    public function test_a_test_account_serves_no_market_that_is_live(): void
    {
        $this->aContract('tamara', 'SA', 'SA', 'SAR');
        PaymentGatewayOffer::query()->update(['environment' => 'live']);

        $this->asksToPayLater('tamara', 'SA')->assertForbidden();
        $this->assertSame([], $this->tamara->asked);
    }

    #[DataProvider('bothWithLedger')]
    public function test_an_order_sent_to_another_country_is_not_the_contracts(string $gateway): void
    {
        $this->aContract($gateway, 'SA', 'SA', 'SAR');
        $this->asksToPayLater($gateway, 'SA', deliverTo: 'AE')->assertOk();
        $attempt = PaymentAttempt::query()->sole();
        $this->get(route('payments.attempt.start', ['attempt' => $attempt->id]));

        $this->assertSame(['failed', [], []], [$attempt->refresh()->state->value, $this->tabby->asked, $this->tamara->asked]);
    }

    /** @return array<string, array{string}> */
    public static function bothWithLedger(): array
    {
        return ['Tabby' => ['tabby'], 'Tamara' => ['tamara']];
    }

    public function test_an_order_that_is_paid_later_has_nothing_to_collect_at_the_door(): void
    {
        $account = $this->aContract('tamara', 'SA', 'SA', 'SAR');
        $this->isPromised($account, $this->goesToTheProvider('tamara', 'SA'));

        $order = DB::table('orders')->sole();
        $this->assertSame(['tamara', 'paid'], [$order->payment_method, $order->payment_status]);
        $this->assertSame(['authorised', null], [PaymentAttempt::query()->sole()->state->value, PaymentAttempt::query()->sole()->collected_at], 'and nothing says that the shop has its money');
    }

    public function test_a_lost_notification_is_made_up_for_by_asking(): void
    {
        $this->aContract('tabby', 'SA', 'SA', 'SAR');
        $attempt = $this->goesToTheProvider('tabby', 'SA');
        $this->tabby->agrees($attempt->id);
        $this->assertSame(0, $this->ordersPlaced());

        $this->travel(2)->hours();
        $this->artisan('payments:follow-up');

        $this->assertSame([1, 'authorised'], [$this->ordersPlaced(), BnplPaymentAttempt::query()->sole()->status]);
    }

    public function test_with_the_switch_off_neither_is_asked_or_shown_and_nothing_is_written(): void
    {
        $this->aContract('tabby', 'SA', 'SA', 'SAR');
        config(['gcc.payments.bnpl.mode' => BnplMode::OFF]);
        $this->theConnectorsAreRegistered();

        $this->asksToPayLater('tabby', 'SA')->assertUnprocessable();

        $this->assertSame([0, 0, []], [PaymentAttempt::query()->count(), BnplPaymentAttempt::query()->count(), $this->tabby->asked]);
    }

    private function aCompanyOf(PaymentGatewayAccount $account): LegalEntity
    {
        return LegalEntity::query()->findOrFail($account->legal_entity_id);
    }

    private function theOperatorAsks(string $operation, string $amount): void
    {
        $order = DB::table('orders')->sole()->id;
        $this->post("/admin/orders/pay-later/{$order}/{$operation}", ['request_key' => (string) Str::uuid(), 'amount' => $amount])->assertRedirect();
    }
}
