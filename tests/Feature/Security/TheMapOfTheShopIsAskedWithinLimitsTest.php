<?php

namespace Tests\Feature\Security;

use App\Services\Address\MapLookup;
use App\Services\Monitoring\Checks\CheckResult;
use App\Services\Monitoring\Checks\MapQuestionsCheck;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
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
        yield 'a way is not measured' => ['distance-api?origin_lat=1&origin_lng=2&destination_lat=3&destination_lng=4', 429, []];
    }

    #[DataProvider('answersOfAFullDay')]
    public function test_a_visitor_over_the_limit_costs_nothing_and_an_installed_app_reads_the_answer(string $address, int $status, array $said): void
    {
        $this->operatingRule(key: MapLookup::PER_MINUTE, value: 10);

        for ($asked = 0; $asked < 10; $asked++) {
            $this->askAs(app: 'app-of-one-visitor', address: $address)->assertOk()->assertExactJson(['said' => 'by the map']);
        }
        $answer = $this->askAs(app: 'app-of-one-visitor', address: $address)->assertStatus($status);

        $said === [] ? $answer->assertJsonStructure(['errors' => [['code', 'message']]]) : $answer->assertExactJson($said);
        Http::assertSentCount(10);

        $this->askAs(app: 'app-of-another', address: $address)->assertExactJson(['said' => 'by the map']);
        $this->flushHeaders()->getJson(self::MAP . $address . '&guest_id=71')->assertExactJson(['said' => 'by the map']);
    }

    /** @return array<string, array{string, int}> */
    public static function momentsOfTheClock(): array
    {
        return ['within a minute of the clock' => ['2030-01-01 10:00:00', 0], 'over the end of a minute' => ['2030-01-01 10:00:50', 20], 'over midnight' => ['2030-01-01 23:59:50', 20]];
    }

    /** A mobile network, or a proxy the shop does not name, is one address for many: each app has its own figure, and the address one of its own. */
    #[DataProvider('momentsOfTheClock')]
    public function test_many_visitors_behind_one_address_do_not_share_the_figure_of_one(string $begun, int $secondsAfterHalfOfThem): void
    {
        $this->travelTo(Carbon::parse($begun));
        $search = 'place-api-autocomplete?search_text=Olaya';
        $this->operatingRule(key: MapLookup::PER_MINUTE, value: 10);
        $this->operatingRule(key: MapLookup::OF_AN_ADDRESS_PER_MINUTE, value: 100);
        $said = [];
        Log::listen(static function ($line) use (&$said): void {
            $said[$line->message] = $line->context;
        });

        for ($asked = 1; $asked <= 100; $asked++) {
            $asked !== 50 || $this->travel($secondsAfterHalfOfThem)->seconds();
            $this->askAs(app: 'app-number-' . intdiv($asked, 9), address: $search)->assertExactJson(['said' => 'by the map']);
            $this->assertSame($asked >= 80, isset($said['maps.an_address_is_near_its_limit']), "told before the search is empty, at {$asked}");
            $this->assertSame($asked >= 80 ? CheckResult::DEGRADED : CheckResult::OK, app(MapQuestionsCheck::class)->run()->status, "and on the monitoring page, at {$asked}");
        }
        $this->askAs(app: 'app-number-last', address: $search)->assertExactJson(['suggestions' => []]);
        $this->assertSame('127.0.0.0', $said['maps.an_address_is_near_its_limit']['network'], 'and not whose address it is');
    }

    /** An installed app waits for ever for a place that is refused, so a visitor who has searched up to the limit still reads the place they chose. */
    public function test_the_place_that_was_found_is_read_after_the_last_search(): void
    {
        $this->operatingRule(key: MapLookup::PER_MINUTE, value: 10);
        for ($asked = 0; $asked < 11; $asked++) {
            $last = $this->askAs(app: 'app-of-one-visitor', address: 'place-api-autocomplete?search_text=Olaya');
        }
        $last->assertExactJson(['suggestions' => []]);

        for ($asked = 0; $asked < 30; $asked++) {
            $this->askAs(app: 'app-of-one-visitor', address: 'place-api-details?placeid=ChIJ-x')->assertOk()->assertExactJson(['said' => 'by the map']);
        }
    }

    private function askAs(string $app, string $address): TestResponse
    {
        return $this->withHeader('X-Client-Id', $app)->getJson(self::MAP . $address);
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

        $this->assertSame(CheckResult::DEGRADED, app(MapQuestionsCheck::class)->run()->status);
        $this->assertSame(['maps.many_lookups_today'], array_values(array_filter($said, static fn (string $line): bool => str_starts_with($line, 'maps.'))));
    }
}
