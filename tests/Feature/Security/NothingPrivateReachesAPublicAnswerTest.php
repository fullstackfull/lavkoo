<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use App\Utils\Helpers;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Token;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Support\PublicAnswers\Mark;
use Tests\Support\PublicAnswers\OpensTheWholeShop;
use Tests\Support\PublicAnswers\PublicAddresses;
use Tests\Support\PublicAnswers\WhatIsPublic;
use Tests\Support\PublicAnswers\WholeShop;
use Tests\Support\TeachesSqliteTheDateFunctionsOfMysql;
use Tests\TestCase;

/**
 * Asks every address the router knows, as somebody who is not of the staff, in a shop where each value of each column is a mark nobody else has; and
 * reads in the answers which columns came out (F-047).
 *
 * What may come out is written down in {@see WhatIsPublic}, column by column and with the reason. The list is of what is public and not of what is
 * secret, so a column, a table or a route that did not exist yesterday is refused until somebody has said that it is public.
 *
 * The answer is read as a text: a mark in a `data-` attribute, in JSON inside a page or in a structured-data block counts as one on the screen.
 */
class NothingPrivateReachesAPublicAnswerTest extends TestCase
{
    use OpensTheWholeShop;
    use TeachesSqliteTheDateFunctionsOfMysql;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWholeShop();
        $this->teachSqliteTheDateFunctionsOfMysql();
        $this->withoutMiddleware([ThrottleRequests::class, VerifyCsrfToken::class]);
        $this->readsAMissingColumnOnPurpose('whereJsonContains() on SQLite reads "json_each"."value", which no table declares');
    }

    protected function tearDown(): void
    {
        $this->closeTheWholeShop();
        parent::tearDown();
    }

    /** @return array<string, array{reader: string, addresses: array<string, int>}> how many answers of each list are read at the least: a sweep that is let in nowhere proves nothing */
    public static function readers(): array
    {
        return [
            'a guest' => ['reader' => WhatIsPublic::GUEST, 'addresses' => ['ofTheShop' => 250, 'postedToTheShop' => 10]],
            'a customer' => ['reader' => WhatIsPublic::CUSTOMER, 'addresses' => ['ofTheShop' => 330, 'postedToTheShop' => 10]],
            'another shop' => ['reader' => WhatIsPublic::OTHER_SHOP, 'addresses' => ['ofTheSellersApps' => 250]],
            'a rider' => ['reader' => WhatIsPublic::RIDER, 'addresses' => ['ofTheRidersApp' => 35]],
        ];
    }

    /** @param array<string, int> $addresses */
    #[DataProvider('readers')]
    public function test_nobody_reads_a_column_that_is_not_theirs_or_everybodys(string $reader, array $addresses): void
    {
        foreach ($addresses as $list => $answers) {
            ['told' => $told, 'read' => $read, 'failed' => $failed] = $this->marksReadBy(reader: $reader, addresses: app(PublicAddresses::class)->$list(), method: $list === 'postedToTheShop' ? 'POST' : 'GET');

            $this->assertSame([], $told, 'this reader reads what is not in WhatIsPublic: withhold it where the row is serialised, or say there why it is public');
            $this->assertGreaterThanOrEqual($answers, $read);
            $this->assertSame([], $failed, 'an address that fails is an address nobody has read: repair it');
        }
    }

    /** The control of the sweep: a new road is asked without being written down anywhere, and what it tells is seen. */
    public function test_a_road_nobody_knew_of_is_asked_and_heard(): void
    {
        Route::get('/api/v1/a-road-of-tomorrow', static fn () => response()->json(DB::table('products')->where('id', WholeShop::PRODUCT)->get(['name', 'purchase_price'])));

        $addresses = app(PublicAddresses::class)->ofTheShop();
        $this->assertSame(['api/v1/a-road-of-tomorrow'], $addresses['api/v1/a-road-of-tomorrow']);

        $told = $this->marksReadBy(reader: WhatIsPublic::GUEST, addresses: ['api/v1/a-road-of-tomorrow' => ['api/v1/a-road-of-tomorrow']])['told'];
        $this->assertSame(['shop: products.purchase_price at api/v1/a-road-of-tomorrow'], $told);
    }

    /**
     * @param array<string, list<string>> $addresses
     * @return array{told: list<string>, read: int, failed: array<string, string>}
     */
    private function marksReadBy(string $reader, array $addresses, string $method = 'GET'): array
    {
        $told = $failed = [];
        $read = 0;

        foreach ($addresses as $address => $paths) {
            foreach ($paths as $path) {
                foreach (['their own', 'of somebody else'] as $whose) {
                    $answer = $this->ask(reader: $reader, method: $method, path: $path, isTheirs: $whose === 'their own');

                    $text = $this->textOf(answer: $answer);

                    if (str_contains(stripslashes($text), base_path())) {
                        $told["platform: a path of the server at $path"] = true;
                    }

                    foreach ($this->shop->marks->in($text) as $mark) {
                        if (!WhatIsPublic::mayBeReadBy(reader: $reader, mark: $mark, address: $address)) {
                            $told["$mark->owner: $mark->column at $path"] = true;
                        }
                    }

                    if ($answer->getStatusCode() === 500) {
                        $failed[$address] = $this->whyItFailed(answer: $answer);
                    }

                    if ($answer->getStatusCode() !== 200) {
                        break;
                    }

                    $read++;
                }
            }
        }

        return ['told' => array_keys($told), 'read' => $read, 'failed' => $failed];
    }

    private function whyItFailed(TestResponse $answer): string
    {
        $exception = $answer->exception;

        return $exception === null ? 'answered ' . $answer->getStatusCode() : basename($exception->getFile()) . ":{$exception->getLine()} " . strtok($exception->getMessage(), "\n");
    }

    private function textOf(TestResponse $answer): string
    {
        return $answer->baseResponse instanceof StreamedResponse ? $answer->streamedContent() : (string) $answer->getContent();
    }

    /** Each question starts from the same shop and the same session, whatever the one before it wrote. */
    private function ask(string $reader, string $method, string $path, bool $isTheirs): TestResponse
    {
        app('auth')->forgetGuards();
        $this->flushHeaders();
        $this->app['session']->flush();
        Helpers::currency_load();

        match ($reader) {
            WhatIsPublic::CUSTOMER => $this->signInAsTheCustomer(),
            WhatIsPublic::OTHER_SHOP => $this->withToken(WholeShop::OTHER_SHOP_TOKEN),
            WhatIsPublic::RIDER => $this->withToken(WholeShop::RIDER_TOKEN),
            WhatIsPublic::GUEST => $this->withSession(['guest_id' => WholeShop::GUEST_ID]),
        };

        $level = DB::transactionLevel();
        DB::beginTransaction();
        // The invoice is written straight to the output.
        ob_start();

        try {
            return $this->call(
                method: $method,
                uri: '/' . ltrim($path, '/'),
                parameters: $this->question(reader: $reader, isTheirs: $isTheirs),
                server: $this->transformHeadersToServerVars(str_starts_with($path, 'api/') ? ['Accept' => 'application/json'] : []),
            );
        } finally {
            ob_end_clean();
            DB::rollBack($level);
        }
    }

    private function signInAsTheCustomer(): void
    {
        $customer = User::find(WholeShop::CUSTOMER_ID);
        $customer->withAccessToken((new Token())->forceFill(['id' => 'the-token-the-app-of-this-customer-holds']));
        $this->actingAs($customer, 'customer');
        $this->actingAs($customer, 'api');
        app('auth')->shouldUse('web');
    }

    /** What the roads of the shop ask a caller for. An address takes what it knows of it. */
    private function question(string $reader, bool $isTheirs): array
    {
        return [
            'guest_id' => $isTheirs ? WholeShop::GUEST_ID : WholeShop::OTHER_GUEST_ID,
            'order_id' => match (true) {
                !$isTheirs => WholeShop::STRANGERS_ORDER,
                $reader === WhatIsPublic::GUEST => WholeShop::GUESTS_ORDER,
                default => WholeShop::CUSTOMERS_ORDER,
            },
            'id' => $isTheirs ? WholeShop::CUSTOMERS_ORDER : WholeShop::STRANGERS_ORDER,
            'details_id' => $isTheirs ? 1 : 2,
            'order_details_id' => $isTheirs ? 1 : 2,
            'shop_id' => WholeShop::SHOP_ID,
            'items' => ['data' => [['product_id' => WholeShop::PRODUCT]]],
            'token' => 'the-token-of-a-browser',
            'topic' => 'a-topic',
            'product_id' => WholeShop::PRODUCT,
            'seller_id' => WholeShop::SHOP_ID,
            'name' => 'lamp',
            'data_from' => 'search',
            'currency_code' => 'SAR',
            'search' => 'lamp',
            'limit' => 20,
            'offset' => 1,
        ];
    }
}
