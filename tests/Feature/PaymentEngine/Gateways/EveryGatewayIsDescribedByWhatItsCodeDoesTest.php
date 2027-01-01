<?php

namespace Tests\Feature\PaymentEngine\Gateways;

use App\Enums\GlobalConstant;
use App\Enums\Payments\GatewayStanding;
use App\Enums\Payments\PaymentCapability;
use App\Http\Requests\Admin\PaymentMethodUpdateRequest;
use App\Services\Payments\Engine\Contracts\DescribesGateways;
use App\Services\Payments\Engine\Contracts\PaymentConnector;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\Payments\Gateways\GatewaysThatStood;
use App\Services\Payments\GatewaysThatCanBeAsked;
use App\Services\Payments\PaymentGatewayCatalog;
use App\Utils\Helpers;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use ReflectionMethod;
use Tests\TestCase;

/**
 * A gateway is described, and may have accounts, and is called as the account of its payment, or this test says which of the three is missing. It reads the
 * lists and the files themselves, so a gateway somebody adds to any of them is asked about here without a list of this test being remembered.
 */
class EveryGatewayIsDescribedByWhatItsCodeDoesTest extends TestCase
{
    /** It keeps the tests of its isolation elsewhere: the tests of MyFatoorah. Tabby and Tamara are described by their connectors, and EveryContractIsKeptToItsOwnTest holds theirs. */
    private const ISOLATED_BY_TESTS_OF_THEIR_OWN = ['fatoorah'];

    /** What a call to a provider, or a credential for one, looks like in the controllers that stood before. */
    private const TALKS_TO_A_PROVIDER = '~GatewayAnswer::to\(|Session::create|Session::retrieve|new LiqPay\(|->cnb_form|\$this->(?:config_values|settings|config|store_id|store_password|access_token|apiKey|secret)\b~';

    public function test_every_name_the_shop_knows_a_gateway_by_has_one_description(): void
    {
        foreach (app()->tagged('payments.gateways') as $part) {
            $ofOnePart = array_map(static fn (GatewayDescription $gateway): string => $gateway->key, iterator_to_array($part->gateways(), false));
            $this->assertSame(array_unique($ofOnePart), $ofOnePart, 'described twice by one part');
        }
        foreach (app()->tagged('payments.connectors') as $connector) {
            $this->assertArrayNotHasKey($connector->describe()->key, $this->byKey(), 'a connector describes its gateway itself');
        }
        $keys = array_values(array_unique(array_map(static fn (GatewayDescription $gateway): string => $gateway->key, $this->described())));

        $this->assertSame([], array_values(array_diff($this->everyNameInAList(), $keys)), 'these gateways have no description: add one to GatewaysThatStood');
        $this->assertSame(
            [],
            array_values(array_diff($keys, $this->everyNameInAList(), ['cash_on_delivery', 'offline_payment', 'wallet'])),
            'and these are described and stand in no list',
        );
    }

    public function test_an_older_spelling_answers_with_its_gateway_and_is_no_gateway_of_its_own(): void
    {
        $described = $this->byKey();
        foreach (PaymentGatewayCatalog::ALIASES as $alias => $gateway) {
            $this->assertArrayNotHasKey($alias, $described);
            $this->assertContains($alias, $described[$gateway]->aliases);
            $this->assertArrayHasKey($alias, PaymentGatewayCatalog::startRoutes(), 'a link that was sent still opens');
        }
    }

    /** No ability is claimed that no file proves, and none that a file proves is kept quiet. */
    public function test_an_ability_is_described_where_a_file_proves_it_and_nowhere_else(): void
    {
        $proofs = require base_path('scripts/payments/gateway_proofs.php');
        $proved = [];
        foreach ($proofs as $ability => $gateways) {
            $this->assertNotNull(PaymentCapability::tryFrom($ability));
            foreach ($gateways as $gateway => [$file, $expression]) {
                $this->assertMatchesRegularExpression($expression, File::get(base_path($file)), "{$gateway}: {$ability} is no longer where it was proved");
                $proved[$gateway][] = $ability;
            }
        }

        foreach ($this->byKey() as $key => $gateway) {
            $this->assertEqualsCanonicalizing(
                $proved[$key] ?? [],
                array_map(static fn (PaymentCapability $capability): string => $capability->value, $gateway->capabilities),
                "{$key} says it can do something else than its code",
            );
        }
        $this->assertEqualsCanonicalizing(
            array_keys(GatewaysThatCanBeAsked::ALL),
            array_keys(array_filter($proofs['read_state'], static fn (array $proof): bool => str_ends_with($proof[0], 'GatewaysThatCanBeAsked.php'))),
        );
    }

    public function test_the_page_of_the_part_says_what_the_files_say(): void
    {
        exec(PHP_BINARY . ' ' . escapeshellarg(base_path('scripts/payments/gateway_table.php')) . ' --check', $said, $answer);

        $this->assertSame(0, $answer, implode("\n", $said));
        foreach (app()->tagged('payments.connectors') as $connector) {
            $this->assertStringContainsString("| `{$connector->describe()->key}, connector` |", File::get(base_path('docs/payments/gateways.md')));
        }
    }

    /** A gateway declares that it starts a payment exactly where the page that does it is here: whoever writes the page changes the description. */
    public function test_a_gateway_can_start_exactly_where_this_shop_has_the_page_that_starts_it(): void
    {
        $paths = array_map(static fn ($route): string => $route->uri(), Route::getRoutes()->getRoutes());
        $described = $this->byKey();
        foreach (PaymentGatewayCatalog::canonicalStartRoutes() as $gateway => $path) {
            if (!isset($described[$gateway]) && app(PaymentConnectors::class)->connector($gateway) !== null) {
                continue;
            }
            $this->assertSame(GatewayStanding::ADDON, $described[$gateway]->standing, "{$gateway} has no connector");
            $this->assertSame(in_array($path, $paths, true), $described[$gateway]->can(PaymentCapability::START), $gateway);
        }
    }

    /** A gateway that can start and may have no account of a company is one a payment of a company would take the shop's own money through. */
    public function test_a_gateway_that_can_start_may_have_accounts(): void
    {
        $mayHaveAccounts = (array) (require config_path('gcc.php'))['storefronts']['payment_accounts']['gateways'];
        foreach ($this->byKey() as $key => $gateway) {
            $this->assertSame(
                $gateway->can(PaymentCapability::SEVERAL_ACCOUNTS),
                in_array($key, $mayHaveAccounts, true),
                "{$key}: config/gcc.php and its description disagree about accounts of companies",
            );
            $this->assertSame(
                $gateway->can(PaymentCapability::START),
                $gateway->can(PaymentCapability::SEVERAL_ACCOUNTS),
                "{$key} can start outside the choice of accounts",
            );
        }
        foreach ($mayHaveAccounts as $key) {
            $this->assertTrue(app(PaymentConnectors::class)->describe($key)?->can(PaymentCapability::SEVERAL_ACCOUNTS), "{$key} may have accounts and does not say that it reads them");
        }
    }

    public function test_every_gateway_with_accounts_has_its_isolation_tested(): void
    {
        $withAccounts = array_keys(array_filter($this->byKey(), static fn (GatewayDescription $gateway): bool => $gateway->can(PaymentCapability::SEVERAL_ACCOUNTS)));

        $this->assertEqualsCanonicalizing(
            $withAccounts,
            [...array_keys(EveryGatewayIsCalledAsTheAccountOfItsPaymentTest::gateways()), ...self::ISOLATED_BY_TESTS_OF_THEIR_OWN],
        );
    }

    /** Every address of these gateways, and the question of the server, take the account of the payment before anything is said to the provider. */
    public function test_no_address_of_a_gateway_speaks_to_its_provider_without_the_account_of_the_payment(): void
    {
        $asked = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            [$class, $method] = [...explode('@', $route->getActionName(), 2), ''];
            if (str_starts_with($class, 'App\Http\Controllers\Payment_Methods\\')
                && in_array('App\Services\Payments\Gateways\TakesTheAccountOfAPayment', class_uses_recursive($class), true)) {
                $asked["{$class}@{$method}"] = [$class, $method];
                $asked["{$class}@whatBecameOf"] = [$class, 'whatBecameOf'];
            }
        }
        $this->assertGreaterThan(30, count($asked));

        $withoutAnAccount = [];
        foreach ($asked as $name => [$class, $method]) {
            if (!method_exists($class, $method)) {
                continue;
            }
            $source = $this->sourceReachedFrom($class, $method);
            if (preg_match(self::TALKS_TO_A_PROVIDER, $source) === 1 && !str_contains($source, 'takesTheAccountOf(')) {
                $withoutAnAccount[] = $name;
            }
        }
        $this->assertSame([], $withoutAnAccount);
    }

    /** The form of the older page and the description ask for the same things, so nothing one provider needs is asked of another. */
    public function test_a_description_asks_for_the_fields_the_shops_own_page_asks_for(): void
    {
        foreach ($this->byKey() as $key => $gateway) {
            $request = PaymentMethodUpdateRequest::create('/', 'PUT', ['gateway' => $key, 'status' => 1, 'supported_country' => 'egypt', 'secret_key' => 'x']);
            $asked = array_diff(array_keys($request->rules()), ['gateway', 'mode', 'status', 'callback_url']);
            if ($asked === []) {
                continue;
            }
            $fields = array_map(static fn (CredentialField $field): string => $field->name, $gateway->fields);
            $this->assertSame([], array_values(array_diff($fields, $asked)), "{$key} is described with a field its page does not ask for");
            $this->assertSame([], array_values(array_diff($asked, $fields)), "{$key} misses a field");
        }
    }

    /** A new connector cannot bring a field an account has no name for: a secret would be stored without being hidden in the trail of changes. */
    public function test_every_field_of_a_connector_has_its_name_among_the_secrets_or_the_details_of_an_account(): void
    {
        foreach (app()->tagged('payments.connectors') as $connector) {
            foreach ($connector->describe()->fields as $field) {
                $where = $connector->describe()->key . ': ' . $field->name;
                if ($field->isSecret) {
                    $this->assertContains($field->name, [...GatewayAccountSecrets::NAMES, GatewayAccountSecrets::WEBHOOK_SECRET], "{$where} is a secret, add it to GatewayAccountSecrets::NAMES");
                } else {
                    $this->assertContains($field->name, GatewayAccountSecrets::everyName(), "{$where} is no secret, add it to GatewayAccountSecrets::DETAILS");
                }
            }
        }
    }

    public function test_a_secret_is_described_as_one(): void
    {
        foreach ($this->byKey() as $key => $gateway) {
            foreach ($gateway->fields as $field) {
                if (preg_match('/secret|password|private|token|hmac|server_key|merchant_key|working|pass_phrase|activation/i', $field->name) === 1) {
                    $this->assertTrue($field->isSecret, "{$key}: {$field->name}");
                }
            }
        }
    }

    public function test_every_word_of_a_description_is_written_in_every_language(): void
    {
        $words = [];
        foreach ($this->described() as $gateway) {
            $words = [...$words, $gateway->words, ...array_filter([$gateway->limit]), ...array_map(static fn (CredentialField $field): string => $field->words, $gateway->fields)];
        }
        foreach (File::directories(resource_path('lang')) as $folder) {
            $written = (require "{$folder}/messages.php") + (require "{$folder}/new-messages.php");
            $this->assertSame([], array_values(array_diff(array_unique($words), array_keys($written))), basename($folder));
        }
    }

    public function test_a_currency_of_a_description_has_its_own_coin(): void
    {
        $described = $this->byKey();

        $this->assertSame(['places' => 2, 'step' => 1], $described['paytabs']->currencies['SAR']);
        $this->assertSame(['places' => 3, 'step' => 1], $described['paytabs']->currencies['KWD']);
        $this->assertSame(['places' => 0, 'step' => 1], $described['stripe']->currencies['JPY']);
        $this->assertNull($described['mercadopago_pix']->currencies, 'nobody wrote any down, which is not the same as none');
    }

    /** @return list<GatewayDescription> */
    private function described(): array
    {
        $described = [];
        foreach (app()->tagged('payments.gateways') as $part) {
            $this->assertInstanceOf(DescribesGateways::class, $part);
            $described = [...$described, ...iterator_to_array($part->gateways(), false)];
        }
        $keys = array_map(static fn (GatewayDescription $gateway): string => $gateway->key, $described);
        foreach (app()->tagged('payments.connectors') as $connector) {
            /** @var PaymentConnector $connector */
            if (!in_array($connector->describe()->key, $keys, true)) {
                $described[] = $connector->describe();
            }
        }

        return $described;
    }

    /** @return array<string, GatewayDescription> what GatewaysThatStood says, which is what this part answers for */
    private function byKey(): array
    {
        $described = [];
        foreach (app(GatewaysThatStood::class)->gateways() as $gateway) {
            $described[$gateway->key] = $gateway;
        }

        return $described;
    }

    /** @return list<string> */
    private function everyNameInAList(): array
    {
        $names = [
            ...array_keys(PaymentGatewayCatalog::startRoutes()),
            ...array_keys((new PaymentGatewayCatalog())->declaredCurrencies()),
            ...Helpers::getDefaultPaymentGateways(),
            ...array_column(GATEWAYS_PAYMENT_METHODS, 'key'),
            ...array_diff(GlobalConstant::configurablePaymentGateways(), GlobalConstant::PAYMENT_CONFIG_KEYS_THAT_ARE_NOT_GATEWAYS),
            ...array_keys(GatewaysThatCanBeAsked::ALL),
            ...array_keys(GatewayAccountSecrets::NEEDED_FOR_A_PAYMENT),
            ...(array) config('gcc.storefronts.payment_accounts.gateways'),
            // One that only ever ran through its connector stands in none of the lists above.
            ...array_map(static fn (PaymentConnector $one): string => $one->describe()->key, iterator_to_array(app()->tagged('payments.connectors'), false)),
        ];

        return array_values(array_unique(array_map(PaymentGatewayCatalog::canonicalKey(...), $names)));
    }

    /** The text of a method and of every method of its class it leads to. */
    private function sourceReachedFrom(string $class, string $method): string
    {
        $reached = [];
        $ahead = [$method];
        while ($ahead !== []) {
            $name = array_pop($ahead);
            if (isset($reached[$name]) || !method_exists($class, $name) || (new ReflectionMethod($class, $name))->getFileName() !== (new ReflectionClass($class))->getFileName()) {
                continue;
            }
            $written = new ReflectionMethod($class, $name);
            $lines = array_slice(file($written->getFileName()), $written->getStartLine() - 1, $written->getEndLine() - $written->getStartLine() + 1);
            $reached[$name] = implode('', $lines);
            preg_match_all('/\$this->(\w+)\(/', $reached[$name], $called);
            $ahead = [...$ahead, ...$called[1]];
        }

        return implode("\n", $reached);
    }
}
