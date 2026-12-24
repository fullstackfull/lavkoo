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
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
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

    private const GATEWAY = 'paytabs';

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
        $this->assertSame(1, preg_match('/<label class="m-0 pt-2 pb-1">\n +<input type="hidden" name="payment_method"/', $html));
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
            const answers = {
                '.payment-input-checkbox': { length: boxes, on: () => {}, prop: () => {} },
                '.payment-input-checkbox:checked': { length: ticked },
                '.accepted-document-field': { prop: (name, value) => { if (name === 'disabled') switchedOff = value; } },
            };
            const $ = (selector) => answers[selector] ?? anything;
            const document = { querySelectorAll: () => [], getElementById: () => null, addEventListener: () => {} };
            vm.runInNewContext(fs.readFileSync(script, 'utf8'), { $, jQuery: $, console, document, window: anything, location: {}, setTimeout: () => {} });
            console.log(JSON.stringify(switchedOff));
            JS);
        $command = [$node, $harness, public_path('assets/front-end/js/payment.js'), (string) $boxes, (string) $ticked];
        exec(implode(' ', array_map(escapeshellarg(...), $command)) . ' 2>&1', $output, $status);

        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertSame(json_encode($switchedOff), end($output));
    }

    // ---- the page and what a browser sends of it --------------------------------------------------------------------------------------

    private function thePaymentPageOf(string $country): string
    {
        $customer = $this->aCustomerWithABasketOf($country);
        $address = $this->makeLegacyAddress($customer->id);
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

    private function offerOneGateway(): void
    {
        Schema::dropIfExists('addon_settings');
        Schema::create('addon_settings', function (Blueprint $table): void {
            $table->string('id', 36)->primary();
            foreach (['key_name', 'settings_type'] as $word) {
                $table->string($word)->nullable();
            }
            foreach (['live_values', 'test_values', 'additional_data'] as $text) {
                $table->text($text)->nullable();
            }
            $table->string('mode')->default('test');
            $table->integer('is_active')->default(0);
            $table->timestamps();
        });
        DB::table('addon_settings')->insert([
            'id' => '00000000-0000-0000-0000-000000000001', 'key_name' => self::GATEWAY, 'settings_type' => 'payment_config', 'mode' => 'test', 'is_active' => 1,
            'live_values' => '{"status":1,"gateway":"paytabs","mode":"live"}', 'test_values' => '{"status":1,"gateway":"paytabs","mode":"test"}',
            'additional_data' => '{"gateway_title":"PayTabs","gateway_image":null}',
        ]);
    }
}
