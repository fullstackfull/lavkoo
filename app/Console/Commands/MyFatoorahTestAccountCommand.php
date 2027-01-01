<?php

namespace App\Console\Commands;

use App\Models\PaymentGatewayAccount;
use App\Services\MyFatoorah\ConnectionTester;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\Payments\GatewayAccountRegistry;
use Illuminate\Console\Command;

/**
 * Tests one company's own MyFatoorah account: its key, on the host listed for its country, in its own environment (D2-07).
 *
 * The button on the gateway's page tests the platform's one account and says nothing about a company's, so this is how an operator learns that an
 * account answers, and which methods its merchant has enabled, before its market's payments are taken through it. That is why it works on an account
 * that is not active yet and while GCC_PAYMENT_ACCOUNTS is still off. It is a read, and what it learns is kept beside the account it asked.
 */
class MyFatoorahTestAccountCommand extends Command
{
    protected $signature = 'myfatoorah:test-account
        {country : the storefront country whose company account is tested (for example KW)}
        {environment : test or live}';

    protected $description = "Test one company's own MyFatoorah account and list the payment methods its merchant has enabled";

    public function handle(GatewayAccountRegistry $registry, ConnectionTester $tester): int
    {
        if (!$registry->isMigrated()) {
            $this->error('The payment_gateway_accounts table is not there yet. Run the migrations first.');

            return self::FAILURE;
        }

        $country = strtoupper(trim((string) $this->argument('country')));
        $environment = trim((string) $this->argument('environment'));
        $account = $registry->everyAccountOf(gateway: GatewayConfigRepository::KEY)->first(
            static fn (PaymentGatewayAccount $account): bool => (string) $account->storefront_country === $country
                && (string) $account->environment === $environment
                && $account->isTheOneOfItsCountry(),
        );

        if ($account === null) {
            $this->error(sprintf('No MyFatoorah account is registered for %s in the "%s" environment.', $country, $environment));

            return self::FAILURE;
        }

        $result = $tester->testAccount(account: $account);

        if (!$result['ok']) {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->info($result['message']);
        $this->table(
            ['method', 'sent as', 'currency'],
            array_map(static fn (array $method): array => [$method['name'], $method['api_name'], $method['currency']], $result['methods']),
        );

        return self::SUCCESS;
    }
}
