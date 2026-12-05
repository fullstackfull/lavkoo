<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\RestoresLanguageFiles;
use Tests\TestCase;

/**
 * The addresses a released app fetches a digital file from, pinned, and each one refuses a caller with no credential (M1-09).
 *
 * While DIGITAL_FILES_PRIVATE is on, the server stops answering with a public storage address and answers with the route of the area that
 * asked ({@see \App\Services\DigitalFileAddressService}). The seller app does not merely follow that answer: it decides whether to attach
 * the seller's credential by comparing the address against a list of route PATHS it holds in its own source
 * (`lavkooappseller lib/.../digital_file_address.dart`: `/api/v3/seller/orders/digital-file/`,
 * `/api/v3/seller/products/digital-file/`, `/api/v3/seller/products/digital-variation-file/`), so that a bearer token goes to this
 * platform's own authenticated routes and to nothing else -- not a bucket, not a CDN, not another host.
 *
 * That makes these four URIs a cross-repository contract, and the server is the side that can break it silently. Renaming one here ships a
 * 404 to every installed app, or -- worse for the seller app -- an address that no longer matches its list, so the credential is withheld
 * and the download fails as "unauthorized" with nothing saying why. Neither shows up in this repository's tests, because every other test
 * of these routes asks for them BY NAME.
 *
 * So: the literal URI of each, and the refusal each gives a caller holding nothing. The refusal is the half that matters for the private
 * mode -- an address the apps are handed instead of a public one is only an improvement if it is actually guarded -- and the two seller
 * versions are guarded differently, v3 by middleware (`seller_api_auth`) and v2 inside the controller (`Helpers::getSellerByToken`), which
 * is why this asks the routes rather than reading the middleware list.
 */
class DigitalFileRoutesTheAppsHoldTest extends TestCase
{
    use RestoresLanguageFiles;

    /**
     * Route name => the URI the apps hold. The three seller routes are in the seller app's own source; the customer route is what
     * `digital_file_ready_full_url` carries to the customer app, which follows the answer rather than matching it.
     *
     * @return array<string, array{string, string}>
     */
    public static function theContract(): array
    {
        return [
            'the seller app, an order line' => ['seller-api.v3.orders.digital-file', 'api/v3/seller/orders/digital-file/{id}/{fileName?}'],
            'the seller app, a product' => ['seller-api.v3.products.digital-file', 'api/v3/seller/products/digital-file/{id}/{fileName?}'],
            'the seller app, a variation' => ['seller-api.v3.products.digital-variation-file', 'api/v3/seller/products/digital-variation-file/{id}/{fileName?}'],
            'the customer app, an order line' => ['customer-api.orders.digital-file', 'api/v1/customer/order/digital-product-download/{id}/{fileName?}'],
            'the older seller app, an order line' => ['seller-api.v2.orders.digital-file', 'api/v2/seller/orders/digital-file/{id}/{fileName?}'],
            'the older seller app, a product' => ['seller-api.v2.products.digital-file', 'api/v2/seller/products/digital-file/{id}/{fileName?}'],
            'the older seller app, a variation' => ['seller-api.v2.products.digital-variation-file', 'api/v2/seller/products/digital-variation-file/{id}/{fileName?}'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->rememberLanguageFiles();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    #[DataProvider('theContract')]
    public function test_the_address_an_app_fetches_a_digital_file_from_is_still_this_one(string $name, string $uri): void
    {
        $route = Route::getRoutes()->getByName($name);

        $this->assertNotNull($route, $name . ' is gone, so an installed app fetching it gets a 404 from a server that passes its own tests');
        $this->assertSame(
            $uri,
            $route->uri(),
            $name . ' moved. A released app holds the old address: move it back, or ship the app first and keep both until the old one is gone',
        );
        $this->assertContains('GET', $route->methods(), $name . ' must answer a GET: a download is a GET');
    }

    #[DataProvider('theContract')]
    public function test_a_caller_holding_no_credential_is_refused(string $name, string $uri): void
    {
        $answer = $this->getJson('/' . str_replace(['{id}', '/{fileName?}'], ['1', ''], $uri));

        $answer->assertStatus(401);
    }

    /** The one that is not an app's: the website's own address is signed, which is what lets a browser follow it without a token. */
    public function test_the_address_the_website_hands_a_browser_is_signed(): void
    {
        $route = Route::getRoutes()->getByName('digital-product-download-file');

        $this->assertNotNull($route, 'the route the website signs for a buyer is gone');
        $this->assertContains(
            'signed:relative',
            $route->gatherMiddleware(),
            'the website hands out an address with no token in it; only the signature stops anyone else using it',
        );
    }
}
