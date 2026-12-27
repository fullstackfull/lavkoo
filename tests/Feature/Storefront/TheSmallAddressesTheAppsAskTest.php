<?php

namespace Tests\Feature\Storefront;

use Illuminate\Http\Client\Request as OutgoingRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsMonitoringStore;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\TestCase;

/** The addresses the three apps ask in passing: a map, a list to choose from, how long to keep an answer, one paper of one shop. */
class TheSmallAddressesTheAppsAskTest extends TestCase
{
    use BuildsMonitoringStore;
    use OpensTheWholeShop;

    private const KEY = 'the-key-of-the-server-for-maps';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{string, string, array<string, string>, string, string, array<string, mixed>}> */
    public static function maps(): array
    {
        $way = ['origin_lat' => '24.71', 'origin_lng' => '46.67', 'destination_lat' => '21.48', 'destination_lng' => '39.19'];

        return [
            'a place is looked for' => ['GET', 'v1/mapapi/place-api-autocomplete', ['search_text' => 'Olaya'], 'POST', 'https://places.googleapis.com/v1/places:autocomplete', ['input' => 'Olaya']],
            'a place is read' => ['GET', 'v1/mapapi/place-api-details', ['placeid' => 'ChIJ-olaya'], 'GET', 'https://places.googleapis.com/v1/places/ChIJ-olaya', []],
            'a point is named' => ['GET', 'v1/mapapi/geocode-api', ['lat' => '24.71', 'lng' => '46.67'], 'GET', 'https://maps.googleapis.com/maps/api/geocode/json?latlng=24.71,46.67', []],
            'a customer measures a way' => ['GET', 'v1/mapapi/distance-api', $way, 'POST', 'https://routes.googleapis.com/distanceMatrix/v2:computeRouteMatrix', ['travelMode' => 'DRIVE', 'origins.waypoint.location.latLng.latitude' => '24.71', 'destinations.waypoint.location.latLng.longitude' => '39.19']],
            'a rider measures a way' => ['POST', 'v2/delivery-man/distance-api', $way, 'GET', 'https://maps.googleapis.com/maps/api/distancematrix/json?origins=24.71,46.67&destinations=21.48,39.19', []],
        ];
    }

    /**
     * @param array<string, string> $asked
     * @param array<string, mixed> $body
     */
    #[DataProvider('maps')]
    public function test_the_map_is_asked_by_the_server_and_its_key_stays_there(string $method, string $address, array $asked, string $sentAs, string $sentTo, array $body): void
    {
        DB::table('business_settings')->where('type', 'map_api_key_server')->delete();
        DB::table('business_settings')->insert(['type' => 'map_api_key_server', 'value' => self::KEY]);
        cache()->flush();
        Http::fake(['*.googleapis.com/*' => Http::response(['said' => 'by the map'])]);
        $this->withToken(WholeShop::RIDER_TOKEN);

        $answer = $this->json($method, "/api/{$address}?" . http_build_query($method === 'GET' ? $asked : []), $method === 'GET' ? [] : $asked);

        $answer->assertOk()->assertExactJson(['said' => 'by the map']);
        Http::assertSentCount(1);
        Http::assertSent(static function (OutgoingRequest $request) use ($sentAs, $sentTo, $body): bool {
            foreach ($body as $name => $value) {
                if (data_get($request->data(), $name) !== $value) {
                    return false;
                }
            }

            return $request->method() === $sentAs && str_starts_with(urldecode($request->url()), $sentTo)
                && ($request->hasHeader('X-Goog-Api-Key', self::KEY) || str_ends_with($request->url(), '&key=' . self::KEY));
        });

        $this->json($method, "/api/{$address}")->assertForbidden()->assertJsonPath('errors.0.code', array_key_first($asked));
        Http::assertSentCount(1);
    }

    public function test_the_app_is_told_how_long_to_keep_an_answer(): void
    {
        $this->assertSame(400000, (int) $this->get('/api/v1/cash')->assertOk()->getContent());
    }

    public function test_a_basket_that_leaves_from_two_places_says_so_and_another_does_not(): void
    {
        $this->signIn();
        $this->withHeader('Authorization', 'Bearer of-the-app-of-this-customer');
        DB::table('carts')->where(['customer_id' => WholeShop::CUSTOMER_ID, 'is_guest' => 0])->delete();
        foreach ([WholeShop::IN_HOUSE_PRODUCT => 'in_house', WholeShop::PRODUCT => 'in_house'] as $product => $sender) {
            DB::table('products')->where('id', $product)->update(['fulfillment_provider' => $sender]);
            $this->shop->row('carts', WholeShop::CUSTOMER, ['customer_id' => WholeShop::CUSTOMER_ID, 'is_guest' => 0, 'product_id' => $product, 'is_checked' => 1]);
        }

        $this->getJson('/api/v1/cart/fulfillment-notice')->assertOk()->assertExactJson(['mixed_provider_notice' => null]);

        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['fulfillment_provider' => 'torod_point']);
        $this->getJson('/api/v1/cart/fulfillment-notice')->assertOk()->assertJsonPath('mixed_provider_notice.sources', 2);
    }

    /** @return array<string, array{string, string, string, string}> */
    public static function namesToChooseFrom(): array
    {
        return [
            'who wrote it' => ['digital-author-list', 'authors', 'digital_product_authors', 'author_id'],
            'who published it' => ['digital-publishing-house-list', 'publishing_houses', 'digital_product_publishing_houses', 'publishing_house_id'],
        ];
    }

    #[DataProvider('namesToChooseFrom')]
    public function test_the_names_of_a_shop_are_those_of_what_it_sells(string $address, string $names, string $links, string $column): void
    {
        DB::table($links)->delete();
        DB::table($names)->delete();
        foreach ([1 => ['Of this shop', WholeShop::PRODUCT], 2 => ['Of the other shop', WholeShop::OTHER_PRODUCT]] as $id => [$name, $product]) {
            DB::table('products')->where('id', $product)->update(['product_type' => 'digital']);
            DB::table($names)->insert(['id' => $id, 'name' => $name]);
            DB::table($links)->insert([$column => $id, 'product_id' => $product]);
        }
        $slug = DB::table('shops')->where('seller_id', WholeShop::SHOP_ID)->value('slug');
        $asked = fn (string $of): array => array_column($this->getJson("/api/v1/products/{$address}?guest_id=" . WholeShop::GUEST_ID . $of)->assertOk()->json(), 'name');

        $this->assertEqualsCanonicalizing(['Of this shop', 'Of the other shop'], $asked(''));
        $this->assertSame(['Of this shop'], $asked("&slug={$slug}"));

        $this->withToken(WholeShop::SHOP_TOKEN);
        $this->assertEqualsCanonicalizing(['Of this shop', 'Of the other shop'], array_column($this->getJson("/api/v3/seller/products/{$address}")->assertOk()->json(), 'name'));

        DB::table('products')->where('id', WholeShop::PRODUCT)->update(['status' => 0]);
        $this->flushHeaders();
        $this->assertSame([], $asked("&slug={$slug}"), 'a shop that sells nothing has no names of its own, and is not given those of the others');
    }

    public function test_a_shop_reads_the_withdrawal_of_its_own_rider_and_of_no_other(): void
    {
        DB::table('withdraw_requests')->delete();
        foreach ([1 => [WholeShop::SHOP_ID, WholeShop::RIDER_ID], 2 => [WholeShop::OTHER_SHOP_ID, WholeShop::OTHER_RIDER_ID], 3 => [WholeShop::SHOP_ID, null]] as $id => [$shop, $rider]) {
            $this->shop->row('withdraw_requests', WholeShop::SHOP, ['id' => $id, 'seller_id' => $shop, 'delivery_man_id' => $rider, 'amount' => 40, 'currency_code' => 'SAR', 'approved' => 0]);
        }
        $this->withToken(WholeShop::SHOP_TOKEN);
        $read = fn (int $id): ?array => $this->getJson("/api/v3/seller/delivery-man/withdraw/details/{$id}")->assertOk()->json('details');

        $this->assertSame([1, WholeShop::RIDER_ID, WholeShop::RIDER_ID], [$read(1)['id'], $read(1)['delivery_man_id'], $read(1)['delivery_man']['id']]);
        $this->assertNull($read(2));
        $this->assertNull($read(3), 'money the shop drew for itself is not a rider\'s');
    }

    public function test_a_shop_reads_its_own_paper_of_verification_and_of_no_other(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('seller/kyc/own.pdf', 'the paper of the shop');
        Storage::disk('local')->put('seller/kyc/other.pdf', 'the paper of the other shop');
        DB::table('seller_verification_documents')->delete();
        $this->shop->row('seller_verification_documents', WholeShop::SHOP, ['id' => 1, 'seller_id' => WholeShop::SHOP_ID, 'file_path' => 'own.pdf']);
        $this->shop->row('seller_verification_documents', WholeShop::OTHER_SHOP, ['id' => 2, 'seller_id' => WholeShop::OTHER_SHOP_ID, 'file_path' => 'other.pdf']);
        $this->withToken(WholeShop::SHOP_TOKEN);

        $this->assertSame('the paper of the shop', $this->get('/api/v3/seller/seller-center/verification/document/1')->assertOk()->streamedContent());
        $this->getJson('/api/v3/seller/seller-center/verification/document/2')->assertNotFound();
    }

    public function test_an_app_says_that_it_ran_and_that_it_fell_and_nothing_else_is_kept(): void
    {
        $this->buildMonitoringStore();

        try {
            $this->postJson('/api/v1/app-health', ['platform' => 'android', 'app_version' => '1.4.2', 'sessions' => 3, 'crashes' => 1, 'note' => 'of a person'])->assertNoContent();
            foreach ([['platform' => 'fridge', 'sessions' => 3], ['platform' => ['x']], ['platform' => 'ios', 'sessions' => 99999999], []] as $nothing) {
                $this->postJson('/api/v1/app-health', $nothing)->assertNoContent();
            }

            $kept = DB::table('monitoring_series')->where('metric', 'like', 'app.health.%')->orderBy('metric')->get();
            $this->assertSame([['app.health.crashes', 'android:1.4.2', 1], ['app.health.sessions', 'android:1.4.2', 3]], $kept->map(static fn (object $row): array => [$row->metric, $row->label, (int) $row->value_sum])->all());
        } finally {
            $this->dropMonitoringStore();
        }
    }
}
