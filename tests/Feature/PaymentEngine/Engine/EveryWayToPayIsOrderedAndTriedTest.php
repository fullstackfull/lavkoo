<?php

namespace Tests\Feature\PaymentEngine\Engine;

use App\Enums\Payments\ExclusionReason;
use App\Enums\Payments\PaymentChannel;
use App\Exceptions\PaymentSettingsRefusedException;
use App\Exceptions\PaymentWayNotOfferedException;
use App\Models\PaymentAccountAssignment;
use App\Models\PaymentGatewayAccount;
use App\Models\PaymentGatewayOffer;
use App\Models\PaymentSettingsVersion;
use App\Services\Payments\Engine\Accounts\MerchantAccounts;
use App\Services\Payments\Engine\Contracts\CountsAsItsAccount;
use App\Services\Payments\Engine\Contracts\TriesSettings;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ExactAmount;
use App\Services\Payments\Engine\Data\PaymentContext;
use App\Services\Payments\Engine\DoorOfAPayment;
use App\Services\Payments\Engine\Routing\GovernedMarkets;
use App\Services\Payments\Engine\Routing\TheShopsOwnWays;
use App\Services\Payments\Engine\Settings\SettingsDocument;
use App\Services\Payments\Engine\Settings\SettingsVersions;
use Illuminate\Support\Facades\DB;
use Tests\Support\Payments\FakeConnector;

/**
 * Cash, the wallet, a transfer by hand and a gateway on its old settings are ordered, named and hidden by the same rows as every other, and without a row
 * stand as they did. Settings are tried before they are in force, and nothing is written by trying.
 */
final class EveryWayToPayIsOrderedAndTriedTest extends PaymentEngineTestCase
{
    private const OLD = self::PAYMOB;

    private PaymentGatewayAccount $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connectors($this->fake, $this->paymobAsItStands(), ...iterator_to_array((new TheShopsOwnWays())->gateways(), false));
        foreach (['cash_on_delivery' => json_encode(['status' => 1]), 'offline_payment' => json_encode(['status' => 1]), 'wallet_status' => '1'] as $setting => $value) {
            DB::table('business_settings')->updateOrInsert(['type' => $setting], ['value' => $value]);
        }
        $this->thePlatformPaymobRow();
        $this->shop = $this->aShopThatCollects();
    }

    public function test_without_a_row_every_way_stands_as_it_did(): void
    {
        $decision = $this->decide($this->here());

        self::assertSame(['cash_on_delivery', 'wallet', self::OLD, 'offline_payment', FakeConnector::KEY], $this->offered($decision));
        self::assertNull($decision->offerOf('wallet')->accountId);
        self::assertNull($decision->offerOf('wallet')->environment);
    }

    public function test_a_way_the_shop_switched_off_is_not_offered(): void
    {
        DB::table('business_settings')->where('type', 'cash_on_delivery')->update(['value' => json_encode(['status' => 0])]);
        DB::table('business_settings')->where('type', 'wallet_status')->update(['value' => '0']);
        cache()->flush();

        $offered = $this->offered($this->decide($this->here()));

        self::assertNotContains('cash_on_delivery', $offered);
        self::assertNotContains('wallet', $offered);
        self::assertContains('offline_payment', $offered);
    }

    public function test_rows_order_name_and_hide_every_way_and_never_touch_the_account_of_an_old_one(): void
    {
        $this->isOffered(market: 'AE', gateway: 'offline_payment', instead: ['position' => 1, 'names' => ['en' => 'By the bank'], 'environment' => null]);
        $this->isOffered(market: 'AE', gateway: self::OLD, instead: ['position' => 2, 'environment' => 'live']);
        $this->isOffered(market: 'AE', gateway: 'cash_on_delivery', instead: ['position' => 3, 'environment' => null]);
        $this->isOffered(market: 'AE', gateway: 'wallet', instead: ['is_on' => false, 'environment' => null]);

        $decision = $this->decide($this->here());

        self::assertSame(['offline_payment', self::OLD, 'cash_on_delivery', FakeConnector::KEY], $this->offered($decision));
        self::assertSame(['en' => 'By the bank'], $decision->offerOf('offline_payment')->names);
        self::assertSame('test', $decision->offerOf(self::OLD)->environment, 'The mode of a gateway on its old settings is the one they name.');
        self::assertNull($decision->offerOf(self::OLD)->accountId);
        self::assertSame(ExclusionReason::MARKET_OFF->value, $this->reasons($decision)['wallet']);
        self::assertContains('wallet', $this->offered($this->decide($this->here(market: 'SA', currency: 'SAR'))), 'A row of one shop says nothing of another.');
    }

    public function test_an_old_gateway_a_row_hides_cannot_be_started_by_its_name(): void
    {
        $door = app(DoorOfAPayment::class);
        $this->inStorefront('AE', static fn () => $door->assertNotHidden(gateway: self::OLD, currency: 'AED', additionalData: []));
        $this->isOffered(market: 'AE', gateway: self::OLD, instead: ['is_on' => false]);

        $this->expectException(PaymentWayNotOfferedException::class);
        $this->inStorefront('AE', static fn () => $door->assertNotHidden(gateway: self::OLD, currency: 'AED', additionalData: []));
    }

    public function test_a_market_nobody_said_anything_of_need_not_ask(): void
    {
        self::assertTrue(app(GovernedMarkets::class)->isAskedIn('AE'));
        self::assertFalse(app(GovernedMarkets::class)->isAskedIn('QA'));
    }

    public function test_settings_are_tried_as_if_they_were_in_force_and_nothing_is_written(): void
    {
        $document = app(SettingsDocument::class)->inForce();
        $before = [$this->decide($this->here()), $this->everythingStored()];
        DB::enableQueryLog();

        $asItIs = app(TriesSettings::class)->decideWith($document, $this->here());
        $document['offers'][0]['is_on'] = false;
        $hidden = app(TriesSettings::class)->decideWith($document, $this->here());

        self::assertEquals($before[0], $asItIs, 'The settings in force, tried, answer as they do.');
        self::assertNotContains(FakeConnector::KEY, $this->offered($hidden));
        self::assertSame([], array_filter(array_column(DB::getQueryLog(), 'query'), static fn (string $query): bool => preg_match('/^\s*(insert|update|delete)|for update/i', $query) === 1));
        self::assertEquals($before[1], $this->everythingStored());
        self::assertSame([], $this->fake->provider->calls);
    }

    public function test_an_account_switched_off_in_a_draft_takes_nothing_when_it_is_tried_and_everything_until_it_is_published(): void
    {
        $document = app(SettingsDocument::class)->inForce();
        self::assertSame([['account_id' => $this->shop->id, 'is_on' => true]], $document['accounts']);
        $document['accounts'][0]['is_on'] = false;

        $tried = app(TriesSettings::class)->decideWith($document, $this->here());

        self::assertSame(ExclusionReason::ACCOUNT_OFF->value, $this->reasons($tried)[(string) $this->shop->id]);
        self::assertContains(FakeConnector::KEY, $this->offered($this->decide($this->here())));

        $versions = app(SettingsVersions::class);
        $first = $versions->publish(draft: $versions->draft(by: 1), by: 1);
        $draft = $versions->draft(by: 1, document: $document);
        self::assertSame([['accounts', 'changed', ['is_on' => [true, false]]]], array_map(
            static fn (array $change): array => [$change['part'], $change['kind'], $change['columns']],
            $versions->difference($draft),
        ));
        $versions->publish(draft: $draft, by: 1);
        self::assertNotContains(FakeConnector::KEY, $this->offered($this->decide($this->here())));

        $versions->backTo(version: $first, by: 1);
        self::assertContains(FakeConnector::KEY, $this->offered($this->decide($this->here())));
    }

    public function test_an_account_that_lacks_a_key_is_not_switched_on_by_a_version(): void
    {
        $account = app(MerchantAccounts::class)
            ->add(gateway: FakeConnector::KEY, environment: 'test', country: 'AE', companyId: $this->shop->legal_entity_id, externalMerchant: 'M-empty');

        $this->expectException(PaymentSettingsRefusedException::class);
        $this->expectExceptionMessage('a_payment_needs_keys_this_account_does_not_hold');
        app(SettingsVersions::class)->draft(by: 1, document: ['accounts' => [['account_id' => $account->id, 'is_on' => true]]]);
    }

    public function test_an_assignment_that_is_only_drafted_is_tried_without_a_number(): void
    {
        $document = app(SettingsDocument::class)->inForce();
        $document['assignments'][0]['currency'] = 'SAR';

        $offer = app(TriesSettings::class)->decideWith($document, $this->here(currency: 'SAR'))->offerOf(FakeConnector::KEY);

        self::assertSame($this->shop->id, $offer->accountId);
        self::assertNull($offer->assignmentId);
    }

    public function test_a_gateway_takes_nothing_under_its_own_least_amount_and_nothing_over_its_greatest(): void
    {
        $unit = ['places' => 2, 'step' => 1, 'least' => '2.00', 'greatest' => '500.00'];
        $this->connectors(new FakeConnector(described: ['currencies' => ['AED' => $unit]], provider: $this->fake->provider));
        $reason = fn (string $amount): ?string => $this->reasons($this->decide($this->here(amount: $amount)))[(string) $this->shop->id] ?? null;

        self::assertSame(ExclusionReason::AMOUNT_BELOW->value, $reason('1.99'));
        self::assertNull($reason('2'));
        self::assertNull($reason('500.00'));
        self::assertSame(ExclusionReason::AMOUNT_ABOVE->value, $reason('500.01'));
    }

    public function test_an_account_whose_terminal_has_no_coin_for_the_amount_is_left_out_and_another_is_not(): void
    {
        $connector = new class (provider: $this->fake->provider) extends FakeConnector implements CountsAsItsAccount {
            public function amountFor(AccountInUse $account, string $amount, string $currency): ExactAmount
            {
                return ExactAmount::of(amount: $amount, currency: $currency, places: $account->externalMerchant === 'WHOLE' ? 0 : 2);
            }
        };
        $this->connectors($connector);
        $whole = $this->aMerchant(company: $this->shop->legal_entity_id, merchant: 'WHOLE');
        $this->anAssignment(account: $whole, market: 'AE', company: $this->shop->legal_entity_id, currency: 'AED', instead: ['priority' => 1]);

        self::assertSame($whole->id, $this->decide($this->here(amount: '100'))->offerOf(FakeConnector::KEY)->accountId);
        $decision = $this->decide($this->here(amount: '100.50'));
        self::assertSame($this->shop->id, $decision->offerOf(FakeConnector::KEY)->accountId);
        self::assertSame(ExclusionReason::AMOUNT_NOT_EXACT->value, $this->reasons($decision)[(string) $whole->id]);
    }

    private function here(string $market = 'AE', string $currency = 'AED', ?string $amount = '100.00'): PaymentContext
    {
        return $this->aContext(market: $market, company: $this->shop->legal_entity_id, currency: $currency, amount: $amount, channel: PaymentChannel::WEB);
    }

    /** @return array<string, mixed> */
    private function everythingStored(): array
    {
        return array_map(static fn (string $model): array => $model::query()->orderBy('id')->get()->toArray(), [
            PaymentAccountAssignment::class, PaymentGatewayOffer::class, PaymentSettingsVersion::class, PaymentGatewayAccount::class,
        ]);
    }
}
