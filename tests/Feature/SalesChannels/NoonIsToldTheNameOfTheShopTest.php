<?php

namespace Tests\Feature\SalesChannels;

use App\Services\SalesChannels\Noon\NoonConnector;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\BuildsSalesChannelSchema;
use Tests\Support\CreatesChannelAccounts;
use Tests\TestCase;

/** noon refuses a request that does not say who asks, and keeps the name beside every one of them. */
class NoonIsToldTheNameOfTheShopTest extends TestCase
{
    use BuildsSalesChannelSchema;
    use CreatesChannelAccounts;

    /** @return array<string, array{string, string}> the name of the shop, and what noon reads */
    public static function names(): array
    {
        return [
            'a name of one word' => ['LAVKOO', 'LAVKOO/1.0'],
            'a name of several words' => ['Rose & Musk 24', 'RoseMusk24/1.0'],
            'a name in Arabic' => ['ورد', 'ord/1.0'],
            'a name without a letter' => ['✿', 'Shop/1.0'],
        ];
    }

    #[DataProvider('names')]
    public function test_every_request_to_noon_says_the_name_of_the_shop(string $name, string $read): void
    {
        $this->buildSalesChannelSchema();
        config(['app.name' => $name, 'sales_channels.enabled' => true, 'sales_channels.external_writes_enabled' => true]);
        Http::preventStrayRequests();
        Http::fake(['noon-api-gateway.noon.partners/identity/public/*' => Http::response('', 200, ['Set-Cookie' => 'noon_session=abc123; Path=/']), 'noon-api-gateway.noon.partners/*' => Http::response(['ok' => true])]);

        app(NoonConnector::class)->testConnection($this->noonAccount());

        $said = Http::recorded()->map(static fn (array $exchange): string => $exchange[0]->header('user-agent')[0]);
        $this->assertGreaterThan(1, $said->count(), 'the sign-in and the question who signs in');
        $this->assertSame([$read], $said->unique()->values()->all());
    }
}
