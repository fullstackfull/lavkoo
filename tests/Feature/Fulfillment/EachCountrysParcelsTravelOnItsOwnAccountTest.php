<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\IntegrationSetting;
use App\Models\ProviderFulfillment;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\ShipmentAccounts;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Storefront\StorefrontContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * m:930, its two carriers: "Integrations (Torod, M5AZN, ...) keep the Saudi account and currency default while another storefront uses its own."
 *
 * The Saudi company's account with each carrier is the platform-wide one, exactly as every installation has it, and Kuwait has one of its own
 * with each. Four cash orders and four prepaid ones, one of each per carrier and per country, go through their whole life side by side, and
 * every request either carrier is sent is read back from the wire: which host it went to, whose keys it carried, and which money its figures
 * are in. Both accounts number their items, their cities and their first order the same, so a call that went out on the wrong account would
 * find something there and be answered.
 *
 * The life is lived three times: with either country first in every run, the sweeps doing the work themselves, and once with one queue worker
 * doing all of it. An account left in force by one shipment and met by the next would show in one of the three.
 *
 * Three more things belong to the same sentence, and each has a case of its own: which account a shipment gets when the two countries do not
 * agree, or the account came later; whose rules decide that an order leaves and who collects its cash; and what happens when its account is gone.
 */
class EachCountrysParcelsTravelOnItsOwnAccountTest extends CourierShipmentsTestCase
{
    private const TOROD = ProviderCode::TorodPoint;

    private const M5AZN = ProviderCode::M5azn;

    private const TOTAL_OF = ['SA' => 60.0, 'KW' => 30.125];

    /** The servers of each account, and the number of the company each belongs to. */
    private const HOSTS = [
        self::SAUDI_SELLER_HOST => 'SA', self::SAUDI_WAREHOUSE_HOST => 'SA', self::SAUDI_LASTMILE_HOST => 'SA',
        'm5azn.ae' => 'KW', 'kuwait-wh.logestechs.com' => 'KW', 'kuwait-lm.logestechs.com' => 'KW',
    ];

    private const COMPANIES = ['714' => 'SA', self::KUWAITI_COMPANY => 'KW'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheKuwaitiShop();
    }

    /** @return array<string, array{0: list<string>, 1: bool}> which country's orders come first, and whether a queue worker does the work */
    public static function bothOrdersAndOneWorker(): array
    {
        return [
            'the Saudi orders first, the sweeps do the work' => [['SA', 'KW'], false],
            'the Kuwaiti orders first, the sweeps do the work' => [['KW', 'SA'], false],
            'one worker does all of it' => [['KW', 'SA'], true],
        ];
    }

    /** @param list<string> $markets */
    #[DataProvider('bothOrdersAndOneWorker')]
    public function test_every_call_of_a_shipments_life_is_made_with_its_own_countrys_account_and_money(array $markets, bool $byAWorker): void
    {
        $this->openTheKuwaitiAccounts();
        if ($byAWorker) {
            $this->oneWorkerDoesTheWork();
        }
        [$first, $second] = $markets;
        $orders = [$first => 6100, $second => 6200];

        $this->assertCalls($markets, [
            'POST /api/v1/auth/login', 'POST /api/v1/auth/login', 'GET /api/public/fulfillment/product?page=1&pageSize=1',
        ], function () use ($markets): void {
            foreach ($markets as $market) {
                foreach (['m5azn', 'torod-point'] as $carrier) {
                    $this->post(route('admin.fulfillment-providers.test', ['provider' => $carrier] + ($market === 'KW' ? ['account' => 'KW'] : [])))->assertRedirect();
                }
            }
        });

        $this->assertCalls(['SA', 'KW'], [
            'GET /api/v1/seller/myproductlist?product_type=local', 'GET /api/v1/seller/myproductlist?product_type=local&page=2', 'GET /api/v1/products/qty-changed?hours=24',
            'GET /api/public/fulfillment/product?page=1&pageSize=100', 'GET /api/public/fulfillment/product?page=1&pageSize=100',
        ], fn () => $this->artisan('fulfillment:sync')->assertSuccessful());
        $this->assertSame([11 => 40, 12 => 25, 21 => 7, 22 => 9], DB::table('products')->orderBy('id')->pluck('current_stock', 'id')->all(), 'each account said how much of its own country\'s goods there is');

        foreach ($orders as $market => $id) {
            $this->orderOf($market, self::TOROD, $id + 1, cash: true, total: self::TOTAL_OF[$market]);
            $this->orderOf($market, self::M5AZN, $id + 2, cash: true, total: self::TOTAL_OF[$market]);
        }
        $sent = $this->assertCalls($markets, [
            'SA' => ['POST /api/public/fulfillment/order: %1-TP1, cash "60.00", to 41125/1335', 'POST /api/v1/orders: %2, cash 60, to SA'],
            'KW' => ['POST /api/public/fulfillment/order: %1-TP1, cash "30.125", to 41125/77', 'POST /api/v1/orders: %2, cash 30.125, to KW'],
        ], fn () => $this->sweep(), $orders);
        $this->assertStringStartsWith($first, $sent[0], 'the country that was to go first did');

        $torod = array_map(fn (int $id): ProviderFulfillment => $this->shipmentOf($id + 1, self::TOROD), $orders);
        $m5azn = array_map(fn (int $id): ProviderFulfillment => $this->shipmentOf($id + 2, self::M5AZN), $orders);
        $this->assertSame(['9001', '9001'], array_values(array_map(static fn (ProviderFulfillment $shipment): string => $shipment->provider_reference, $m5azn)), 'the two books begin with the same number');
        $this->assertSame(['SA' => 'SAR', 'KW' => 'KWD'], $this->inMarketOrder(array_map(static fn (ProviderFulfillment $shipment): string => $shipment->currency, $torod)));

        $secrets = ['SA' => self::SECRETS['webhook_secret'], 'KW' => self::KUWAITI_SECRETS['webhook_secret']];
        $this->assertCalls($markets, [], function () use ($torod, $secrets): void {
            foreach ($torod as $market => $shipment) {
                $this->theWarehousePacked($shipment, $secrets[$market])->assertOk();
            }
            $this->theNextSweep();
        });
        $packages = array_map(static fn (ProviderFulfillment $shipment): ?string => $shipment->refresh()->provider_secondary_reference, $torod);
        $this->assertSame(['SA' => 'P7140001', 'KW' => 'P9650001'], $this->inMarketOrder($packages));
        foreach (['SA' => ['60.00 SAR', '60.000'], 'KW' => ['30.125 KWD', '30.13']] as $market => [$inItsOwnCoins, $inAnothers]) {
            $this->get(route('admin.fulfillment-providers.fulfillments.show', $torod[$market]->id))->assertOk()->assertSee($inItsOwnCoins)->assertDontSee($inAnothers);
        }

        foreach ($torod as $shipment) {
            $this->theParcelIsNow($shipment->reference, 'SCANNED_BY_DRIVER_AND_IN_CAR');
        }
        $this->assertCalls(['SA', 'KW'], [
            'SA' => ['GET /api/orders/9001', 'GET /api/guests/packages/status?barcode=P7140001'],
            'KW' => ['GET /api/orders/9001', 'GET /api/guests/packages/status?barcode=P9650001'],
        ], fn () => $this->poll());

        $this->assertCalls($markets, [
            'SA' => ['POST /api/guests/714/packages/pdf: P7140001'],
            'KW' => ['POST /api/guests/965/packages/pdf: P9650001'],
        ], function () use ($torod, $packages): void {
            foreach ($torod as $market => $shipment) {
                $this->printTheLabel($shipment)->assertRedirect("https://labels.s3.amazonaws.com/{$packages[$market]}.pdf");
            }
        });

        $this->assertCalls($markets, [
            'SA' => ['GET /api/orders/9001', 'GET /api/guests/packages/status?barcode=P7140001'],
            'KW' => ['GET /api/orders/9001', 'GET /api/guests/packages/status?barcode=P9650001'],
        ], function () use ($markets, $torod, $m5azn): void {
            foreach ($markets as $market) {
                $this->press('refresh', $m5azn[$market])->assertRedirect();
                $this->press('refresh', $torod[$market])->assertRedirect();
            }
        });

        $this->assertCalls($markets, [
            'SA' => ['PUT /api/guests/714/packages/P7140001/cancel'],
            'KW' => ['PUT /api/guests/965/packages/P9650001/cancel'],
        ], function () use ($torod): void {
            foreach ($torod as $shipment) {
                $this->press('cancel', $shipment)->assertRedirect();
            }
        });

        $this->assertCalls($markets, [
            'SA' => ['GET /api/guests/packages/status?barcode=P7140001'],
            'KW' => ['GET /api/guests/packages/status?barcode=P9650001'],
        ], function () use ($torod, $secrets): void {
            foreach ($torod as $market => $shipment) {
                $this->theCarrierReports('DELIVERED_TO_RECIPIENT', $shipment, $secrets[$market])->assertOk();
            }
            $this->theNextSweep();
        });
        foreach ($torod as $shipment) {
            $this->assertSame(FulfillmentStatus::Delivered, $shipment->refresh()->status);
        }

        $this->theCreationsThatWereNeverAnswered($markets, $orders);
        $this->theOneThatIsSentAgain($markets, $orders);
        $this->eachAccountKeepsItsOwnToken();
    }

    /**
     * The hardest moment of a shipment: its creation is taken and never answered, on a token that had lapsed. Each is signed in again with its
     * own keys, looked for in its own account's list, and found there.
     *
     * @param list<string> $markets
     * @param array<string, int> $orders
     */
    private function theCreationsThatWereNeverAnswered(array $markets, array $orders): void
    {
        foreach ($orders as $market => $id) {
            $this->orderOf($market, self::TOROD, $id + 3, total: self::TOTAL_OF[$market]);
            $this->orderOf($market, self::M5AZN, $id + 4, total: self::TOTAL_OF[$market]);
            array_push($this->creationsLeftUnanswered, ($id + 3) . '-TP1', (string) ($id + 4));
        }
        $this->tokensToRefuse = [self::SECRETS['m5azn_email'], self::KUWAITI_SECRETS['m5azn_email']];

        $this->assertCalls($markets, [
            'SA' => ['POST /api/public/fulfillment/order: %3-TP1, cash "0.00", to 41125/1335', 'POST /api/v1/orders: %4, cash 0, to SA', 'POST /api/v1/auth/login', 'POST /api/v1/orders: %4, cash 0, to SA'],
            'KW' => ['POST /api/public/fulfillment/order: %3-TP1, cash "0.000", to 41125/77', 'POST /api/v1/orders: %4, cash 0, to KW', 'POST /api/v1/auth/login', 'POST /api/v1/orders: %4, cash 0, to KW'],
        ], fn () => $this->sweep(), $orders);
        $this->assertCalls($markets, ['GET /api/public/fulfillment/order?page=1&pageSize=50', 'GET /api/v1/orders'], fn () => $this->theNextSweep());

        foreach ($orders as $id) {
            foreach ([$id + 3 => self::TOROD, $id + 4 => self::M5AZN] as $order => $provider) {
                $found = $this->shipmentOf($order, $provider);
                $this->assertSame([FulfillmentStatus::Submitted, 1], [$found->status, $found->attempts], 'found in its own account\'s list, never sent again');
            }
        }
    }

    /**
     * A person closes a shipment by hand and sends the goods again: a new shipment, of the same order, on the same account.
     *
     * @param list<string> $markets
     * @param array<string, int> $orders
     */
    private function theOneThatIsSentAgain(array $markets, array $orders): void
    {
        $this->assertCalls($markets, [
            'SA' => ['POST /api/public/fulfillment/order: %3-TP2, cash "0.00", to 41125/1335'],
            'KW' => ['POST /api/public/fulfillment/order: %3-TP2, cash "0.000", to 41125/77'],
        ], function () use ($orders): void {
            foreach ($orders as $id) {
                $closed = $this->shipmentOf($id + 3, self::TOROD);
                $this->press('mark-cancelled', $closed, ['reason' => 'The warehouse confirmed it by telephone.'])->assertRedirect();
                $this->press('redispatch', $closed, ['reason' => 'The original was checked and is closed.', 'original_checked' => '1'])->assertRedirect();
            }
            $this->sweep();
        }, $orders);
    }

    private function eachAccountKeepsItsOwnToken(): void
    {
        foreach (['SA' => [ProviderConnectionManager::PLATFORM_WIDE, self::SECRETS], 'KW' => ['KW', self::KUWAITI_SECRETS]] as $market => [$country, $secrets]) {
            $account = app(ProviderConnectionManager::class)->forAccount(ProviderAccount::ofCountry(provider: self::M5AZN, country: $country))->config(self::M5AZN);

            $this->assertSame(self::tokenOf($secrets['m5azn_email']), $account->secret('access_token'), "{$market} keeps the token it was given");
        }
    }

    /** The country a parcel is going TO does not choose: a Saudi order delivered in Kuwait is the Saudi company's from the first call to the last. */
    public function test_a_parcel_that_crosses_the_border_stays_on_the_account_of_the_shop_that_sold_it(): void
    {
        $this->openTheKuwaitiAccounts();
        config(['fulfillment.providers.m5azn.routes' => ['SA:SA', 'KW:KW', 'SA:KW']]);
        $this->orderOf('SA', self::M5AZN, 6301, order: ['shipping_address_data' => json_encode(self::anAddressInKuwait())]);

        $this->assertCalls(['SA'], ['SA' => ['POST /api/v1/auth/login', 'POST /api/v1/orders: 6301, cash 0, to KW']], fn () => $this->sweep());
        $this->travel(1)->hours();
        $this->assertCalls(['SA'], ['GET /api/orders/9001'], fn () => $this->poll());
    }

    /**
     * An account opened afterwards moves nothing. The order was placed while the platform-wide account served Kuwait, so it is that company's to
     * send and to answer for, whether it had left already or was still waiting on the day.
     */
    public function test_an_order_placed_before_its_country_had_an_account_does_not_move_when_one_is_opened(): void
    {
        config(['fulfillment.providers.m5azn.routes' => ['SA:SA', 'KW:KW', 'SA:KW']]);
        app(ProviderConnectionManager::class)->save(provider: self::M5AZN, enabled: null, baseUrl: null, settings: ['settlement_currencies' => ['SAR', 'KWD']]);
        $this->mappedProduct(provider: self::M5AZN, productId: 31, product: ['storefront_country' => 'KW'], mapping: ['external_id' => '1947299']);
        $this->orderOf('KW', self::M5AZN, 6401, total: 30.125, productId: 31);
        $this->sweep();
        $left = $this->shipmentOf(6401, self::M5AZN);
        $this->assertSame([FulfillmentStatus::Submitted, null], [$left->status, $left->hold_reason]);
        $this->orderOf('KW', self::M5AZN, 6402, total: 30.125, productId: 31);

        $this->openTheKuwaitiAccounts();

        $this->assertCalls(['SA'], ['SA' => ['POST /api/v1/orders: 6402, cash 0, to KW']], fn () => $this->sweep());
        $this->travel(1)->hours();
        $this->assertCalls(['SA'], ['GET /api/orders/9001', 'GET /api/orders/9002'], fn () => $this->poll());
        $this->assertSame(['', ''], ProviderFulfillment::orderBy('id')->pluck(ShipmentAccounts::COUNTRY_COLUMN)->all());
    }

    /** When an order may leave, and whether two carriers may share the cash of one, is agreed with each company for itself. */
    public function test_an_order_follows_the_rules_of_its_own_countrys_account(): void
    {
        $this->openTheKuwaitiAccounts();
        config(['fulfillment.cod.allow_mixed' => true]);
        $agree = static function (?string $country, array $rule): void {
            foreach ([self::TOROD, self::M5AZN] as $provider) {
                app(ProviderConnectionManager::class)->save(provider: $provider, enabled: null, baseUrl: null, settings: $rule, country: $country);
            }
        };

        $agree('KW', ['dispatch_order_statuses' => ['pending']]);
        $agree(null, ['cod_verified' => true]);
        $this->orderOf('SA', self::TOROD, 6701, order: ['order_status' => 'pending']);
        $this->orderOf('KW', self::TOROD, 6702, total: 30.125, order: ['order_status' => 'pending']);
        $this->assertCalls(['KW'], ['POST /api/public/fulfillment/order: 6702-TP1, cash "0.000", to 41125/77'], fn () => $this->sweep());

        foreach (['SA' => 6703, 'KW' => 6704] as $market => $order) {
            $total = self::TOTAL_OF[$market];
            $this->orderOf($market, self::TOROD, $order, cash: true, total: $total, order: ['order_amount' => 2 * $total, 'order_status' => $market === 'KW' ? 'pending' : 'confirmed']);
            $this->aLineOf($market, self::M5AZN, $order, $total);
        }
        $this->assertCalls(['SA'], [
            'POST /api/public/fulfillment/order: 6703-TP1, cash "60.00", to 41125/1335', 'POST /api/v1/auth/login', 'POST /api/v1/orders: 6703, cash 60, to SA',
        ], fn () => $this->sweep());
        $this->assertSame(HoldReason::MIXED_COD_BLOCKED, $this->shipmentOf(6704, self::TOROD)->hold_reason);

        $agree('KW', ['cod_verified' => true]);
        $this->assertCalls(['KW'], [
            'POST /api/public/fulfillment/order: 6704-TP1, cash "30.125", to 41125/77', 'POST /api/v1/auth/login', 'POST /api/v1/orders: 6704, cash 30.125, to KW',
        ], fn () => $this->theNextSweep());
    }

    /** No account is used in the place of one that is gone: what had not left waits, what had is not spoken of, and a person is told why. */
    public function test_a_shipment_whose_account_is_gone_is_refused_with_a_reason_and_no_other_account_speaks_for_it(): void
    {
        $this->openTheKuwaitiAccounts();
        $this->orderOf('KW', self::TOROD, 6501, total: 30.125);
        $this->orderOf('KW', self::M5AZN, 6502, total: 30.125);
        $this->sweep();
        [$torod, $m5azn] = [$this->shipmentOf(6501, self::TOROD), $this->shipmentOf(6502, self::M5AZN)];
        $this->theWarehousePacked($torod, self::KUWAITI_SECRETS['webhook_secret'])->assertOk();
        $this->theNextSweep();
        $this->orderOf('KW', self::TOROD, 6503, total: 30.125);

        IntegrationSetting::where('country', 'KW')->delete();
        app()->forgetInstance(ProviderConnectionManager::class);

        $this->travel(1)->hours();
        $this->assertCalls([], [], function () use ($torod, $m5azn): void {
            $this->sweep();
            $this->poll();
            $this->printTheLabel($torod->refresh())->assertRedirect();
            $this->assertStringContainsString(translate('provider_account_missing'), $this->whatThePersonWasTold());
            $this->press('refresh', $m5azn)->assertRedirect();
            $this->assertStringContainsString(translate('provider_account_missing'), $this->whatThePersonWasTold());
            $this->press('cancel', $torod)->assertRedirect();
            $this->theNextSweep();
        });

        $waiting = $this->shipmentOf(6503, self::TOROD);
        $this->assertSame([FulfillmentStatus::Held, HoldReason::ACCOUNT_MISSING], [$waiting->status, $waiting->hold_reason]);
        $this->assertSame([FulfillmentStatus::Submitted, FulfillmentStatus::Submitted], [$torod->refresh()->status, $m5azn->refresh()->status], 'nothing was made up about the two that had left');
    }

    /**
     * What one step sent to the carriers, against what each account was to be sent, in the order the accounts are served in.
     *
     * @param list<string> $markets the accounts that are spoken on
     * @param array<int|string, mixed> $calls the calls every one of them makes, or a list of its own for each; %1 is the first order of that market
     * @param array<string, int> $orders the number each market's orders are counted from
     * @return list<string> the calls, as they were made
     */
    private function assertCalls(array $markets, array $calls, callable $step, array $orders = []): array
    {
        $made = array_map($this->describe(...), $this->during(function () use ($step): void {
            $step();
            $this->theWorkerCatchesUp();
        })['requests']);

        $expected = [];
        foreach ($markets as $market) {
            foreach ($calls[$market] ?? $calls as $call) {
                $expected[] = "{$market} " . preg_replace_callback('/%(\d)/', static fn (array $nth): string => (string) ($orders[$market] + (int) $nth[1]), $call);
            }
        }

        $byAccount = static fn (array $list): array => collect($list)->groupBy(static fn (string $call): string => substr($call, 0, 2))->map->all()->sortKeys()->all();
        $this->assertSame($byAccount($expected), $byAccount($made));

        return $made;
    }

    /** One request, as "whose account, what was asked, and the figures of it". */
    private function describe(array $request): string
    {
        $parts = parse_url($request['url']);
        $body = (array) json_decode($request['body'], true);
        $said = match (true) {
            isset($body['invoiceNumber']) => ": {$body['invoiceNumber']}, cash \"{$body['cod']}\", to {$body['receiverAddress']['cityId']}/{$body['receiverAddress']['regionId']}",
            isset($body['cod_amount']) => ": {$body['id']}, cash {$body['cod_amount']}, to {$body['shipping_info']['country_code']}",
            isset($body['barcodes']) => ': ' . implode(' ', $body['barcodes']),
            default => '',
        };

        return $this->accountOf($request, $parts) . " {$request['method']} {$parts['path']}" . (isset($parts['query']) ? "?{$parts['query']}" : '') . $said;
    }

    /**
     * Whose account a request was made on: the account its host belongs to, where every key and company number it carries belongs to that one too.
     *
     * @param array{method: string, url: string, headers: array<string, string>, body: string} $request
     * @param array<string, mixed> $parts
     */
    private function accountOf(array $request, array $parts): string
    {
        $host = self::HOSTS[$parts['host']] ?? "nobody's host {$parts['host']}";
        $carried = implode("\n", $request['headers']) . "\n" . $request['body'];
        $keys = array_keys(array_filter(self::keysOfEachAccount(), static fn (array $keys): bool => Str::contains($carried, $keys)));
        $companies = array_filter([$request['headers']['company-id'] ?? null, Str::match('#/guests/(\d+)/#', $parts['path']) ?: null]);
        $named = array_values(array_unique([...$keys, ...array_map(static fn (string $company): string => self::COMPANIES[$company] ?? "company {$company}", $companies)]));

        return $named === [$host] ? $host : "MIXED: the host of {$host} with what belongs to " . (implode(' and ', $named) ?: 'nobody');
    }

    /** @return array<string, list<string>> */
    private static function keysOfEachAccount(): array
    {
        return array_map(
            static fn (array $secrets): array => [...array_values($secrets), self::tokenOf($secrets['m5azn_email'])],
            ['SA' => self::SECRETS, 'KW' => self::KUWAITI_SECRETS],
        );
    }

    /** @param array<string, mixed> $byMarket */
    private function inMarketOrder(array $byMarket): array
    {
        return ['SA' => $byMarket['SA'], 'KW' => $byMarket['KW']];
    }

    /** The queue as a server runs it: jobs wait in a table until one worker takes them all, one after another, in one process. */
    private function oneWorkerDoesTheWork(): void
    {
        require_once database_path('migrations/2022_04_19_095926_create_jobs_table.php');
        (new \CreateJobsTable())->up();
        config(['queue.default' => 'database', 'queue.connections.database' => ['driver' => 'database', 'table' => 'jobs', 'queue' => 'default', 'retry_after' => 600, 'after_commit' => false]]);
        app()->forgetInstance('queue');
        Queue::clearResolvedInstance('queue');
    }

    private function theWorkerCatchesUp(): void
    {
        if (config('queue.default') !== 'database') {
            return;
        }

        app()->forgetInstance(StorefrontContext::class);
        // No bound of its own: the worker would count what every test before this one left in the process, and go home with 12.
        $exit = Artisan::call('queue:work', ['--queue' => 'fulfillment', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 0]);
        $this->assertSame(0, $exit, Artisan::output());
        $this->assertSame(0, DB::table('jobs')->where('available_at', '<=', now()->getTimestamp())->count(), 'the worker left nothing that was due');
    }

    private function whatThePersonWasTold(): string
    {
        return (string) json_encode(session()->all(), JSON_UNESCAPED_UNICODE);
    }
}
