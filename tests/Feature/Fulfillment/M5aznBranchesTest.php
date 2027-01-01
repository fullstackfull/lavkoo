<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\ProviderCode;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\FieldMapDefinitions;
use App\Services\Fulfillment\Providers\M5azn\M5aznBranch;
use App\Services\Fulfillment\Providers\M5azn\M5aznFieldMaps;
use App\Services\Fulfillment\Readiness\GoLiveItem;
use App\Services\Fulfillment\Readiness\GoLiveReadiness;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;

/** The three branches of M5AZN share one interface and nothing else. Simulator only: every answer here is made up. */
class M5aznBranchesTest extends M5aznAccountsTestCase
{
    /** @return array<string, array{string, string}> */
    public static function branches(): array
    {
        return ['Saudi Arabia' => ['SA', 'https://m5azn.com'], 'the Emirates' => ['AE', 'https://m5azn.ae'], 'Oman' => ['OM', 'https://m5azn.om']];
    }

    #[DataProvider('branches')]
    public function test_the_account_of_a_branch_signs_in_at_that_branchs_server_with_its_own_keys(string $country, string $server): void
    {
        $this->open($country);
        Http::fake(["{$server}/api/v1/auth/login" => $this->loginResponse(), "{$server}/api/v1/orders" => Http::response(['data' => []])]);

        $this->adapterOf($country)->sample(M5aznFieldMaps::ORDERS);

        Http::assertSentCount(2);
        Http::assertSent(static fn (Request $request): bool => str_ends_with($request->url(), '/login') && $request['email'] === "seller-{$country}@example.test");
        $this->assertNotNull($this->configOf($country)->secret('access_token'));
        $this->assertNull($this->configOf('')->secret('access_token'), 'and the token is that account\'s alone');
    }

    #[DataProvider('branches')]
    public function test_the_keys_of_one_branch_are_never_sent_to_another(string $country, string $server): void
    {
        $another = $country === 'AE' ? 'https://m5azn.om' : 'https://m5azn.ae';
        $this->open($country, $another);
        Http::fake();

        try {
            $this->adapterOf($country)->testConnection();
            $this->fail('The keys were sent.');
        } catch (ProviderUnavailableException $refusal) {
            $this->assertSame(translate('m5azn_address_is_of_another_branch'), $refusal->getMessage());
        }

        Http::assertNothingSent();
    }

    public function test_the_account_that_stands_keeps_the_address_it_was_given(): void
    {
        Http::fake([self::BASE . '/api/v1/auth/login' => $this->loginResponse()]);

        $this->assertTrue($this->adapter()->testConnection()->ok);
        Http::assertSent(static fn (Request $request): bool => $request->url() === self::BASE . '/api/v1/auth/login');
    }

    public function test_an_account_whose_sign_in_fails_is_replaced_by_no_other(): void
    {
        $this->open('AE');
        Http::fake(['https://m5azn.ae/*' => Http::response([], 401)]);

        $this->assertFalse($this->adapterOf('AE')->testConnection()->ok);
        Http::assertNotSent(static fn (Request $request): bool => !str_starts_with($request->url(), 'https://m5azn.ae/'));
    }

    public function test_a_balance_is_read_only_through_a_verified_map_and_its_money_is_never_assumed(): void
    {
        Http::fake([self::BASE . '/api/v1/auth/login' => $this->loginResponse(), self::BASE . '/api/services/wallet' => Http::sequence()
            ->push(['data' => ['balance' => '12.345']])->push(['data' => ['balance' => '12.345', 'currency' => 'OMR']])->push('', 500)]);

        $this->assertNull($this->adapter()->walletBalance(), 'nobody has said where the figure is');
        Http::assertNothingSent();

        $this->verifyMap(M5aznFieldMaps::WALLET, ['balance' => 'data.balance', 'currency' => 'data.currency'], [['data' => ['balance' => 1, 'currency' => 'OMR']]]);

        $this->assertSame(['balance' => 12.345, 'currency' => null], $this->adapter()->walletBalance());
        $this->assertSame(['balance' => 12.345, 'currency' => 'OMR'], $this->adapter()->walletBalance());
        $this->assertNull($this->adapter()->walletBalance(), 'a failed reading is no balance of nothing');
    }

    public function test_a_parcels_tracking_is_read_by_its_number_at_m5azn(): void
    {
        $parcel = $this->routeSingleProviderOrder(ProviderCode::M5azn);
        $this->assertSame(translate('m5azn_no_order_to_ask_the_tracking_of'), $this->adapter()->sample(M5aznFieldMaps::TRACKING)['error']);
        $parcel->forceFill(['provider_reference' => '9001'])->save();
        Http::fake([self::BASE . '/api/v1/auth/login' => $this->loginResponse(), self::BASE . '/api/v1/order/tracking/9001' => Http::response(['data' => ['tracking_number' => 'T1', 'status' => 'on the way']])]);

        $sample = $this->adapter()->sample(M5aznFieldMaps::TRACKING);
        $this->assertSame([true, 'data.tracking_number'], [$sample['ok'], $sample['proposal']['tracking_number']]);
        $this->verifyMap(M5aznFieldMaps::TRACKING, $sample['proposal'], [['data' => ['tracking_number' => 'T1', 'status' => 'on the way']]]);

        $this->assertSame(['tracking_number' => 'T1', 'status' => 'on the way'], $this->adapter()->trackingOf($parcel));
    }

    public function test_going_live_waits_for_no_map_it_did_not_wait_for_before(): void
    {
        $this->verifyMap(M5aznFieldMaps::CATALOG, $this->catalogPaths(), $this->catalogFixture());
        $this->verifyMap(M5aznFieldMaps::INVENTORY, ['id' => 'id', 'stock' => 'qty'], [['id' => 1, 'qty' => 2]]);
        $this->verifyMap(M5aznFieldMaps::ORDERS, ['reference' => 'id', 'status' => 'status'], [['id' => 1, 'status' => 'new']]);

        $items = collect(app(GoLiveReadiness::class)->report(ProviderCode::M5azn)->items);

        $this->assertTrue($items->first(static fn (GoLiveItem $item): bool => $item->key === 'field_maps_verified')->status === GoLiveItem::MET);
        $this->assertCount(5, app(FieldMapDefinitions::class)->for(ProviderCode::M5azn));
    }

    public function test_the_roads_the_terms_speak_of_are_twelve_and_oman_to_oman_stands_apart(): void
    {
        $candidates = array_map(static fn (M5aznBranch $branch): array => $branch->candidateDestinations(), M5aznBranch::cases());

        $this->assertSame([6, 6, 0], array_map(count(...), $candidates));
        $this->assertSame([[], [], ['OM']], array_map(static fn (M5aznBranch $branch): array => $branch->conditionalDestinations(), M5aznBranch::cases()));
        $this->assertNotContains('EG', array_merge(...$candidates));
    }
}
