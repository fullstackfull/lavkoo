<?php

namespace Tests\Unit\Ci;

use PHPUnit\Framework\TestCase;

/**
 * No test of this suite can reach a live provider, and a new provider endpoint cannot be added without that being decided (M3-10).
 *
 * The charter grants isolated test runs "with fake/mocked providers and no live financial/shipping/customer interactions", and the
 * release plan states that every provider call in the tests is faked. Both were CLAIMS. There are 22 provider endpoints in the
 * configuration -- MyFatoorah, Paymob, Trendyol, Amazon SP-API, Noon, M5AZN, LogesTechs, SSLCommerz, the Saudi national address
 * service, SQS -- and a test that named one and forgot to fake it would make a real request from CI, with whatever credentials the
 * environment happened to carry. Nothing checked.
 *
 * Two rules, and the second is the one that keeps the first true:
 *
 *   1. **Every test file that names a provider endpoint has to fake HTTP in that file**, or be one of the six declared below with the
 *      reason it is not a request. The declarations are the point: each says WHY that file names a live host without dialling it, so
 *      a seventh file has to be looked at rather than quietly joining them.
 *   2. **Every `http(s)://` host in the configuration is classified** -- a provider endpoint, or documentation and local. A host in
 *      neither list fails, which means a new provider cannot be added to `config/` without someone deciding which it is and, if it is
 *      an endpoint, bringing it under rule 1. Without this, rule 1 decays the moment a provider is added: it would check a list that
 *      no longer describes what the application can dial.
 *
 * Rule 2 is scoped to `config/` and the modules' configs on purpose, and that scope is a stated gap: `app/` and `Modules/` carry about
 * a hundred more absolute hosts, nearly all of them the upstream product's catalogue of SMS and payment gateways this platform does not
 * use. Classifying those is a job of its own and is not done here. The seven hosts of that set the tests DO name are in the endpoint
 * list below, so rule 1 covers them today.
 *
 * What this does NOT prove: that nothing in the suite reaches the network. Only the `Http` facade can be faked this way; a direct
 * Guzzle client, `curl` or `file_get_contents` would not be seen here, and a host named through a variable rather than a literal would
 * not either. The complete proof is `Http::preventStrayRequests()` in the base `TestCase`, which turns a stray request into a failure
 * at runtime instead of a grep. It is NOT enabled here, deliberately: 241 files call `Http::fake()`, some with partial maps that rely
 * today on an unmatched URL answering an empty 200, and flipping it would turn those into errors. That measurement is written up for
 * the owner rather than taken on a session's own judgement.
 *
 * Teeth, each confirmed red before this was committed: a new test file naming `https://ksa.paymob.com` with no fake; a provider host
 * added to `config/` and classified as neither; the fake removed from a file that names Trendyol.
 */
class NoTestReachesALiveProviderTest extends TestCase
{
    /**
     * The hosts the application can really dial. Sandbox and staging endpoints count: they are somebody's real server and a test must
     * not reach one either.
     *
     * Most are in `config/`, and `test_no_host_in_the_configuration_is_unclassified` is what keeps this list in step with it. Seven are
     * NOT in any config and are written into `app/` instead -- `https://fcm.googleapis.com` in the push trait,
     * `translate.googleapis.com` in `language.php`, `identitytoolkit.googleapis.com` and `oauth2.googleapis.com` in the Firebase and
     * social sign-in services, `sa.myfatoorah.com` (the live portal a payment_url points at), `accept.paymob.com` and
     * `otp.lynomia.com` -- which is the more dangerous half, because no review of the configuration would have found them.
     */
    /**
     * This file. It names every endpoint in the list below and would otherwise exempt itself twice over -- it matches the fake
     * patterns too, because they are written out in `FAKES` as a regular expression. Skipped explicitly rather than by accident.
     */
    private const OWN_PATH = 'tests/Unit/Ci/NoTestReachesALiveProviderTest.php';

    private const PROVIDER_ENDPOINTS = [
        'api-sa.myfatoorah.com',
        'apitest.myfatoorah.com',
        'ksa.paymob.com',
        'apigw.trendyol.com',
        'stageapigw.trendyol.com',
        'api.amazon.com',
        'sellingpartnerapi-eu.amazon.com',
        'sellingpartnerapi-fe.amazon.com',
        'sellingpartnerapi-na.amazon.com',
        'sandbox.sellingpartnerapi-eu.amazon.com',
        'sandbox.sellingpartnerapi-fe.amazon.com',
        'sandbox.sellingpartnerapi-na.amazon.com',
        'noon-api-gateway.noon.partners',
        'noon-sandbox-api-gateway.noon.partners',
        'm5azn.com',
        'apisv2.logestechs.com',
        'apisv5.logestechs.com',
        'securepay.sslcommerz.com',
        'sandbox.sslcommerz.com',
        'apina.address.gov.sa',
        'sqs.us-east-1.amazonaws.com',
        'openai.com',
        'sa.myfatoorah.com',
        'accept.paymob.com',
        'fcm.googleapis.com',
        'translate.googleapis.com',
        'identitytoolkit.googleapis.com',
        'oauth2.googleapis.com',
        'otp.lynomia.com',
        'api.thewayl.com',
        'test-api.kashier.io',
        'test-fep.kashier.io',
        'api.kashier.io',
        'fep.kashier.io',
        'api-v2.ziina.com',
        'www.geonames.org',
        'download.geonames.org',
        'fib.stage.fib.iq',
        'api.tryoto.com',
        'staging-api.tryoto.com',
        'app.bosta.co',
        'api-fulfillment.bosta.co',
        'api.flextock.com',
        'apitest.asiapay.iq',
    ];

    /**
     * The other hosts in the configuration: documentation links, a dashboard a human opens, the shop's own domain, and localhost.
     * None of them is an endpoint the application calls, and none may become one without moving to the list above.
     */
    private const NOT_ENDPOINTS = [
        'developer.mozilla.org',
        'docs.myfatoorah.com',
        'github.com',
        'localhost',
        'phpdebugbar.com',
        'trac.nginx.org',
        'www.pdflib.com',
        'www.php.net',
        'www.ros.co.nz',
        'www.w3.org',
        'dashboard.flutterwave.com',
        'dashboard.nexmo.com',
        'pharmacyksa.com',
        'docs.ziina.com',
        'creativecommons.org',
    ];

    /**
     * How a file says it is faking the provider it names. `Http::recorded` is in the list because a file that inspects what was
     * recorded is reading a fake somebody set up; `shouldReceive` and `Mockery` are the client being replaced outright; and
     * `stream_wrapper_register` is there for the one provider the application reaches with `file_get_contents` rather than the `Http`
     * facade -- `language.php` and Google Translate -- which `LanguageMessagesWriterTest` fakes by registering its own https wrapper.
     * A reader that knew only about `Http::fake()` called that test unfaked.
     */
    private const FAKES = '/Http::(fake|preventStrayRequests|recorded|assertSent|assertNothingSent)|Mockery|->shouldReceive\(|FakeClient|FakeHandler|stream_wrapper_register/';

    /**
     * The six files that name a provider endpoint and make no request. Each is declared with the reason, so a seventh has to be read
     * rather than assumed. The first five were opened and read one by one on 2026-11-30, and none of them dials anything; the sixth is
     * a recording, which holds no code at all.
     */
    private const NOT_A_REQUEST = [
        'tests/Unit/Deploy/LeakGuardTest.php' =>
            'the host is inside the TEXT of a fixture file the leak guard is run over, in a heredoc, never a URL anything dials',
        'tests/Feature/SalesChannels/AdminSalesChannelsTestCase.php' =>
            'a base class constant; the subclasses that place a request fake it',
        'tests/Feature/Fulfillment/M5aznTestCase.php' =>
            'a base class constant; the subclasses that place a request fake it',
        'tests/Feature/Notifications/PushTopicNamesTest.php' =>
            'the host is a constant the assertions compare topic names against; the test sends nothing',
        'tests/Feature/Concurrency/MyFatoorahConcurrencyTest.php' =>
            'the host appears inside a payment_url STORED on a row, which is read back and asserted, not fetched',
        'tests/Fixtures/MyFatoorah/what-a-payment-with-no-account-sent.php' =>
            'a recording of what was sent to a stand-in for the provider, kept as data for a test to compare with; nothing in it sends anything',
        'tests/Support/Fulfillment/BostaSimulator.php' => 'the host is compared with the address of a request that was faked; the simulator only answers',
        'tests/Support/Fulfillment/FlextockSimulator.php' => 'the host is where the faked requests of Flextock are answered; the simulator sends none',
        'tests/Feature/PaymentEngine/Iraq/Wayl/APaymentThroughWaylTest.php' => 'WaylTestCase fakes the provider before every case (SimulatedWayl); the host is compared with what was asked',
        'tests/Feature/PaymentEngine/Iraq/AsiaPay/APaymentOnThePageOfAsiaPayTest.php' => 'AsiaPayTestCase fakes the provider before every case (SimulatedAsiaPay); the host is compared with what was asked',
    ];

    public function test_every_test_that_names_a_provider_endpoint_fakes_it(): void
    {
        $unfaked = [];
        $faking = 0;

        foreach ($this->testFiles() as $path => $source) {
            if ($path === self::OWN_PATH) {
                continue;
            }

            $named = $this->endpointsNamedIn($source);

            if ($named === []) {
                continue;
            }
            if (preg_match(self::FAKES, $source) === 1) {
                $faking++;
                continue;
            }
            if (array_key_exists($path, self::NOT_A_REQUEST)) {
                continue;
            }

            $unfaked[] = $path . ' names ' . implode(', ', $named);
        }

        $this->assertSame(
            [],
            $unfaked,
            "These tests name a provider's real endpoint and neither fake it nor say why it is not a request. A test that reaches a "
            . "live provider from CI does it with whatever credentials that environment carries:\n  " . implode("\n  ", $unfaked),
        );

        $this->assertGreaterThanOrEqual(
            70,
            $faking,
            'Only ' . $faking . ' test files were seen naming a provider endpoint AND faking it, against 84 on 2026-11-30. The reader '
            . 'has probably stopped matching either the hosts or the fakes, and then this test checks nothing.',
        );
    }

    public function test_every_declared_exception_is_still_a_file_that_still_names_an_endpoint(): void
    {
        $stale = [];

        foreach (self::NOT_A_REQUEST as $path => $reason) {
            $file = $this->root() . '/' . $path;

            if (!is_file($file)) {
                $stale[] = "{$path}: declared as not-a-request and no longer in the tree";
                continue;
            }
            if ($this->endpointsNamedIn((string) file_get_contents($file)) === []) {
                $stale[] = "{$path}: declared as not-a-request and no longer names an endpoint ({$reason})";
            }
        }

        $this->assertSame(
            [],
            $stale,
            "An exception nobody needs any more is an exception the next file inherits by accident:\n  " . implode("\n  ", $stale),
        );
    }

    public function test_no_host_in_the_configuration_is_unclassified(): void
    {
        $classified = [...self::PROVIDER_ENDPOINTS, ...self::NOT_ENDPOINTS];
        $unclassified = [];

        foreach ($this->configurationHosts() as $host) {
            if (!in_array($host, $classified, true)) {
                $unclassified[] = $host;
            }
        }

        $this->assertSame(
            [],
            $unclassified,
            'These hosts are in the configuration and in neither list: ' . implode(', ', $unclassified) . '. Decide which each is. If '
            . 'it is an endpoint the application dials, adding it to PROVIDER_ENDPOINTS brings every test that names it under the rule '
            . 'above; if it is documentation or local, say so. Leaving it out would let a new provider arrive unchecked, which is how '
            . 'the rule above would quietly stop describing what this application can call.',
        );
    }

    public function test_the_two_lists_do_not_overlap_and_neither_is_empty(): void
    {
        $this->assertSame(
            [],
            array_values(array_intersect(self::PROVIDER_ENDPOINTS, self::NOT_ENDPOINTS)),
            'A host cannot be both an endpoint and not one.',
        );

        $this->assertGreaterThanOrEqual(20, count(self::PROVIDER_ENDPOINTS), 'the endpoint list has been emptied');
    }

    /** @return list<string> the provider endpoints a source file names */
    private function endpointsNamedIn(string $source): array
    {
        $named = [];
        foreach (self::PROVIDER_ENDPOINTS as $host) {
            if (str_contains($source, $host)) {
                $named[] = $host;
            }
        }

        return $named;
    }

    /** @return list<string> every host written as an absolute URL in the configuration, the application's and the modules' */
    private function configurationHosts(): array
    {
        $hosts = [];

        foreach ([...$this->filesUnder('config'), ...$this->filesUnder('Modules', 'config')] as $source) {
            preg_match_all('/https?:\/\/([A-Za-z0-9_.-]+)/', $source, $found);

            foreach ($found[1] as $host) {
                $hosts[rtrim($host, '.')] = true;
            }
        }

        return array_keys($hosts);
    }

    /** @return array<string, string> every PHP file under tests/, keyed by its path relative to the repository root */
    private function testFiles(): array
    {
        $files = [];
        $root = $this->root();

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/tests')) as $file) {
            if ($file->isDir() || $file->getExtension() !== 'php') {
                continue;
            }
            $files[substr($file->getPathname(), strlen($root) + 1)] = (string) file_get_contents($file->getPathname());
        }

        $this->assertGreaterThan(500, count($files), 'the test tree was not read, so nothing below means anything');

        return $files;
    }

    /** @return list<string> the contents of every PHP file under the directory, optionally only inside a named subdirectory */
    private function filesUnder(string $directory, ?string $inside = null): array
    {
        $sources = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/' . $directory)) as $file) {
            if ($file->isDir() || $file->getExtension() !== 'php') {
                continue;
            }
            if ($inside !== null && !str_contains($file->getPathname(), '/' . $inside . '/')) {
                continue;
            }
            $sources[] = (string) file_get_contents($file->getPathname());
        }

        return $sources;
    }

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
