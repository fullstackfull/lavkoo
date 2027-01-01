<?php

namespace Tests\Feature\Fulfillment;

use App\Enums\Fulfillment\CarrierOperation;
use App\Enums\Fulfillment\FulfillmentStatus;
use App\Enums\Fulfillment\HoldReason;
use App\Enums\Fulfillment\MappingStatus;
use App\Enums\Fulfillment\OperationMode;
use App\Enums\Fulfillment\PaymentMode;
use App\Enums\Fulfillment\ProviderCode;
use App\Models\ProviderCatalogItem;
use App\Models\ProviderFulfillment;
use App\Models\ProviderFulfillmentItem;
use App\Models\ProviderProductMapping;
use App\Services\Fulfillment\Data\PreflightResult;
use App\Services\Fulfillment\Data\SubmissionResult;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Decision\Accounts\StandingOfAccounts;
use App\Services\Fulfillment\Decision\Accounts\WhatAnAccountMayDo;
use App\Services\Fulfillment\Decision\Data\AccountOfACompany;
use App\Services\Fulfillment\Decision\Data\RoadAnswer;
use App\Services\Fulfillment\Exceptions\ProviderUnavailableException;
use App\Services\Fulfillment\FieldMapStore;
use App\Services\Fulfillment\ProviderConnectionManager;
use App\Services\Fulfillment\Providers\M5azn\M5aznBranch;
use App\Services\Fulfillment\Providers\M5azn\M5aznOrderNumbers;
use App\Services\Fulfillment\ProviderRegistry;
use App\Services\Fulfillment\Support\ProviderAccount;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Fulfillment\ProvesCash;

/** Which parcel may leave on which account of M5AZN, and under which number. The contracts here are made up and every answer is a simulator's. */
class M5aznRoadsAndParcelsTest extends M5aznAccountsTestCase
{
    use ProvesCash;

    private const MONEY = ['SA' => 'SAR', 'AE' => 'AED', 'OM' => 'OMR', 'KW' => 'KWD'];

    private const PROOF = ['terms_say' => true, 'is_proved' => true, 'proof' => 'made-up contract 1'];

    private const CASH_PROOF = ['cash_terms_say' => true, 'cash_is_proved' => true, 'cash_proof' => 'made-up contract 1'];

    /** @return iterable<string, array{string, string}> */
    public static function candidates(): iterable
    {
        foreach ([M5aznBranch::SaudiArabia, M5aznBranch::Emirates] as $branch) {
            foreach ($branch->candidateDestinations() as $to) {
                yield "{$branch->value}:{$to}" => [$branch->value, $to];
            }
        }
    }

    public function test_the_candidates_are_twelve(): void
    {
        $this->assertCount(12, iterator_to_array(self::candidates()));
        $this->assertCount(12, app(ProviderRegistry::class)->describe('m5azn')->roads);
    }

    #[DataProvider('candidates')]
    public function test_a_candidate_is_closed_until_it_is_proved_and_chosen_and_then_opens_alone(string $from, string $to): void
    {
        $account = $this->openFurther($from, 'made-up', self::MONEY[$from], 'KW');
        $road = $this->road($account, $from, $to);
        $this->assertSame([true, null, null, false, false], [$road->termsSay, $road->proved, $road->chosen, $road->isOpen, $road->takesCash], 'the terms are cited, and nothing else is known');

        $this->may()->chooseRoad($this->named($account), $from, $to, isOpen: true);
        $this->assertFalse($this->road($account, $from, $to)->isOpen, 'choosing proves nothing');

        $this->may()->writeRoad($this->named($account), $from, $to, self::PROOF);
        $this->assertTrue($this->road($account, $from, $to)->isOpen);
        $this->assertFalse($this->road($account, $from, $to)->takesCash, 'an open road is not cash at its door');
        foreach (self::candidates() as [$otherFrom, $otherTo]) {
            $this->assertSame([$otherFrom, $otherTo] === [$from, $to], $this->road($account, $otherFrom, $otherTo)->isOpen);
        }

        $this->may()->writeRoad($this->named($account), $from, $to, self::CASH_PROOF);
        $this->may()->chooseCash($this->named($account), $from, $to, isOpen: true);
        $this->assertFalse($this->road($account, $from, $to)->takesCash, 'nobody proved that the account pays out its cash');
        $this->provesCash('m5azn', $account->id);
        $this->assertTrue($this->road($account, $from, $to)->takesCash);

        $this->may()->chooseRoad($this->named($account), $from, $to, isOpen: false);
        $this->assertSame([false, false], [$this->road($account, $from, $to)->isOpen, $this->road($account, $from, $to)->takesCash], 'leave taken back');
    }

    public function test_oman_has_no_road_and_its_own_stands_apart_as_what_is_missing(): void
    {
        $account = $this->openFurther('OM', 'made-up', 'OMR', 'OM');
        $described = app(ProviderRegistry::class)->describe('m5azn');

        $this->assertNull($described->road('OM', 'OM', 'OM'));
        $this->assertContains('m5azn_missing_roads_of_oman', $described->branch('OM')->missing);
        $this->assertSame([null, false], [$this->road($account, 'OM', 'OM')->termsSay, $this->road($account, 'OM', 'OM')->isOpen]);
    }

    public function test_a_road_nobody_wrote_terms_for_is_added_by_a_person_and_needs_no_code(): void
    {
        config(['gcc.storefronts.phone.EG' => ['country_code' => '20', 'trunk_zero' => true, 'national_length' => 10, 'pattern' => '/^1\d{9}$/']]);
        $account = $this->openFurther('SA', 'made-up', 'SAR', 'EG');
        $parcel = $this->parcelOf($account, 'EG');
        $this->assertHeld(HoldReason::ROUTE_UNSUPPORTED, $this->judge($account, $parcel));

        $this->openRoad($account, 'SA', 'EG');

        $this->assertTrue($this->judge($account, $parcel)->ok);
    }

    public function test_one_open_road_lets_its_own_parcels_leave_and_no_others(): void
    {
        $account = $this->openFurther('AE', 'made-up', 'AED', 'KW');
        $this->openRoad($account, 'AE', 'KW');

        $this->assertTrue($this->judge($account, $this->parcelOf($account, 'KW'))->ok);
        $this->assertHeld(HoldReason::ROUTE_UNSUPPORTED, $this->judge($account, $this->parcelOf($account, 'QA', order: 301)));
    }

    public function test_cash_needs_its_own_word_its_own_money_and_goods_of_the_branch(): void
    {
        $account = $this->openFurther('AE', 'made-up', 'AED', 'AE');
        $this->openRoad($account, 'AE', 'AE');
        $cash = $this->parcelOf($account, 'AE', cash: 'AED');
        $this->assertHeld(HoldReason::ROUTE_UNSUPPORTED, $this->judge($account, $cash));

        $this->openCash($account, 'AE', 'AE');
        $this->assertTrue($this->judge($account, $cash)->ok);
        $this->assertHeld(HoldReason::CURRENCY_UNCONVERTIBLE, $this->judge($account, $this->parcelOf($account, 'AE', order: 301, cash: 'SAR')));

        $this->may()->writeRoad($this->named($account), 'AE', 'AE', ['most_cash' => 10]);
        $this->assertHeld(HoldReason::ROUTE_UNSUPPORTED, $this->judge($account, $cash));
    }

    public function test_goods_from_china_go_without_cash_and_in_parcels_of_their_own(): void
    {
        $account = $this->openFurther('SA', 'made-up', 'SAR', 'SA');
        $this->openRoad($account, 'SA', 'SA');
        $this->openCash($account, 'SA', 'SA');

        $this->assertTrue($this->judge($account, $this->parcelOf($account, 'SA', supplies: ['ali_express']))->ok);
        $this->assertHeld(HoldReason::ROUTE_UNSUPPORTED, $this->judge($account, $this->parcelOf($account, 'SA', order: 301, cash: 'SAR', supplies: ['ali_express'])));
        $this->assertHeld(HoldReason::ROUTE_UNSUPPORTED, $this->judge($account, $this->parcelOf($account, 'SA', order: 302, cash: 'SAR', supplies: [null])));
        $this->assertHeld(HoldReason::PROVIDER_NOT_READY, $this->judge($account, $this->parcelOf($account, 'SA', order: 303, supplies: ['local', 'ali_express'])));
    }

    public function test_the_list_an_item_was_asked_for_in_is_kept_with_it(): void
    {
        $account = $this->openFurther('SA', 'made-up', 'SAR', 'SA', ['catalog_product_type' => 'local,ali_express']);
        $this->allow($account, CarrierOperation::ReadCatalogue, OperationMode::ReadOnly);
        Http::fake(['https://m5azn.com/api/v1/auth/login' => $this->loginResponse(), 'https://m5azn.com/api/v1/seller/myproductlist*' => static fn (Request $request) => Http::response([
            'data' => [['id' => $request['product_type'] === 'local' ? 1 : 2, 'name' => 'x', 'sku' => 'x']],
        ])]);

        $this->adapterUnder($account)->syncCatalog();

        $this->assertSame(['1' => 'local', '2' => 'ali_express'], ProviderCatalogItem::pluck('product_type', 'external_id')->all());
    }

    public function test_goods_in_oman_are_sold_and_paid_for_in_another_market(): void
    {
        $account = $this->openFurther('OM', 'made-up', 'OMR', 'KW');
        CarrierAccountBook::of('m5azn')->save(id: $account->id, facts: ['cash_currency' => 'KWD']);
        $this->openRoad($account, 'OM', 'KW');
        $this->openCash($account, 'OM', 'KW');

        $this->assertTrue($this->configUnder($account)->servesTheShopOf('KW'));
        $this->assertFalse($this->configUnder($account)->servesTheShopOf('OM'));
        $this->assertTrue($this->judge($account, $this->parcelOf($account, 'KW', cash: 'KWD'))->ok);
    }

    public function test_an_omani_amount_is_sent_to_omans_server_with_its_three_decimals(): void
    {
        $account = $this->sendingAccount('OM', 'OMR', 'OM');
        $this->openCash($account, 'OM', 'OM');
        Http::fake(['https://m5azn.om/api/v1/auth/login' => $this->loginResponse(), 'https://m5azn.om/api/v1/orders' => Http::response(['data' => ['id' => 77]])]);

        $this->send($account, $this->parcelOf($account, 'OM', cash: 'OMR', amount: 12.345));

        Http::assertSent(static fn (Request $request): bool => $request->url() === 'https://m5azn.om/api/v1/orders' && $request['cod_amount'] === 12.345 && $request['total'] === 12.345 && $request['payment_method'] === 'cod');
    }

    public function test_an_order_is_sent_only_where_the_owner_opened_sending(): void
    {
        $account = $this->openFurther('AE', 'made-up', 'AED', 'AE');
        Http::fake(['https://m5azn.ae/api/v1/auth/login' => $this->loginResponse(), '*' => Http::response([], 500)]);

        try {
            $this->send($account, $this->parcelOf($account, 'AE'));
        } catch (ProviderUnavailableException) {
            // Refused at the door.
        }

        Http::assertNotSent(static fn (Request $request): bool => str_ends_with($request->url(), '/orders'));
    }

    public function test_a_stopped_account_books_nothing_new(): void
    {
        $account = $this->sendingAccount('SA', 'SAR', 'SA');
        $parcel = $this->parcelOf($account, 'SA');
        $this->assertTrue($this->judge($account, $parcel)->ok);

        CarrierAccountBook::of('m5azn')->stop(id: $account->id, because: 'made-up', by: null);

        $this->assertHeld(HoldReason::PROVIDER_NOT_READY, $this->judge($account, $parcel));
    }

    public function test_every_parcel_of_an_account_has_a_number_of_its_own_and_keeps_it(): void
    {
        $account = $this->openFurther('SA', 'made-up', 'SAR', 'SA');
        $another = $this->openFurther('SA', 'another', 'SAR', 'KW');
        $numbers = app(M5aznOrderNumbers::class);
        $first = $this->parcelOf($account, 'SA', order: 300);
        $second = $this->parcelOf($account, 'SA', order: 300, generation: 2);
        $this->makeOrder(30002);

        $this->assertSame(300, $numbers->take($first, $this->configUnder($account)));
        $this->assertSame(30001, $numbers->wouldBe($second, $this->configUnder($account)));
        $this->assertSame(0, DB::table('m5azn_order_numbers')->where('provider_fulfillment_id', $second->id)->count(), 'a rehearsal takes none');
        $this->assertSame(30001, $numbers->take($second, $this->configUnder($account)));
        $this->assertSame(30001, $numbers->take($second, $this->configUnder($account)), 'a second attempt keeps it');
        $this->assertSame(30003, $numbers->take($this->parcelOf($account, 'SA', order: 300, generation: 3), $this->configUnder($account)), 'and the number of another order is left to that order');

        $theirs = $this->parcelOf($another, 'SA', order: 305);
        CarrierAccountBook::of('m5azn')->save(id: $another->id, settings: [M5aznOrderNumbers::OFFSET => 5_000_000]);
        $this->assertSame(5_000_305, $numbers->take($theirs, $this->configUnder($another)), 'a shop that shares the account with another installation counts from further on');
    }

    public function test_the_same_number_in_two_accounts_is_two_numbers(): void
    {
        $account = $this->openFurther('SA', 'made-up', 'SAR', 'SA');
        $another = $this->openFurther('SA', 'another', 'SAR', 'SA');
        $parcel = $this->parcelOf($account, 'SA', order: 300);
        DB::table('m5azn_order_numbers')->insert(['account_id' => $another->id, 'number' => 300, 'order_id' => 300, 'provider_fulfillment_id' => 9_999]);

        $this->assertSame(300, app(M5aznOrderNumbers::class)->take($parcel, $this->configUnder($account)));
    }

    public function test_a_second_parcel_whose_answer_was_lost_is_found_by_its_own_number(): void
    {
        $account = $this->sendingAccount('SA', 'SAR', 'SA');
        $this->allow($account, CarrierOperation::Track, OperationMode::ReadOnly);
        $maps = app(FieldMapStore::class)->forAccount($account);
        $maps->save(ProviderCode::M5azn, 'orders', ['external_order_id' => 'our_id', 'reference' => 'id', 'status' => 'status'], 'data');
        $this->assertSame([], $maps->verify(ProviderCode::M5azn, 'orders', [['our_id' => '1', 'id' => 'a', 'status' => 'new']], ['status']));
        $parcel = $this->parcelOf($account, 'SA', order: 300, generation: 2);
        app(M5aznOrderNumbers::class)->take($parcel, $this->configUnder($account));
        Http::fake(['https://m5azn.com/api/v1/auth/login' => $this->loginResponse(), 'https://m5azn.com/api/v1/orders' => Http::response(['data' => [
            ['our_id' => '300', 'id' => 'the-first', 'status' => 'new'], ['our_id' => '30001', 'id' => 'the-second', 'status' => 'new'],
        ]])]);

        $this->assertSame('the-second', $this->adapterUnder($account)->reconcileSubmission($parcel)->providerReference);
    }

    public function test_the_account_that_stood_before_sends_the_orders_number_and_is_asked_nothing(): void
    {
        $standing = app(ProviderConnectionManager::class)->config(ProviderCode::M5azn);
        $parcel = $this->parcelOf($standing->account(), 'SA', order: 300, generation: 2);

        $this->assertNull(app(M5aznOrderNumbers::class)->take($parcel, $standing));
        $this->assertSame(0, DB::table('m5azn_order_numbers')->count());
        $this->assertTrue($this->adapter()->preflight($parcel)->ok);
    }

    public function test_the_owner_may_close_the_road_of_the_account_that_stood_before(): void
    {
        $standing = app(ProviderConnectionManager::class)->config(ProviderCode::M5azn);
        $parcel = $this->parcelOf($standing->account(), 'SA');
        $this->openFurther('OM', 'made-up', 'OMR', 'OM');
        $this->assertTrue($this->adapter()->preflight($parcel)->ok, 'a further account changes nothing for it');

        $this->may()->chooseRoad($this->named($standing->account()), 'SA', 'SA', isOpen: false);

        $this->assertHeld(HoldReason::ROUTE_UNSUPPORTED, $this->adapter()->preflight($parcel));
    }

    private function may(): WhatAnAccountMayDo
    {
        return app(WhatAnAccountMayDo::class);
    }

    private function named(ProviderAccount $account): AccountOfACompany
    {
        return new AccountOfACompany(provider: 'm5azn', id: $account->id);
    }

    private function road(ProviderAccount $account, string $from, string $to): RoadAnswer
    {
        return app(StandingOfAccounts::class)->of($this->named($account))->road($from, $to);
    }

    private function openRoad(ProviderAccount $account, string $from, string $to): void
    {
        $this->may()->writeRoad($this->named($account), $from, $to, self::PROOF);
        $this->may()->chooseRoad($this->named($account), $from, $to, isOpen: true);
    }

    private function openCash(ProviderAccount $account, string $from, string $to): void
    {
        $this->may()->writeRoad($this->named($account), $from, $to, self::CASH_PROOF);
        $this->may()->chooseCash($this->named($account), $from, $to, isOpen: true);
        $this->provesCash('m5azn', $account->id);
    }

    private function sendingAccount(string $branch, string $currency, string $shop): ProviderAccount
    {
        $account = $this->openFurther($branch, 'made-up', $currency, $shop);
        $this->openRoad($account, $branch, $shop);
        $this->allow($account, CarrierOperation::OrderPreparing, OperationMode::ByItself);

        return $account;
    }

    private function judge(ProviderAccount $account, ProviderFulfillment $parcel): PreflightResult
    {
        return $this->adapterUnder($account)->preflight($parcel);
    }

    private function send(ProviderAccount $account, ProviderFulfillment $parcel): SubmissionResult
    {
        return $this->adapterUnder($account)->submit($parcel, dryRun: false);
    }

    private function assertHeld(string $reason, PreflightResult $judged): void
    {
        $this->assertSame([false, $reason], [$judged->ok, $judged->holdReason], (string) $judged->detail);
    }

    /** @param list<string|null> $supplies which list each line's item was found in, one line for each */
    private function parcelOf(ProviderAccount $account, string $to, int $order = 300, int $generation = 1, ?string $cash = null, float $amount = 50, array $supplies = ['local']): ProviderFulfillment
    {
        if (!DB::table('orders')->where('id', $order)->exists()) {
            $address = json_decode((string) $this->addressIn($to), true);
            $this->makeOrder($order, ['storefront_country' => $to, 'shipping_address_data' => json_encode($address)]);
        }
        $parcel = ProviderFulfillment::create([
            'order_id' => $order, 'provider' => 'm5azn', 'generation' => $generation, 'reference' => "{$order}-MZ{$generation}-{$account->id}", 'idempotency_key' => "{$order}-{$generation}-{$account->id}",
            'status' => FulfillmentStatus::Pending, 'payment_mode' => $cash === null ? PaymentMode::Prepaid : PaymentMode::CashOnDelivery,
            'cod_amount' => $cash === null ? 0 : $amount, 'total_amount' => $amount, 'items_total' => $amount, 'currency' => $cash ?? 'SAR',
        ]);

        foreach ($supplies as $line => $supply) {
            $externalId = (string) ($order * 1000 + $generation * 10 + $line);
            $number = (int) $externalId;
            $owner = ['provider' => 'm5azn', 'country' => $account->country, 'account_id' => $account->isFurther() ? $account->id : 0];
            $mapping = ProviderProductMapping::create($owner + ['product_id' => $number, 'variant_key' => '', 'external_id' => $externalId, 'external_variant_id' => '', 'external_sku' => 'S', 'status' => MappingStatus::Approved, 'stock_source' => 'manual']);
            if ($supply !== null) {
                ProviderCatalogItem::create($owner + ['external_id' => $externalId, 'source' => 'api', 'payload' => [], 'payload_hash' => 'x', 'status' => 'new', 'product_type' => $supply, 'first_seen_at' => now(), 'last_seen_at' => now()]);
            }
            ProviderFulfillmentItem::create([
                'provider' => 'm5azn', 'order_id' => $order, 'order_detail_id' => $number, 'product_id' => $number, 'provider_fulfillment_id' => $parcel->id, 'mapping_id' => $mapping->id,
                'external_product_id' => $externalId, 'external_sku' => 'S', 'name' => 'x', 'quantity' => 1, 'unit_price' => $amount, 'line_total' => $amount, 'status' => 'routed', 'snapshot' => [],
            ]);
        }

        return $parcel->load('items');
    }

    private function addressIn(string $country): string
    {
        $phones = ['SA' => '+966501234567', 'AE' => '+971501234567', 'KW' => '+96550123456', 'QA' => '+97433123456', 'OM' => '+96892123456', 'EG' => '+201001234567'];

        return (string) json_encode(['contact_person_name' => 'Test Person', 'phone' => $phones[$country], 'address' => 'Street 1', 'city' => 'City', 'country' => $country, 'country_code' => $country, 'email' => 'a@example.test']);
    }
}
