<?php

namespace Tests\Feature\Security;

use App\Services\Address\MapLookup;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\SetsAnOperatingRule;
use Tests\TestCase;

/** The map questions of the apps are paid for with the shop's key: they are counted, asked for what the apps read alone, and answered as the map answers when it is full. */
class TheMapOfTheShopIsAskedWithinLimitsTest extends TestCase
{
    use SetsAnOperatingRule;

    private const MAP = '/api/v1/mapapi/';

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['said' => 'by the map'])]);
        $this->operatingRule(key: 'map_api_key_server', value: 'a-key');
    }

    /** @return iterable<string, array{0: string, 1: int, 2: array<string, mixed>}> */
    public static function answersOfAFullDay(): iterable
    {
        yield 'a search finds nothing' => ['place-api-autocomplete?search_text=Olaya', 200, ['suggestions' => []]];
        yield 'a point has no name' => ['geocode-api?lat=24.7&lng=46.6', 200, ['status' => 'OVER_QUERY_LIMIT', 'results' => []]];
        yield 'a place is not read' => ['place-api-details?placeid=ChIJ-x', 429, []];
    }

    #[DataProvider('answersOfAFullDay')]
    public function test_a_visitor_over_the_limit_costs_nothing_and_an_installed_app_reads_the_answer(string $address, int $status, array $said): void
    {
        $this->operatingRule(key: MapLookup::PER_MINUTE, value: 10);

        for ($asked = 0; $asked < 10; $asked++) {
            $this->getJson(self::MAP . $address)->assertOk()->assertExactJson(['said' => 'by the map']);
        }
        $answer = $this->getJson(self::MAP . $address)->assertStatus($status);

        $said === [] ? $answer->assertJsonStructure(['errors' => [['code', 'message']]]) : $answer->assertExactJson($said);
        Http::assertSentCount(10);

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.77'])->getJson(self::MAP . $address)->assertExactJson(['said' => 'by the map']);
    }

    public function test_the_map_is_asked_only_for_what_the_apps_read(): void
    {
        foreach (['place-api-autocomplete?search_text=Olaya', 'place-api-details?placeid=ChIJ-x', 'distance-api?origin_lat=1&origin_lng=2&destination_lat=3&destination_lng=4'] as $address) {
            $this->getJson(self::MAP . $address)->assertOk();
        }

        Http::assertSentCount(3);
        Http::assertNotSent(static fn (Request $request): bool => str_contains($request->header('X-Goog-FieldMask')[0], '*'));
        Http::assertSent(static fn (Request $request): bool => str_contains($request->url(), '/places/ChIJ-x') && array_diff(['id', 'types', 'location', 'formattedAddress'], explode(',', $request->header('X-Goog-FieldMask')[0])) === []);
    }

    public function test_what_is_no_place_is_not_sent_to_the_map(): void
    {
        foreach (['geocode-api?lat=24.7%26key%3Dx&lng=46.6', 'geocode-api?lat=91&lng=0', 'place-api-details?placeid=' . urlencode('../x?y=1'), 'place-api-autocomplete?search_text=' . str_repeat('a', 201), 'place-api-autocomplete?search_text[]=a'] as $address) {
            $this->getJson(self::MAP . $address)->assertForbidden()->assertJsonStructure(['errors' => [['code', 'message']]]);
        }

        Http::assertNothingSent();
    }

    public function test_a_day_of_unusually_many_questions_is_said_once(): void
    {
        $this->operatingRule(key: MapLookup::WARN_AFTER, value: 3);
        $said = [];
        Log::listen(static function ($line) use (&$said): void {
            $said[] = $line->message;
        });

        for ($asked = 0; $asked < 5; $asked++) {
            $this->getJson(self::MAP . 'geocode-api?lat=24.7&lng=46.6');
        }

        $this->assertSame(['maps.many_lookups_today'], array_values(array_filter($said, static fn (string $line): bool => str_starts_with($line, 'maps.'))));
    }
}
