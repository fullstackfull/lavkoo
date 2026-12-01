<?php

namespace Tests\Feature\CustomerApi;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\BuildsApiConfigWorld;
use Tests\Support\BuildsStorefrontCatalog;
use Tests\Support\ComparesRecordedAnswerShapes;
use Tests\Support\CustomerV1Shapes;

/**
 * The two answers the customer app asks for before it has a customer, a cart or an order, held to the same committed
 * contract as the rest: {@see AnswerShapesTest}.
 *
 * `/api/v1/config` is the single most consequential answer in this API -- the app reads its currency, its decimal
 * places, its loyalty programme, its payment methods and its login options out of it -- and it is answered from a
 * world of its own: `BuildsApiConfigWorld`, the builder `LoyaltyRateOnTheConfigAnswerTest` and the two
 * payment-method config suites already use. That builder creates eight reference tables outright and re-seeds the
 * currency, so it cannot be layered on top of the checkout world the sibling suite uses: composing them means
 * dropping and refilling those tables mid-way and then patching one column the other builder shapes differently,
 * which is a fixture arguing with a fixture rather than a contract. Two suites, each on the builder it was written
 * for, and one list in {@see CustomerV1Shapes}.
 *
 * The storefront is named in the `X-Storefront` header, which is how this route resolves a market at all: it carries
 * no `storefront` middleware, and `StorefrontCatalog` falls back to resolving the request itself. Recorded on the
 * DEFAULT market, so what is committed is the Saudi baseline's own answer.
 */
class ConfigAnswerShapeTest extends ApiAddressTestCase
{
    use BuildsApiConfigWorld;
    use BuildsStorefrontCatalog;
    use ComparesRecordedAnswerShapes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->buildApiConfigWorld();
        $this->switchAGatewayOn();
        $this->theThreeWaysToPayTheAnswerReports();
    }

    /**
     * The three payment settings the answer reports, each as a row with a status.
     *
     * `ConfigController::configuration` reads `getWebConfig('offline_payment')['status']` with no guard, so a store
     * whose row is absent is a 500 on the answer the app starts from -- which is a fact about an installation rather
     * than about this contract, since the installer writes all three, and the two config suites beside this one set
     * them the same way for the same reason.
     */
    private function theThreeWaysToPayTheAnswerReports(): void
    {
        foreach (['cash_on_delivery', 'digital_payment', 'offline_payment'] as $method) {
            DB::table('business_settings')->updateOrInsert(['type' => $method], ['value' => '{"status":"1"}']);
        }

        clearWebConfigCacheKeys();
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: bool}> */
    public static function everyAnswerTheAppReadsFirst(): array
    {
        return CustomerV1Shapes::ofTheConfigWorld();
    }

    #[DataProvider('everyAnswerTheAppReadsFirst')]
    public function test_the_answer_is_the_shape_the_app_was_written_against(string $name, string $method, string $uri, bool $signedIn): void
    {
        $this->assertAnswerIsTheRecordedShape(
            answer: $this->withHeader('X-Storefront', CustomerV1Shapes::MARKET)->json(strtoupper($method), $uri),
            name: $name,
            endpoint: strtoupper($method) . ' ' . $uri,
            directory: CustomerV1Shapes::DIRECTORY,
            updateVariable: CustomerV1Shapes::UPDATE,
            carryOver: 'carry the file into lavkooapp.',
        );
    }
}
