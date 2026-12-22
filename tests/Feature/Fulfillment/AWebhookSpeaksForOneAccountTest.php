<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\EventOutcome;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentEvent;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ShipmentAccounts;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The courier's webhook once two countries have an account with the same carrier: the secret says whose call it is, and a call can only ever
 * reach a shipment that account sent.
 *
 * What an installation with one account answers is WebhookEndpointTest and TorodWebhookTest, which stand as they were.
 */
class AWebhookSpeaksForOneAccountTest extends CourierShipmentsTestCase
{
    private const SECRET_OF = ['SA' => self::SECRETS['webhook_secret'], 'KW' => self::KUWAITI_SECRETS['webhook_secret']];

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheKuwaitiShop();
        $this->openTheKuwaitiAccounts();
    }

    /** @return array<string, array{0: string, 1: string}> the account that signs, and the country whose shipment the call names */
    public static function aCallAboutTheOthersShipment(): array
    {
        return ['the Kuwaiti account about a Saudi parcel' => ['KW', 'SA'], 'the Saudi account about a Kuwaiti parcel' => ['SA', 'KW']];
    }

    /** The call is complete and true in every word -- the right order, the right package, the right cash -- and signed by the wrong company. */
    #[DataProvider('aCallAboutTheOthersShipment')]
    public function test_a_call_signed_by_one_account_changes_no_shipment_of_the_other(string $signer, string $market): void
    {
        $shipments = $this->oneParcelOfEachCountryIsPacked();
        $before = $this->asStored($shipments[$market]);
        ProviderFulfillmentEvent::query()->delete();

        $step = $this->during(function () use ($signer, $shipments, $market): void {
            $this->theCarrierReports('SCANNED_BY_DRIVER_AND_IN_CAR', $shipments[$market], self::SECRET_OF[$signer])->assertOk();
            $this->theCarrierReports('DELIVERED_TO_RECIPIENT', $shipments[$market], self::SECRET_OF[$signer])->assertOk();
            $this->theNextSweep();
        });

        $this->assertSame($before, $this->asStored($shipments[$market]), 'nothing of the shipment moved');
        $this->assertSame([], $step['requests'], 'and neither carrier account was asked about it');
        $events = ProviderFulfillmentEvent::where('source', 'webhook')->get();
        $this->assertSame([[EventOutcome::IGNORED_UNMATCHED, $signer === 'KW' ? 'KW' : '', null]], $events
            ->map(static fn (ProviderFulfillmentEvent $event): array => [$event->outcome, $event->{ShipmentAccounts::COUNTRY_COLUMN}, $event->provider_fulfillment_id])
            ->unique()->values()->all(), 'both calls are kept, under the name of the account that made them');
    }

    /** Numbers are given out per account, so the same package number, the same status and the same second can be two parcels' news at once. */
    public function test_two_parcels_with_one_number_are_told_apart_by_the_secret(): void
    {
        $shipments = $this->oneParcelOfEachCountryIsPacked();
        ProviderFulfillment::query()->update(['provider_secondary_reference' => 'P1']);

        $this->news('KW', 'SCANNED_BY_DRIVER_AND_IN_CAR')->assertOk()->assertJson(['status' => 'accepted']);
        $this->theNextSweep();
        $this->assertSame([FulfillmentStatus::Submitted, FulfillmentStatus::InTransit], [$shipments['SA']->refresh()->status, $shipments['KW']->refresh()->status]);

        $this->news('SA', 'SCANNED_BY_DRIVER_AND_IN_CAR')->assertOk()->assertJson(['status' => 'accepted']);
        $this->news('SA', 'SCANNED_BY_DRIVER_AND_IN_CAR')->assertOk()->assertJson(['status' => 'duplicate']);
        $this->theNextSweep();
        $this->assertSame([FulfillmentStatus::InTransit, FulfillmentStatus::InTransit], [$shipments['SA']->refresh()->status, $shipments['KW']->refresh()->status]);
    }

    /** Nor is a carrier's own class taken at its word: one that names a shipment without asking whose it is moves nothing of another account's. */
    public function test_a_shipment_the_carriers_class_names_is_still_asked_whose_it_is(): void
    {
        $saudi = $this->oneParcelOfEachCountryIsPacked()['SA'];
        $this->useFakeAdapters();
        $itIsOnItsWay = fn (string $signer): TestResponse => $this->postJson(
            '/api/fulfillment-webhooks/torod-point/' . self::SECRET_OF[$signer] . '/lastmile',
            ['ref' => $saudi->refresh()->provider_reference, 'status' => 'in_transit', 'time' => now()->getTimestampMs()],
        );

        $itIsOnItsWay('KW')->assertOk();
        $this->theNextSweep();
        $this->assertSame([FulfillmentStatus::Submitted, 'account_mismatch'], [$saudi->refresh()->status, ProviderFulfillmentEvent::latest('id')->value('outcome_note')]);

        $itIsOnItsWay('SA')->assertOk();
        $this->theNextSweep();
        $this->assertSame(FulfillmentStatus::InTransit, $saudi->refresh()->status);
    }

    /** One door per account: its switch, its webhooks and its allow-list are read from the row whose secret was used, never from the other. */
    public function test_each_account_opens_and_closes_its_own_door(): void
    {
        $everyoneIsAnswered = ['SA' => 200, 'KW' => 200];
        $this->assertSame($everyoneIsAnswered, $this->whoIsAnswered());

        foreach (['SA' => ProviderConnectionManager::PLATFORM_WIDE, 'KW' => 'KW'] as $market => $country) {
            foreach ([['webhooks_enabled' => false], ['webhook_ip_allowlist' => '203.0.113.9']] as $closed) {
                $was = $this->theSettingsOf($country, array_keys($closed));
                $this->change($country, settings: $closed);
                $this->assertSame([$market => 401] + $everyoneIsAnswered, $this->inOrder($this->whoIsAnswered(), $market), json_encode($closed));
                $this->change($country, settings: $was);
            }
            $this->change($country, enabled: false);
            $this->assertSame([$market => 401] + $everyoneIsAnswered, $this->inOrder($this->whoIsAnswered(), $market), 'switched off');
            $this->change($country, enabled: true);
        }
        $this->assertSame($everyoneIsAnswered, $this->whoIsAnswered());
    }

    /** A secret that two companies share says nothing about which of them is calling, so it opens neither door. */
    public function test_a_secret_two_accounts_share_names_neither(): void
    {
        app(ProviderConnectionManager::class)->save(
            provider: ProviderCode::TorodPoint, enabled: null, baseUrl: null, settings: [], secrets: ['webhook_secret' => self::SECRET_OF['SA']], country: 'KW',
        );

        $this->news('SA', 'PENDING')->assertUnauthorized()->assertExactJson(['success' => false, 'message' => 'Unauthorized request']);
        $this->assertSame(0, ProviderFulfillmentEvent::count());
    }

    /** Between the release and its migration an event has nowhere to keep whose call it was, so only the account it always was is answered. */
    public function test_until_an_event_can_name_its_account_only_the_platform_wide_one_is_answered(): void
    {
        DB::table('provider_product_mappings')->where('country', 'KW')->delete();
        DB::table('provider_sync_states')->where('country', 'KW')->delete();
        $this->beforeTheAccountMigrations();

        $this->assertSame(['SA' => 200, 'KW' => 401], $this->whoIsAnswered());
    }

    /** @return array<string, ProviderFulfillment> one cash parcel per country, taken by its own account's warehouse and packed there */
    private function oneParcelOfEachCountryIsPacked(): array
    {
        $this->orderOf('SA', ProviderCode::TorodPoint, 6101, cash: true, total: 60);
        $this->orderOf('KW', ProviderCode::TorodPoint, 6201, cash: true, total: 30.125);
        $this->sweep();
        $shipments = ['SA' => $this->shipmentOf(6101, ProviderCode::TorodPoint), 'KW' => $this->shipmentOf(6201, ProviderCode::TorodPoint)];
        foreach ($shipments as $market => $shipment) {
            $this->theWarehousePacked($shipment, self::SECRET_OF[$market])->assertOk();
        }
        $this->theNextSweep();

        return $shipments;
    }

    /** News of the package both accounts call P1, with nothing else in it that could say whose it is. */
    private function news(string $signer, string $status): TestResponse
    {
        return $this->postJson('/api/fulfillment-webhooks/torod-point/' . self::SECRET_OF[$signer] . '/lastmile', [
            'packageId' => 1, 'newStatus' => $status, 'barcode' => 'P1', 'time' => now()->getTimestampMs(),
        ]);
    }

    /** @return array<string, int> what each account's call is answered with now */
    private function whoIsAnswered(): array
    {
        return array_map(fn (string $signer): int => $this->news($signer, 'PENDING')->getStatusCode(), ['SA' => 'SA', 'KW' => 'KW']);
    }

    /** @param array<string, int> $answers */
    private function inOrder(array $answers, string $first): array
    {
        return [$first => $answers[$first]] + $answers;
    }

    /** @return array<string, mixed> */
    private function theSettingsOf(string $country, array $keys): array
    {
        $account = collect(app(ProviderConnectionManager::class)->accounts(ProviderCode::TorodPoint))->firstWhere('country', $country);

        return collect($keys)->mapWithKeys(static fn (string $key): array => [$key => $account->get($key)])->all();
    }

    private function change(string $country, ?bool $enabled = null, array $settings = []): void
    {
        app(ProviderConnectionManager::class)->save(provider: ProviderCode::TorodPoint, enabled: $enabled, baseUrl: null, settings: $settings, country: $country);
    }

    /** @return array<string, mixed> */
    private function asStored(ProviderFulfillment $shipment): array
    {
        return (array) DB::table('provider_fulfillments')->find($shipment->id);
    }
}
