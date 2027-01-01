<?php

namespace Tests\Feature\PaymentEngine\Iraq;

use App\Http\Middleware\EnsureAdminStepUp;
use App\Http\Middleware\EnsureSecondApprover;
use App\Models\LegalEntity;
use App\Models\PaymentGatewayAccount;
use App\Services\Markets\Drafts\MarketDraftFile;
use App\Services\Markets\Drafts\MarketDrafts;
use App\Services\Payments\GatewaysOfThisShop;
use App\Services\Payments\Panel\SettingsDesk;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontLifecycle;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsTheRegisterOfMarkets;
use Tests\Support\Payments\FakeConnector;
use Tests\Support\Payments\OpensThePaymentPagesOnTheEngine;
use Tests\TestCase;

/**
 * Each of the six is given an account and placed in the draft of Iraq by the forms of the pages that stand, with a connector that reaches nobody. Whether each
 * gateway itself works is proven beside its own connector.
 */
class AGatewayIsPlacedInIraqFromThePanelTest extends TestCase
{
    use BuildsTheRegisterOfMarkets;
    use OpensThePaymentPagesOnTheEngine;

    private const IRAQ = 'IQ';

    private const PAGES = '/admin/payments/gateways';

    protected function setUp(): void
    {
        parent::setUp();
        if (!is_file(base_path(MarketDraftFile::FOLDER . '/markets.json'))) {
            $this->markTestSkipped('This shop prepares no market.');
        }
        $this->openTheShopOnTheEngine(known: array_map(static fn (string $gateway): FakeConnector => new FakeConnector([
            'key' => $gateway, 'currencies' => ['IQD' => ['places' => 3, 'step' => 1]],
        ]), app(GatewaysOfThisShop::class)->all()));
        $this->buildTheRegisterOfMarkets();
        app(MarketDrafts::class)->lay(by: self::REGISTRAR);
        LegalEntity::query()->create(['country' => self::IRAQ, 'legal_name' => 'شركة تجريبية', 'trade_name' => 'شركة تجريبية', 'status' => true]);
        app(LegalEntityRegistry::class)->flush();
        $this->signInAsStaff(adminId: self::LAYLA);
    }

    /** @return array<string, array{string}> */
    public static function theSix(): array
    {
        $keys = ['qi_card', 'zaincash', 'fastpay', 'fib', 'asiapay', 'wayl'];

        return array_combine($keys, array_map(static fn (string $key): array => [$key], $keys));
    }

    #[DataProvider('theSix')]
    public function test_it_is_given_an_account_and_placed_there_while_iraq_is_a_draft_and_nowhere_else(string $gateway): void
    {
        $this->send('/accounts', ['gateway' => $gateway, 'label' => 'Trial', 'market' => self::IRAQ, 'environment' => 'test', 'external_merchant' => 'M-IQ', 'keys' => [FakeConnector::SECRET => 'a-made-up-key']]);
        $account = PaymentGatewayAccount::query()->sole();
        $this->assertSame([$this->companyOf(self::IRAQ)->id, $gateway, null, false], [(int) $account->legal_entity_id, $account->gateway, $account->verified_at, (bool) $account->status]);

        $this->send("/accounts/$account->id/confirm");
        $this->send("/$gateway/accounts", ['rows' => [$account->id => '1']]);
        $this->assertStringContainsString('value="' . self::IRAQ . '"', $this->get(self::PAGES . "/$gateway?section=markets")->assertOk()->getContent());
        $this->send("/$gateway/markets", ['rows' => [$account->id => ['', self::IRAQ]]]);
        $this->assertSame([], $this->offeredIn(self::IRAQ, 'IQD'), 'what is on the desk is not in force');
        $this->send('/draft/publish', ['seen' => $this->app->make(SettingsDesk::class)->draft()->fingerprint(), 'even_without_a_way' => '1']);

        $this->assertSame([$gateway], $this->offeredIn(self::IRAQ, 'IQD'));
        foreach (['AE' => 'AED', 'SA' => 'SAR', 'KW' => 'KWD'] as $market => $currency) {
            $this->assertSame([], $this->offeredIn($market, $currency), $market);
        }
        $this->assertSame([], $this->offeredIn(self::IRAQ, 'AED'), 'an account of Iraq collects dinars');
        $this->assertSame([StorefrontLifecycle::DRAFT, false], [app(StorefrontLifecycle::class)->statusOf(self::IRAQ)['state'], config('gcc.storefronts.countries.IQ.active')], 'a gateway opens no market');
    }

    public function test_an_account_is_of_this_shop_alone_and_its_key_is_shown_to_nobody(): void
    {
        $this->send('/accounts', ['gateway' => 'fib', 'label' => 'Trial', 'market' => self::IRAQ, 'environment' => 'test', 'external_merchant' => 'M-IQ', 'keys' => [FakeConnector::SECRET => 'a-made-up-key']]);
        $account = PaymentGatewayAccount::query()->sole();
        $page = $this->inside($this->get(self::PAGES . '/fib?section=accounts')->assertOk()->getContent());

        $this->assertStringContainsString('M-IQ', $page);
        $this->assertStringNotContainsString('a-made-up-key', $page . $account->toJson() . DB::table('audit_logs')->get()->toJson());
        $hosts = array_unique(preg_match_all('#https?://([^/"\'\s<]+)#', $page, $found) ? $found[1] : []);
        $this->assertSame([], array_values(array_diff($hosts, [parse_url(url('/'), PHP_URL_HOST), 'www.w3.org'])), 'the page names no other shop');
        Http::assertNothingSent();
    }

    /** @param array<string, mixed> $form */
    private function send(string $address, array $form = []): void
    {
        $this->withoutMiddleware([EnsureAdminStepUp::class, EnsureSecondApprover::class])->post(self::PAGES . $address, $form)->assertSessionHasNoErrors()->assertRedirect();
    }

    /** @return list<string> */
    private function offeredIn(string $market, string $currency): array
    {
        return $this->offered($this->decide($this->aContext(market: $market, company: $this->companyOf($market), currency: $currency)));
    }
}
