<?php

namespace Tests\Feature\SalesChannels;

use App\Models\ExternalOrderMapping;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelProductMapping;
use App\Services\OperationalCosts\Support\Money;
use App\Services\SalesChannels\Amazon\AmazonConnector;
use App\Services\SalesChannels\Amazon\AmazonMarketplaceChoice;
use App\Services\SalesChannels\ChannelAccountService;
use App\Services\SalesChannels\Data\PublishUpdate;
use App\Services\SalesChannels\Data\ShipmentConfirmation;
use App\Services\SalesChannels\Exceptions\ChannelUnavailableException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * h:484: one Amazon seller id that sells in two countries is two accounts here, one for each.
 *
 * An account carries one currency, one company and one row for each code, so an account of two countries has no place to say what a code costs in the
 * second. With an account for each, the same code is a row in both, and a price, a quantity and a shipment each go to that account's own marketplace.
 * It stands behind `gcc.sales_channels.amazon.marketplace_of_the_write`, which ships off.
 */
class AnAmazonSellerHasAnAccountInEachCountryTest extends AdminSalesChannelsTestCase
{
    private const LWA = 'https://api.amazon.com/auth/o2/token';
    private const SP = 'https://sellingpartnerapi-eu.amazon.com';
    private const SAUDI = 'A17E79C6D8DWNP';
    private const EMIRATI = 'A2VIGQ35RCS4UG';
    private const AMERICAN = 'ATVPDKIKX0DER';
    private const SWITCH = 'gcc.sales_channels.amazon.marketplace_of_the_write';

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
        config([self::SWITCH => true]);
        $this->liveWritesOn();
    }

    // ---- setting the accounts up ---------------------------------------------------------------------------------

    public function test_the_form_makes_an_account_for_each_country_it_names(): void
    {
        $this->post(route('admin.sales-channels.accounts.store'), $this->form([self::SAUDI, self::EMIRATI]))->assertRedirect(route('admin.sales-channels.index'));

        $this->assertToastContains('Amazon Gulf (SA), Amazon Gulf (AE)');
        $this->assertSame([
            ['Amazon Gulf (SA)', [self::SAUDI], 'SAR', 'A1SELLER', false],
            ['Amazon Gulf (AE)', [self::EMIRATI], 'AED', 'A1SELLER', false],
        ], $this->accounts());
    }

    public function test_a_form_of_one_country_makes_one_account_as_it_always_did(): void
    {
        $this->post(route('admin.sales-channels.accounts.store'), $this->form([self::SAUDI]))
            ->assertRedirect(route('admin.sales-channels.accounts.show', SalesChannelAccount::sole()));

        $this->assertSame([['Amazon Gulf', [self::SAUDI], 'SAR', 'A1SELLER', false]], $this->accounts());
    }

    public function test_with_the_switch_off_one_account_holds_both(): void
    {
        config([self::SWITCH => false]);

        $this->post(route('admin.sales-channels.accounts.store'), $this->form([self::SAUDI, self::EMIRATI]))->assertRedirect();

        $this->assertSame([['Amazon Gulf', [self::SAUDI, self::EMIRATI], 'SAR', 'A1SELLER', false]], $this->accounts());
    }

    public function test_a_country_that_already_has_its_account_stops_the_whole_form(): void
    {
        $this->accountIn(self::EMIRATI, 'AED');

        $this->from(route('admin.sales-channels.accounts.create', ['channel' => 'amazon']))
            ->post(route('admin.sales-channels.accounts.store'), $this->form([self::SAUDI, self::EMIRATI]))->assertSessionHasErrors();

        $this->assertSame(1, SalesChannelAccount::count(), 'all of the accounts or none of them');
    }

    public function test_a_country_this_platform_has_no_store_in_is_refused_by_its_id_and_nothing_is_made(): void
    {
        $this->assertSame(
            'This platform has no store for the marketplace ' . self::AMERICAN . ': give it an account of its own.',
            $this->refusalOf(fn () => app(ChannelAccountService::class)->createForEachCountry($this->data([self::SAUDI, self::AMERICAN]), $this->secrets(), adminId: 1)),
        );
        $this->assertSame(0, SalesChannelAccount::count());
    }

    public function test_no_other_way_makes_an_account_of_two_countries(): void
    {
        $service = app(ChannelAccountService::class);

        $this->assertSame(AmazonMarketplaceChoice::ONE_COUNTRY_IN_AN_ACCOUNT, $this->refusalOf(fn () => $service->create($this->data([self::SAUDI, self::EMIRATI]), $this->secrets(), adminId: 1)));

        $account = $this->accountIn(self::SAUDI, 'SAR');
        $this->assertSame(AmazonMarketplaceChoice::ONE_COUNTRY_IN_AN_ACCOUNT, $this->refusalOf(
            fn () => $service->update($account, ['settings' => ['marketplace_ids' => [self::SAUDI, self::EMIRATI]]], secrets: [], clearSecrets: [], adminId: 1),
        ));
        $this->assertSame([self::SAUDI], $account->fresh()->marketplace_ids);
    }

    public function test_an_account_that_already_holds_two_countries_can_still_be_renamed(): void
    {
        $account = $this->accountOfBoth();

        $this->post(route('admin.sales-channels.accounts.update', $account), Arr::except($this->form([self::SAUDI, self::EMIRATI], ['name' => 'Renamed']), ['channel']))->assertRedirect();

        $this->assertSame(['Renamed', [self::SAUDI, self::EMIRATI]], [$account->refresh()->name, $account->marketplace_ids]);
    }

    // ---- what each account sends ---------------------------------------------------------------------------------

    /** @return array<string, array{string, string, string}> */
    public static function countries(): array
    {
        return ['Saudi Arabia' => [self::SAUDI, 'SAR', '49.95'], 'the Emirates' => [self::EMIRATI, 'AED', '51.5']];
    }

    #[DataProvider('countries')]
    public function test_the_same_code_is_priced_counted_and_confirmed_in_each_accounts_own_country(string $marketplace, string $currency, string $price): void
    {
        $accounts = [self::SAUDI => $this->accountIn(self::SAUDI, 'SAR'), self::EMIRATI => $this->accountIn(self::EMIRATI, 'AED')];
        $rows = array_map(fn (SalesChannelAccount $account): SalesChannelProductMapping => $this->listing($account, ['listing_key' => 'SKU-1', 'external_sku' => 'SKU-1', 'status' => 'mapped', 'product_id' => 5, 'snapshot' => ['product_type' => 'COSMETICS']]), $accounts);
        $this->amazonAccepts();
        $amazon = app(AmazonConnector::class);
        [$account, $row] = [$accounts[$marketplace], $rows[$marketplace]];

        $this->assertSame([$row->id => 'sub-1'], $amazon->publishPrices($account, [new PublishUpdate($row->id, 'SKU-1', 'SKU-1', null, null, Money::of($price), null, $currency)])->accepted);
        $this->assertSame([$row->id => 'sub-1'], $amazon->publishStock($account, [new PublishUpdate($row->id, 'SKU-1', 'SKU-1', null, 7)])->accepted);
        $this->assertTrue($amazon->confirmShipment($account, $this->confirmation($marketplace)));

        $writes = $this->sentTo('/listings/2021-08-01/items/A1SELLER/SKU-1');
        $this->assertNotEmpty($writes);
        foreach ($writes as $write) {
            $this->assertStringContainsString('marketplaceIds=' . $marketplace, $write->url());
        }
        $this->assertStringContainsString($currency, implode('', array_map(static fn (Request $write): string => $write->body(), $writes)));
        $this->assertSame($marketplace, $this->sentTo('/shipmentConfirmation')[0]->data()['marketplaceId']);
    }

    public function test_an_order_of_a_country_the_account_does_not_hold_is_not_confirmed_in_the_one_it_does(): void
    {
        $this->amazonAccepts();

        try {
            app(AmazonConnector::class)->confirmShipment($this->accountIn(self::SAUDI, 'SAR'), $this->confirmation(self::EMIRATI));
            $this->fail('An Emirati order was confirmed in Saudi Arabia.');
        } catch (ChannelUnavailableException $refused) {
            $this->assertSame([ChannelUnavailableException::MARKETPLACE_AMBIGUOUS, AmazonMarketplaceChoice::ORDER_OF_ANOTHER_MARKETPLACE], [$refused->reason, $refused->getMessage()]);
        }
        $this->assertSame([], $this->sentTo('/shipmentConfirmation'));
    }

    // ---- an account made before ----------------------------------------------------------------------------------

    public function test_the_command_names_the_accounts_of_several_countries_and_changes_nothing(): void
    {
        $account = $this->accountOfBoth();

        $this->artisan('channels:amazon-countries')->expectsOutputToContain("#{$account->id} Amazon Gulf: SA, AE")->expectsOutputToContain('Nothing was changed')->assertSuccessful();

        $this->assertSame([self::SAUDI, self::EMIRATI], $account->fresh()->marketplace_ids);
    }

    public function test_an_account_is_left_with_one_country_once_the_other_has_its_own(): void
    {
        $account = $this->accountOfBoth();
        $this->order($account, '1', self::SAUDI, 'new');
        $this->order($account, '2', self::EMIRATI, 'shipped');
        $this->accountIn(self::EMIRATI, 'AED');

        $this->assertSame(0, Artisan::call('channels:amazon-countries', ['account' => $account->id, '--keep' => 'sa', '--admin' => 1]), Artisan::output());

        $account->refresh();
        $this->assertSame([[self::SAUDI], [self::SAUDI]], [$account->marketplace_ids, $account->setting('marketplace_ids')]);
        $this->assertFalse($account->write_enabled, 'a changed account is proven again before it writes');
    }

    /** @return array<string, array{string, string}> */
    public static function reasonsToWait(): array
    {
        return [
            'the other country has no account' => ['no account', 'no account of its own for AE'],
            'its account may not do all this one may' => ['less', 'no account of its own for AE'],
            'its connection was never proven' => ['unproven', 'no account of its own for AE'],
            'an order bought there is unfinished' => ['open order', '1 orders of the other countries'],
            'an order that names no marketplace is unfinished' => ['nameless order', '1 orders of the other countries'],
        ];
    }

    #[DataProvider('reasonsToWait')]
    public function test_an_account_keeps_both_countries_while_something_would_be_left_without_one(string $why, string $said): void
    {
        $account = $this->accountOfBoth();
        if ($why !== 'no account') {
            $other = $this->accountIn(self::EMIRATI, 'AED');
            match ($why) {
                'less' => $other->forceFill(['capabilities' => ['read_only_sync']])->save(),
                'unproven' => $other->forceFill(['connection_status' => 'untested'])->save(),
                'open order' => $this->order($account, '1', self::EMIRATI, 'processing'),
                'nameless order' => $this->order($account, '1', null, 'new'),
            };
        }

        $this->artisan('channels:amazon-countries', ['account' => $account->id, '--keep' => 'SA', '--admin' => 1])->expectsOutputToContain($said)->assertFailed();

        $this->assertSame([[self::SAUDI, self::EMIRATI], true], [$account->fresh()->marketplace_ids, $account->fresh()->write_enabled]);
    }

    // ---- fixtures ------------------------------------------------------------------------------------------------

    /** @return list<array{string, list<string>, string, string, bool}> */
    private function accounts(): array
    {
        return SalesChannelAccount::orderBy('id')->get()
            ->map(static fn (SalesChannelAccount $account): array => [$account->name, $account->marketplace_ids, $account->currency, $account->external_account_id, $account->write_enabled])->all();
    }

    /** @param list<string> $marketplaces */
    private function form(array $marketplaces, array $overrides = []): array
    {
        return array_replace($this->data($marketplaces), [
            'environment' => 'production', 'seller_id' => 0,
            'settings' => ['region' => 'eu', 'marketplace_ids' => implode(', ', $marketplaces), 'sync_fba_inventory' => 1, 'request_buyer_data' => 0, 'auto_link_exact_sku' => 0, 'route_cod_orders' => 0],
            'secrets' => $this->secrets(),
        ], $overrides);
    }

    /** @param list<string> $marketplaces */
    private function data(array $marketplaces, string $currency = 'SAR'): array
    {
        return ['channel' => 'amazon', 'name' => 'Amazon Gulf', 'external_account_id' => 'A1SELLER', 'currency' => $currency, 'settings' => ['region' => 'eu', 'marketplace_ids' => $marketplaces]];
    }

    /** @return array<string, string> */
    private function secrets(): array
    {
        return ['lwa_client_id' => 'amzn1.application-oa2-client.test', 'lwa_client_secret' => 'client-secret-xyz', 'refresh_token' => 'Atzr|refresh-token-abc'];
    }

    private function accountIn(string $marketplace, string $currency): SalesChannelAccount
    {
        return $this->working(app(ChannelAccountService::class)->create($this->data([$marketplace], $currency), $this->secrets(), adminId: 1));
    }

    /** An account made before the switch. */
    private function accountOfBoth(): SalesChannelAccount
    {
        config([self::SWITCH => false]);
        $account = app(ChannelAccountService::class)->create($this->data([self::SAUDI, self::EMIRATI]), $this->secrets(), adminId: 1);
        config([self::SWITCH => true]);

        return $this->working($account);
    }

    private function working(SalesChannelAccount $account): SalesChannelAccount
    {
        $account->forceFill([
            'enabled' => true, 'write_enabled' => true, 'dry_run' => false, 'capabilities' => ['connection_test', 'read_only_sync', 'product_sync', 'order_import', 'inventory_publishing', 'price_publishing', 'fulfillment_dispatch'],
            'capability_approvals' => ['inventory_publishing' => ['by' => 1], 'price_publishing' => ['by' => 1], 'fulfillment_dispatch' => ['by' => 1]],
        ]);

        return $this->connected($account);
    }

    private function order(SalesChannelAccount $account, string $number, ?string $marketplace, string $status): ExternalOrderMapping
    {
        return ExternalOrderMapping::create(['sales_channel' => 'amazon', 'account_id' => $account->id, 'external_order_id' => $number, 'external_package_id' => $number, 'status' => $status, 'currency' => 'SAR', 'snapshot' => ['marketplace_id' => $marketplace]]);
    }

    private function confirmation(string $marketplace): ShipmentConfirmation
    {
        return new ShipmentConfirmation('171-0000001-0000001', '1', 'SMSA', 'SMSA Express', 'TRK-9', CarbonImmutable::parse('2026-11-06T09:30:00Z'), ['44000000000001' => 2], $marketplace);
    }

    private function amazonAccepts(): void
    {
        Http::fake([
            self::LWA => Http::response(['access_token' => 'Atza|access-token-123', 'token_type' => 'bearer', 'expires_in' => 3600]),
            self::SP . '/orders/*' => Http::response('', 204),
            self::SP . '/*' => static fn (Request $request) => Http::response(['sku' => 'SKU-1', 'issues' => []] + (str_contains($request->url(), 'VALIDATION_PREVIEW') ? ['status' => 'VALID'] : ['status' => 'ACCEPTED', 'submissionId' => 'sub-1'])),
        ]);
    }

    /** @return list<Request> */
    private function sentTo(string $needle): array
    {
        return Http::recorded(static fn (Request $request): bool => str_contains($request->url(), $needle))->map(static fn (array $pair): Request => $pair[0])->values()->all();
    }

    private function refusalOf(callable $act): string
    {
        try {
            $act();
        } catch (InvalidArgumentException $refused) {
            return $refused->getMessage();
        }

        return 'not refused';
    }
}
