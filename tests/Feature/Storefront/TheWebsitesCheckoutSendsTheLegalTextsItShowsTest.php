<?php

namespace Tests\Feature\Storefront;

use App\Http\Middleware\ApplySeoRedirects;
use App\Http\Middleware\DetectMobile;
use App\Http\Middleware\MonitorRequest;
use App\Http\Middleware\NoIndexThemePreview;
use App\Http\Middleware\RecordAnalytics;
use App\Http\Middleware\RecordHttpTelemetry;
use App\Models\User;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Address\ApiAddressTestCase;
use Tests\Support\SellsWithLegalTextsAtTheCheckout;
use Tests\Support\WritesTemporaryFiles;

/**
 * J-329 on the website: the payment page sends the legal texts it links, with the version of each, whichever way the customer pays.
 *
 * The real page is opened, the fields of one form are read out of it as a browser would send them, and they are posted to the route that form names. The fields are drawn
 * switched off and the script of the page switches them on while the box beside the texts is ticked, so an order never says that a text was accepted when it was not.
 */
class TheWebsitesCheckoutSendsTheLegalTextsItShowsTest extends ApiAddressTestCase
{
    use SellsWithLegalTextsAtTheCheckout;
    use WritesTemporaryFiles;

    private const FIELD = 'accepted_documents';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            DetectMobile::class, ApplySeoRedirects::class, NoIndexThemePreview::class, RecordHttpTelemetry::class, MonitorRequest::class, RecordAnalytics::class,
        ]);
        if (!defined('VIEW_FILE_NAMES')) {
            define('VIEW_FILE_NAMES', include resource_path('themes/default/file_names.php'));
        }
        View::getFinder()->prependLocation(base_path('tests/Support/views/storefront'));
        View::addLocation(resource_path('themes/default'));
        View::share('web_config', ['guest_checkout_status' => 1, 'business_pages' => collect()]);

        $this->buildACheckoutWithLegalTexts();
        $this->publishRequiredLegalDocuments(country: 'KW', reviewed: false);
        $this->offerOneGateway();
        $this->setSetting('company_web_logo', '{"image_name":"logo.png","storage":"public"}');
    }

    protected function tearDown(): void
    {
        $this->restoreOrderDebugLog();

        parent::tearDown();
    }

    /** @return array<string, array{string, array<string, mixed>}> the route each form of the page names, and what the customer fills in */
    public static function theFormsOfThePage(): array
    {
        return [
            'on delivery' => ['checkout-complete', []],
            'through a gateway' => ['customer.web-payment-request', []],
            'offline' => ['offline-payment-checkout-complete', ['method_id' => self::OFFLINE_METHOD, 'payment_method' => 'offline_payment']],
            'from the wallet' => ['checkout-complete-wallet', []],
        ];
    }

    #[DataProvider('theFormsOfThePage')]
    public function test_every_form_of_the_payment_page_sends_the_texts_the_page_links(string $route, array $filledIn): void
    {
        $form = $this->formOf(html: $this->thePaymentPageOf(country: 'KW'), route: $route);
        $this->publishTheNextVersion(country: 'KW');

        $this->post(route($route), $filledIn + $this->sentBy(form: $form, ticked: true))->assertRedirect();
        $this->theGatewayReports();

        $read = ['market' => 'KW', 'version' => 1, 'named' => '1', 'locale' => 'en'];
        $this->assertEquals(['privacy' => $read + ['standing' => 'in_force'], 'terms' => $read + ['standing' => 'replaced']], $this->receiptsByType());
        $this->assertTheReceiptsAreOfTheOneOrder(receipts: 2);
    }

    #[DataProvider('theFormsOfThePage')]
    public function test_an_order_sent_with_the_box_unticked_says_nothing_of_a_text(string $route, array $filledIn): void
    {
        $form = $this->formOf(html: $this->thePaymentPageOf(country: 'KW'), route: $route);

        $this->post(route($route), $filledIn + $this->sentBy(form: $form, ticked: false))->assertRedirect();
        $this->theGatewayReports();

        $this->assertSame([], $this->receiptsByType());
        $this->assertTheReceiptsAreOfTheOneOrder(receipts: 0);
    }

    /** The default storefront shows the platform's pages, so that is what its orders name. */
    #[DataProvider('theFormsOfThePage')]
    public function test_the_default_storefront_sends_the_pages_of_the_platform(string $route, array $filledIn): void
    {
        $form = $this->formOf(html: $this->thePaymentPageOf(country: 'SA'), route: $route);

        $this->post(route($route), $filledIn + $this->sentBy(form: $form, ticked: true))->assertRedirect();
        $this->theGatewayReports();

        $this->assertSame(
            ['market' => 'SA', 'version' => null, 'named' => hash('sha256', "<p>The platform's terms-and-conditions</p>"), 'standing' => 'in_force', 'locale' => 'en'],
            $this->receiptsByType()['terms'],
        );
    }

    /** What ships asks for no acceptance, and then the default storefront's page is the page it always was. */
    public function test_the_page_carries_no_such_field_while_no_acceptance_is_asked_for(): void
    {
        config(['gcc.storefronts.legal.explicit_acceptance' => (require config_path('gcc.php'))['storefronts']['legal']['explicit_acceptance']]);

        $html = $this->thePaymentPageOf(country: 'SA');

        $this->assertStringNotContainsString('accepted', $html);
        $this->assertSame('', view('web-views.partials._accepted-documents', ['acceptedDocuments' => []])->render(), 'the four forms gain not even a line');
        $this->assertSame(1, preg_match('/id="cash_on_delivery_form">\s+<input type="hidden" name="_token"[^>]*>\s+<input type="hidden" name="payment_method"/', $html));
    }

    /** @return array<string, array{int, int, bool}> how many boxes the page has, how many are ticked, and whether the fields are switched off */
    public static function boxes(): array
    {
        return ['none ticked' => [2, 0, true], 'one of the two' => [2, 1, true], 'both ticked' => [2, 2, false]];
    }

    /** The boxes stand outside the forms, so the script of the page is what puts the acceptance into the form that is sent. */
    #[DataProvider('boxes')]
    public function test_the_script_of_the_page_sends_the_texts_only_while_the_box_is_ticked(int $boxes, int $ticked, bool $switchedOff): void
    {
        $node = trim((string) shell_exec('command -v node'));
        if ($node === '') {
            $this->markTestSkipped('node is not installed, so the script cannot be run.');
        }

        $harness = $this->temporaryFile(extension: 'js', contents: <<<'JS'
            const vm = require('vm'), fs = require('fs');
            const [script, boxes, ticked] = [process.argv[2], Number(process.argv[3]), Number(process.argv[4])];
            const anything = new Proxy(function () {}, { get: (target, key) => (key === Symbol.toPrimitive ? () => '' : anything), apply: () => anything });
            let switchedOff = null;
            const box = (_, at) => ({ checked: at < ticked, addEventListener: () => {} });
            const parts = {
                '.payment-input-checkbox': Array.from({ length: boxes }, box),
                '.accepted-document-field': [{ set disabled(value) { switchedOff = value; } }],
            };
            const ways = { addEventListener: () => {}, querySelector: () => null, querySelectorAll: () => [] };
            const $ = () => anything;
            const document = { querySelector: () => ways, querySelectorAll: (selector) => parts[selector] ?? [], getElementById: () => null, addEventListener: () => {} };
            vm.runInNewContext(fs.readFileSync(script, 'utf8'), { $, jQuery: $, console, document, window: anything, location: {}, setTimeout: () => {} });
            console.log(JSON.stringify(switchedOff));
            JS);
        $command = [$node, $harness, public_path('assets/front-end/js/payment.js'), (string) $boxes, (string) $ticked];
        exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', $output, $status);

        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertSame(json_encode($switchedOff), end($output));
    }

    // ---- one opening of the page places one order ------------------------------------------------------------------------------------

    /** @return array<string, array{string, array<string, mixed>}> the three ways that place the order at once */
    public static function theFormsThatPlaceAnOrder(): array
    {
        return array_diff_key(self::theFormsOfThePage(), ['through a gateway' => null]);
    }

    /** The second click arrives while the basket still holds what was ordered, or is filled again: the order of the first is the answer. */
    #[DataProvider('theFormsThatPlaceAnOrder')]
    public function test_a_page_that_is_sent_twice_places_one_order_and_both_are_answered_alike(string $route, array $filledIn): void
    {
        (require database_path('migrations/2026_12_27_100100_create_checkout_idempotency_keys_table.php'))->up();
        $sent = $filledIn + $this->sentBy(form: $this->formOf(html: $this->thePaymentPageOf(country: 'SA'), route: $route), ticked: true);
        [$basket, $delivery] = [$this->rowsOf('carts'), $this->rowsOf('cart_shippings')];

        $this->post(route($route), $sent)->assertRedirect(route('account-oder'));
        $this->post(route($route), $sent)->assertRedirect(route('account-oder'));
        $this->assertSame(1, DB::table('orders')->count(), 'the basket is empty by now');

        // The two came so close together that the second read the basket, and a session, of before the order.
        DB::table('carts')->insert($basket);
        DB::table('cart_shippings')->insertOrIgnore($delivery);
        session()->forget('checkout_key_of_the_placed_order');
        $this->post(route($route), $sent)->assertRedirect(route('account-oder'));
        $this->assertSame(1, DB::table('orders')->count());

        $address = ['address_id' => DB::table('shipping_addresses')->value('id'), 'billing_address_id' => DB::table('shipping_addresses')->value('id')];
        $nextPage = $this->withSession($address)->get(route('checkout-payment'))->assertOk()->getContent();
        $this->post(route($route), $filledIn + $this->sentBy(form: $this->formOf(html: $nextPage, route: $route), ticked: true))->assertRedirect(route('account-oder'));
        $this->assertSame(2, DB::table('orders')->count(), 'the page opened again is another order');
    }

    /** Goods that came into the basket after the order are not in it, so nobody is told that they were ordered. */
    #[DataProvider('theFormsThatPlaceAnOrder')]
    public function test_an_old_page_that_is_sent_with_a_new_basket_opens_the_page_again_and_never_says_placed(string $route, array $filledIn): void
    {
        (require database_path('migrations/2026_12_27_100100_create_checkout_idempotency_keys_table.php'))->up();
        $sent = $filledIn + $this->sentBy(form: $this->formOf(html: $this->thePaymentPageOf(country: 'SA'), route: $route), ticked: true);
        [$basket, $delivery] = [$this->rowsOf('carts'), $this->rowsOf('cart_shippings')];
        $this->post(route($route), $sent)->assertRedirect(route('account-oder'));

        $this->travel(5)->minutes();
        DB::table('carts')->insert(array_map(static fn (array $line): array => ['id' => $line['id'] + 100, 'updated_at' => now()] + $line, $basket));
        DB::table('cart_shippings')->insertOrIgnore($delivery);

        $this->post(route($route), $sent)->assertRedirect(route('checkout-payment'));
        $this->post(route($route), $sent, ['X-Requested-With' => 'XMLHttpRequest'])->assertJson(['status' => 0, 'redirect' => route('checkout-payment')]);
        session()->forget('checkout_key_of_the_placed_order');
        $this->post(route($route), $sent)->assertRedirect(route('checkout-payment'));

        $this->assertSame([1, count($basket)], [DB::table('orders')->count(), DB::table('carts')->count()]);
    }

    /** @return list<array<string, mixed>> */
    private function rowsOf(string $table): array
    {
        return DB::table($table)->get()->map(static fn (object $row): array => (array) $row)->all();
    }

    // ---- the page and what a browser sends of it --------------------------------------------------------------------------------------

    private function thePaymentPageOf(string $country): string
    {
        $customer = $this->aCustomerWithABasketOf($country);
        $address = $this->makeLegacyAddress($customer->id);
        DB::table('offline_payment_methods')->where('id', self::OFFLINE_METHOD)->update(['storefront_country' => $country]);
        $this->flushHeaders();

        return (string) $this->actingAs(User::query()->findOrFail($customer->id), 'customer')
            ->withHeader('X-Storefront', $country)
            ->withSession(['address_id' => $address->id, 'billing_address_id' => $address->id])
            ->get(route('checkout-payment'))->assertOk()->getContent();
    }

    private function formOf(string $html, string $route): DOMElement
    {
        $page = new DOMDocument();
        $page->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NOERROR);
        $forms = (new DOMXPath($page))->query("//form[@action='" . route($route) . "']");

        $this->assertSame(1, $forms->length, "the page has one form for {$route}");

        return $forms->item(0);
    }

    /** @return array<string, mixed> the fields a browser sends of the form: those with a name that are not switched off */
    private function sentBy(DOMElement $form, bool $ticked): array
    {
        $pairs = [];
        foreach ($form->getElementsByTagName('input') as $field) {
            $isOfTheTexts = str_starts_with($field->getAttribute('name'), self::FIELD);
            $this->assertSame($isOfTheTexts, $isOfTheTexts && $field->hasAttribute('disabled') && $field->getAttribute('type') === 'hidden');

            if ($field->getAttribute('name') !== '' && ($ticked || !$isOfTheTexts)) {
                $pairs[] = urlencode($field->getAttribute('name')) . '=' . urlencode($field->getAttribute('value'));
            }
        }
        parse_str(implode('&', $pairs), $sent);

        return $sent;
    }

    /** The money of a payment through a gateway arrives in a request of the gateway's; the other three ways have placed the order already. */
    private function theGatewayReports(): void
    {
        if (DB::table('payment_requests')->exists()) {
            $this->assertSame(0, DB::table('orders')->count());
            $this->flushHeaders();
            $this->flushSession();
            request()->replace([]);
            $this->theMoneyArrives();
        }
    }
}
