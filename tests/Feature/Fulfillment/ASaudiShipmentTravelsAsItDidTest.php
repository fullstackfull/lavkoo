<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\ProviderCode;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Support\WhatACourierIsPaidIn;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * c:353: the Saudi account keeps today's values as defaults stated for IT, and what a carrier is sent for it stays byte for byte the same.
 *
 * On a platform where no country has an account of its own, every request either carrier is sent is the one it was sent before a second account
 * was possible -- address, headers and body -- and no step asks the database more often than it did. What the account is known by, the riyal and
 * the Kingdom, is its own: a second country's account of the same carrier inherits neither, and a platform configured for another currency does
 * not make this account settle in it.
 *
 * Both files under `tests/Fixtures/SaudiGolden` were recorded at 510baca6, the commit before shipments were bound to an account, by driving
 * this same life there. The credentials and the customer's
 * number in them are the names of this test's own made-up ones, never their text.
 *
 * To record again (only for a change the owner approved): RECORD_SAUDI_GOLDEN=1 vendor/bin/phpunit tests/Feature/Fulfillment/ASaudiShipmentTravelsAsItDidTest.php,
 * once on SQLite and once on MySQL or MariaDB, because the two engines answer a question about a column with a different number of queries.
 */
class ASaudiShipmentTravelsAsItDidTest extends CourierShipmentsTestCase
{
    private const WIRE = 'couriers_on_the_wire';

    private const QUERIES = 'couriers_queries_per_step';

    /** Named in the recording and not written there, so no file carries a whole number: what is compared is the spelling in front of them. */
    private const NINE_DIGITS_OF_THE_CUSTOMERS_NUMBER = '551234567';

    private const TOROD = ProviderCode::TorodPoint;

    private const M5AZN = ProviderCode::M5azn;

    public function test_every_request_of_its_life_is_the_one_it_was_and_no_step_asks_the_database_more_often(): void
    {
        $this->assertTheLifeIsTheRecordedOne();
    }

    public function test_the_same_holds_while_the_two_account_migrations_have_not_run_yet(): void
    {
        $this->beforeTheAccountMigrations();

        $this->assertTheLifeIsTheRecordedOne();
    }

    private function assertTheLifeIsTheRecordedOne(): void
    {
        $life = $this->theWholeLife();

        $this->assertSameAsRecorded(self::WIRE, array_map(fn (array $step): array => array_map($this->withoutCredentialsOrNumber(...), $step['requests']), $life));
        $this->assertNoStepAsksMoreOften(array_map(static fn (array $step): int => $step['queries'], $life));
    }

    public function test_the_saudi_account_states_its_country_and_its_currency_and_a_second_countrys_inherits_neither(): void
    {
        $connections = app(ProviderConnectionManager::class);

        foreach ([self::TOROD, self::M5AZN] as $carrier) {
            $connections->save(provider: $carrier, enabled: null, baseUrl: null, settings: [], country: 'KW');
            [$saudi, $kuwaiti] = [$connections->config($carrier, 'SA'), $connections->config($carrier, 'KW')];

            $this->assertSame(['SA', ['SAR']], [$saudi->string('storefront_country'), $saudi->list(WhatACourierIsPaidIn::SETTLEMENT_CURRENCIES)]);
            $this->assertSame('KW', $kuwaiti->country);
            $this->assertSame([], array_intersect(['SA', 'SAR', 'Saudi Arabia'], Arr::flatten($kuwaiti->settings())), 'nothing Saudi is in an account that only shares its carrier');

            config(['fulfillment.currency' => 'KWD']);
            $this->assertSame([['SAR'], ['KWD']], [WhatACourierIsPaidIn::settledBy($saudi), WhatACourierIsPaidIn::settledBy($kuwaiti)], 'an account with no list settles in what the platform is configured for');
            config(['fulfillment.currency' => 'SAR']);
        }
    }

    /** The figures could be converted and the stamp would agree with them. What stops the shipment is that this account pays out in riyals. */
    public function test_a_platform_configured_for_another_currency_has_the_saudi_accounts_shipments_held_and_nothing_sent(): void
    {
        $this->multiCurrencyUsdBase();
        DB::table('currencies')->insert(['id' => 3, 'name' => 'Kuwaiti Dinar', 'code' => 'KWD', 'symbol' => 'KWD', 'exchange_rate' => 0.308, 'status' => 1]);
        Cache::flush();
        config(['fulfillment.currency' => 'KWD']);
        $this->orderOf('SA', self::TOROD, 5101, cash: true);
        $this->orderOf('SA', self::M5AZN, 5102);

        $sent = $this->during(fn () => $this->sweep())['requests'];

        $this->assertSame([], $sent, 'neither carrier is asked for anything, a login included');
        foreach ([[5101, self::TOROD], [5102, self::M5AZN]] as [$order, $carrier]) {
            $shipment = $this->shipmentOf($order, $carrier);
            $this->assertSame([FulfillmentStatus::Held, HoldReason::CURRENCY_UNCONVERTIBLE, 'KWD'], [$shipment->status, $shipment->hold_reason, $shipment->currency]);
        }
    }

    /** @return array<string, array{requests: list<array<string, mixed>>, queries: int}> */
    private function theWholeLife(): array
    {
        $life = [
            'both accounts tested from the panel' => $this->during(function (): void {
                $this->post(route('admin.fulfillment-providers.test', ['provider' => 'm5azn']))->assertRedirect();
                $this->post(route('admin.fulfillment-providers.test', ['provider' => 'torod-point']))->assertRedirect();
            }),
            'the catalogues and the stock are read' => $this->during(fn () => $this->artisan('fulfillment:sync')->assertSuccessful()),
        ];

        $this->placedOrder(self::TOROD, 5001, cash: true);
        $this->placedOrder(self::M5AZN, 5002, cash: true, lineTotal: 119.9);
        $life['two cash orders are routed and sent'] = $this->during(fn () => $this->sweep());
        $torod = $this->shipmentOf(5001, self::TOROD);
        $m5azn = $this->shipmentOf(5002, self::M5AZN);
        $this->assertSame([FulfillmentStatus::Submitted, FulfillmentStatus::Submitted], [$torod->status, $m5azn->status], "held for: {$torod->hold_reason} / {$m5azn->hold_reason}");

        $secret = self::SECRETS['webhook_secret'];
        $life['the warehouse packs the parcel'] = $this->during(function () use ($torod, $secret): void {
            $this->theWarehousePacked($torod, $secret)->assertOk();
            $this->theNextSweep();
        });
        $torod->refresh();
        $this->assertNotNull($torod->provider_secondary_reference, 'the package is known from here on');

        $this->theParcelIsNow($torod->reference, 'SCANNED_BY_DRIVER_AND_IN_CAR');
        $life['both are asked about'] = $this->during(fn () => $this->poll());
        $life['the waybill is fetched'] = $this->during(fn () => $this->printTheLabel($torod)->assertRedirect("https://labels.s3.amazonaws.com/{$torod->provider_secondary_reference}.pdf"));
        $life['a cancellation is asked of each'] = $this->during(function () use ($torod, $m5azn): void {
            $this->press('cancel', $torod)->assertRedirect();
            $this->press('cancel', $m5azn)->assertRedirect();
        });
        $life['the delivery is reported and confirmed'] = $this->during(function () use ($torod, $secret): void {
            $this->theCarrierReports('DELIVERED_TO_RECIPIENT', $torod, $secret)->assertOk();
            $this->theNextSweep();
        });
        $this->assertSame(FulfillmentStatus::Delivered, $torod->refresh()->status);

        $this->placedOrder(self::TOROD, 5003);
        $this->placedOrder(self::M5AZN, 5004);
        $this->creationsLeftUnanswered = ['5003-TP1', '5004'];
        $this->tokensToRefuse = [self::SECRETS['m5azn_email']];
        $life['two prepaid orders are sent, one token having lapsed, and neither creation is answered'] = $this->during(fn () => $this->sweep());
        $life['both are looked for in the order lists'] = $this->during(fn () => $this->theNextSweep());

        foreach ([[5003, self::TOROD], [5004, self::M5AZN]] as [$order, $provider]) {
            $found = $this->shipmentOf($order, $provider);
            $this->assertSame([FulfillmentStatus::Submitted, 1], [$found->status, $found->attempts], 'found in the list, never sent again');
        }

        return $life;
    }

    /** @param array{method: string, url: string, headers: array<string, string>, body: string} $request */
    private function withoutCredentialsOrNumber(array $request): array
    {
        $names = [];
        foreach (self::SECRETS as $name => $secret) {
            $names[self::tokenOf($secret)] = "<the token of {$name}>";
        }
        foreach (self::SECRETS as $name => $secret) {
            $names[$secret] = "<{$name}>";
        }
        $names[self::NINE_DIGITS_OF_THE_CUSTOMERS_NUMBER] = '<nine digits>';
        $named = static fn (string $text): string => str_replace(array_keys($names), array_values($names), $text);

        return ['url' => $named($request['url']), 'headers' => array_map($named, $request['headers']), 'body' => $named($request['body'])] + $request;
    }

    /** @param array<string, mixed> $actual */
    private function assertSameAsRecorded(string $name, array $actual): void
    {
        $encoded = json_encode($actual, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (getenv('RECORD_SAUDI_GOLDEN') === '1') {
            file_put_contents($this->recording($name), $encoded . "\n");
        }

        $this->assertSame(rtrim((string) file_get_contents($this->recording($name))), $encoded, 'a request to a carrier is not the one it was');
    }

    /** @param array<string, int> $queries */
    private function assertNoStepAsksMoreOften(array $queries): void
    {
        $engine = DB::connection()->getDriverName() === 'sqlite' ? 'sqlite' : 'mysql';
        $file = $this->recording(self::QUERIES);
        $recorded = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

        if (getenv('RECORD_SAUDI_GOLDEN') === '1') {
            $recorded[$engine] = $queries;
            ksort($recorded);
            file_put_contents($file, json_encode($recorded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
        }

        $this->assertSame(array_keys($recorded[$engine]), array_keys($queries), 'the same steps');
        $askedMoreOften = array_filter($queries, static fn (int $count, string $step): bool => $count > $recorded[$engine][$step], ARRAY_FILTER_USE_BOTH);
        $this->assertSame([], $askedMoreOften, 'the database was asked this often: ' . json_encode(array_intersect_key($recorded[$engine], $askedMoreOften)));
    }

    private function recording(string $name): string
    {
        return dirname(__DIR__, 2) . '/Fixtures/SaudiGolden/' . $name . '.json';
    }
}
