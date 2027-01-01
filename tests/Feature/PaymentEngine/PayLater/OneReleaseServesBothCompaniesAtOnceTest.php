<?php

namespace Tests\Feature\PaymentEngine\PayLater;

use App\Models\BnplPaymentAttempt;
use App\Models\PaymentAttempt;
use App\Services\Payments\Engine\StartsAPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsAuditLogTable;
use Tests\Support\BuildsOrderCurrencySurfaces;
use Tests\Support\BuildsOrderMoneyRowCurrency;
use Tests\Support\Payments\BuildsAPayLaterShop;

/** The first rows of the table of 11.5, on the simulators: a Saudi and an Emirati merchant of the same provider, in one release, each asked where it lives. */
class OneReleaseServesBothCompaniesAtOnceTest extends ApiAddressTestCase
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

    public function test_tabby_of_both_regions_is_asked_each_on_its_own_platform(): void
    {
        $accounts = [];
        foreach (['SA' => 'SAR', 'AE' => 'AED'] as $market => $currency) {
            $company = $this->aCompanyIn($market);
            $accounts[$market] = $this->aTabbyMerchant($company, $market);
            $this->takes($accounts[$market], $market, $company, $currency);
        }

        $attempts = array_map(fn (string $market) => $this->goesToTheProvider('tabby', $market), ['SA' => 'SA', 'AE' => 'AE']);
        foreach ($attempts as $market => $attempt) {
            $this->isPromised($accounts[$market], $attempt);
        }

        $this->assertSame(['api.tabby.sa'], $this->tabby->hostsAskedWith('sk_test_of-sa'));
        $this->assertSame(['api.tabby.ai'], $this->tabby->hostsAskedWith('sk_test_of-ae'));
        $this->assertSame([['SA', 'SAR', 'authorised', 'lavkoo_SA'], ['AE', 'AED', 'authorised', 'lavkoo_AE']], array_map(
            fn ($attempt): array => [$attempt->route->market, $attempt->route->currency, $this->rowOf($attempt)->state->value, $this->tabby->payments[$this->tabby->idOf($attempt->id)]['merchant_code']],
            array_values($attempts),
        ));
        $this->assertSame(2, $this->ordersPlaced());
    }

    public function test_tamara_of_both_countries_names_the_country_of_each_order(): void
    {
        foreach (['SA' => 'SAR', 'AE' => 'AED'] as $market => $currency) {
            $company = $this->aCompanyIn($market);
            $account = $this->aTamaraMerchant($company, $market);
            $this->takes($account, $market, $company, $currency);
            $attempt = $this->goesToTheProvider('tamara', $market);
            $this->isPromised($account, $attempt);

            $order = $this->tamara->orders[$this->tamara->idOf($attempt->id)];
            $this->assertSame([$market, $currency, 'authorised'], [$order['country_code'], $order['total_amount']['currency'], $order['status']]);
            $this->assertSame(['api-sandbox.tamara.co'], $this->tamara->hostsAskedWith("token-of-{$market}-test"));
        }
        $this->assertSame(2, $this->ordersPlaced());
    }

    /** @return array<string, array{string}> */
    public static function providers(): array
    {
        return ['Tabby' => ['tabby'], 'Tamara' => ['tamara']];
    }

    #[DataProvider('providers')]
    public function test_a_promise_places_one_order_and_the_money_is_whole_only_when_all_of_it_was_taken(string $gateway): void
    {
        $company = $this->aCompanyIn('SA');
        $account = $gateway === 'tabby' ? $this->aTabbyMerchant($company, 'SA') : $this->aTamaraMerchant($company, 'SA');
        $this->takes($account, 'SA', $company, 'SAR');
        $attempt = $this->goesToTheProvider($gateway, 'SA');

        $this->get(route(StartsAPayment::RETURN, ['attempt' => $attempt->id]));
        $this->assertSame([0, 0], [$this->ordersPlaced(), BnplPaymentAttempt::query()->count()], 'the customer came back without a yes');

        $promise = $this->isPromised($account, $attempt);
        $this->notifies($account, $attempt);
        $this->notifies($account, $attempt);

        $order = DB::table('orders')->sole();
        $this->assertSame([$gateway, 'paid', $attempt->providerReference], [$order->payment_method, $order->payment_status, $order->transaction_ref]);
        $row = $this->rowOf($attempt);
        $this->assertSame(['authorised', $order->order_group_id, true], [$row->state->value, $row->order_group_id, $row->carried_out_at !== null]);
        $this->assertSame(['authorised', '0.00'], [$promise->refresh()->status, $promise->captured_amount], 'nothing was taken yet');

        $this->openTheAdminPanel();
        $total = (float) $promise->requested_amount;
        $this->theOperatorAsks('capture', '25.00');
        $this->assertSame(['partly_captured', 'authorised'], [$promise->refresh()->status, $this->rowOf($attempt)->state->value]);
        $this->theOperatorAsks('capture', number_format($total - 25, 2, '.', ''));
        $this->assertSame(['captured', 'collected', null], [$promise->refresh()->status, $this->rowOf($attempt)->state->value, $this->rowOf($attempt)->raised?->value]);

        $this->theOperatorAsks('refund', '10.00');
        $this->assertSame('10.00', $promise->refresh()->refunded_amount);
        $this->assertSame([1, 1], [$this->ordersPlaced(), PaymentAttempt::query()->count()]);
    }

    private function theOperatorAsks(string $operation, string $amount): void
    {
        $order = DB::table('orders')->sole()->id;
        $this->post("/admin/orders/pay-later/{$order}/{$operation}", ['request_key' => (string) Str::uuid(), 'amount' => $amount])->assertRedirect();
    }
}
