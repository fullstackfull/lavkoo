<?php

namespace Tests\Feature\PaymentEngine\Iraq;

use App\Enums\Payments\PaymentState;
use App\Enums\Payments\RefundState;
use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Markets\Drafts\MarketDrafts;
use App\Services\Payments\Engine\Attempts\GivesMoneyBack;
use App\Services\Payments\Engine\Attempts\RefundAsked;
use App\Services\Payments\Engine\StartsAPayment;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\PaymentEngine\Engine\PaymentEngineTestCase;
use Tests\Support\BuildsTheRegisterOfMarkets;
use Tests\Support\Payments\CountsWhatWasPaidFor;
use Tests\Support\Payments\FakeConnector;

/** A customer who was paying when Iraq was stopped is brought back, settled once and given the money back in dinars, through the account that took it. */
final class APaymentOfIraqIsFinishedAfterTheMarketStopsTest extends PaymentEngineTestCase
{
    use BuildsTheRegisterOfMarkets;

    private const IRAQ = 'IQ';

    protected function setUp(): void
    {
        parent::setUp();
        if (!is_file(base_path(MarketDraftFile::FOLDER . '/markets.json'))) {
            $this->markTestSkipped('This shop prepares no market.');
        }
        $this->buildTheRegisterOfMarkets();
        config(['gcc.storefronts.lifecycle.opens_a_market' => true, 'gcc.storefronts.lifecycle.enforced' => true]);
        app(MarketDrafts::class)->lay(by: self::REGISTRAR);
        $this->aCurrency(code: 'IQD', rate: 1);
    }

    /** @return array<string, array{string, int, int}> the decimals a gateway counts in, and what it is told of 25,000 dinars */
    public static function gatewaysThatCountInDinars(): array
    {
        return ['three decimals' => [StorefrontLifecycle::BROWSE_ONLY, 3, 25000000], 'whole dinars' => [StorefrontLifecycle::MAINTENANCE, 0, 25000]];
    }

    #[DataProvider('gatewaysThatCountInDinars')]
    public function test_it_is_settled_once_and_given_back(string $howItStops, int $places, int $units): void
    {
        $this->connectors($this->fake = new FakeConnector(['currencies' => ['IQD' => ['places' => $places, 'step' => 1]]]));
        $this->recordAs(StorefrontLifecycle::ACTIVE);
        $this->aShopThatCollects(market: self::IRAQ, currency: 'IQD');
        $attempt = $this->anAttempt(market: self::IRAQ, currency: 'IQD', amount: 25000);
        $this->assertSame([self::IRAQ, '25000', 'IQD', $units], [$attempt->route->market, $attempt->route->amount, $attempt->route->currency, $attempt->route->units]);
        $this->get(route(StartsAPayment::START, ['attempt' => $attempt->id]))->assertRedirect("https://pay.example.invalid/{$attempt->id}");

        $this->recordAs(StorefrontLifecycle::PAUSED, $howItStops);
        $this->assertFalse(app(StorefrontLifecycle::class)->isOpenForSale(self::IRAQ));
        $this->fake->provider->collect($attempt->id);
        $back = route(StartsAPayment::RETURN, ['attempt' => $attempt->id]);
        $this->get($back)->assertRedirectContains('payment-success');
        $this->get($back)->assertRedirectContains('payment-success');

        $this->assertSame([PaymentState::COLLECTED, self::IRAQ, 'IQD'], [$this->rowOf($attempt)->state, $this->rowOf($attempt)->market, $this->rowOf($attempt)->currency]);
        $this->assertSame(1, CountsWhatWasPaidFor::$times[$attempt->paymentRequestId] ?? 0);

        $refunds = app(GivesMoneyBack::class);
        $refund = $refunds->ask(new RefundAsked(attempt: $this->rowOf($attempt), amount: '10000', askedAs: 'one', by: 1));
        $this->assertSame([RefundState::GIVEN_BACK, '15000'], [$refund->state, $refunds->left($this->rowOf($attempt))]);
        $this->assertSame([$units / 2.5, 'IQD'], [(float) $this->fake->provider->refunds[$refund->id]['units'], $this->fake->provider->refunds[$refund->id]['currency']]);
    }

    private function recordAs(string $state, ?string $mode = null): void
    {
        DB::table('business_settings')->updateOrInsert(['type' => StorefrontLifecycle::settingName(self::IRAQ)], ['value' => json_encode([
            'state' => $state, 'mode' => $mode, 'changed_by' => self::REGISTRAR, 'changed_at' => now()->toIso8601String(),
        ])]);
        clearWebConfigCacheKeys();
        config(['gcc.storefronts.countries.IQ.active' => true]);
    }
}
