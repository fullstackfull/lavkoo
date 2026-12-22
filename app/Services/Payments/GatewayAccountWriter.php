<?php

namespace App\Services\Payments;

use App\Exceptions\GatewayAccountRefusedException;
use App\Models\PaymentGatewayAccount;
use App\Services\Storefront\LegalEntityRegistry;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The one writer of a company's gateway account (D2-07, D2-08). `gcc:payment-account:upsert` and the panel's own screen both come through here, so
 * an account cannot be filed by one rule at the server's prompt and by another on a page.
 *
 * WHOSE ACCOUNT IT IS is not a field somebody fills in. DECISIONS.md settles it: a separate company sells in each country, with its own gateway
 * accounts, so the account of a country belongs to the company registered for that country. It is filed under that company when none is named, and any
 * other company is refused. An account that was stored under another country's company before this rule existed is left as it is -- nothing is moved by
 * itself, and a payment already stamped with it keeps it -- and it takes no change but being switched off until its own company is named for it.
 *
 * Silence is not disagreement, as in {@see AccountOfTheSellingCompany}. A country with no registered company has nothing to compare with, so its
 * account is written naming none, which every reader takes for the market's own company; a company that IS named for such a country is refused, because
 * nothing here can confirm it.
 *
 * One call is one save, so the audit trail holds one line for one act, and nothing here returns, logs or reports a credential.
 */
final class GatewayAccountWriter
{
    private const LABEL_LENGTH = 191;

    private const WEBHOOK_TOKEN_LENGTH = 48;

    public function __construct(
        private readonly GatewayAccountRegistry $registry,
        private readonly GatewayAccountSecrets $secrets,
        private readonly LegalEntityRegistry $companies,
    ) {
    }

    /**
     * The account of this country, gateway and environment: the stored one, or a new one that is switched off and not stored yet.
     *
     * @throws GatewayAccountRefusedException when no account can be kept for them
     */
    public function accountOf(string $country, string $gateway, string $environment): PaymentGatewayAccount
    {
        $this->refuseWhatHasNoAccount(country: $country, gateway: $gateway, environment: $environment);

        $identity = ['storefront_country' => $country, 'gateway' => $gateway, 'environment' => $environment];

        return PaymentGatewayAccount::query()->where($identity)->first() ?? new PaymentGatewayAccount($identity + ['status' => false]);
    }

    /**
     * The first account of a country at a gateway, in one environment. One that is already there is never written over: whoever asks for a new one has
     * not seen the credentials it would replace.
     *
     * @param array<string, string|null> $secrets
     *
     * @throws GatewayAccountRefusedException
     */
    public function open(string $country, string $gateway, string $environment, ?string $label = null, array $secrets = []): PaymentGatewayAccount
    {
        $account = $this->accountOf(country: $country, gateway: $gateway, environment: $environment);

        if ($account->exists) {
            throw $this->alreadyThere(account: $account);
        }

        return $this->write(account: $account, label: $label, secrets: $secrets);
    }

    /**
     * Writes what was given and leaves the rest as it is stored. A blank credential keeps the stored one ({@see GatewayAccountSecrets::put()}), and so
     * does a label, a company, a webhook address or a status that was not given.
     *
     * "As it is stored" is asked at the moment of writing and with the row locked. The credentials of an account are one value, and the command reads
     * the account before it waits for a secret to be typed: a write that started from that older reading would put back what somebody else has changed
     * in between.
     *
     * @param array<string, string|null> $secrets
     *
     * @throws GatewayAccountRefusedException
     */
    public function write(
        PaymentGatewayAccount $account,
        ?int $company = null,
        ?string $label = null,
        array $secrets = [],
        bool $newWebhookToken = false,
        ?bool $active = null,
    ): PaymentGatewayAccount {
        $given = array_filter($secrets, static fn (?string $secret): bool => trim((string) $secret) !== '');

        try {
            DB::transaction(function () use ($account, $company, $label, $given, $newWebhookToken, $active): void {
                if ($account->exists) {
                    $stored = PaymentGatewayAccount::query()->lockForUpdate()->findOrFail($account->getKey());
                    $account->setRawAttributes($stored->getAttributes(), sync: true);
                }

                // Stopping an account is how a mistake in one is contained, so a write that does nothing else is never refused.
                $onlySwitchesOff = $account->exists && $active === false && $company === null && $label === null && $given === [] && !$newWebhookToken;
                $filedUnder = $onlySwitchesOff ? $account->legal_entity_id : $this->companyOf(account: $account, named: $company);

                $missing = $active === true && !$account->status ? $this->missingForAPayment(account: $account, given: array_keys($given)) : [];

                if ($missing !== []) {
                    throw new GatewayAccountRefusedException(
                        message: sprintf('This account cannot be switched on: a payment needs credentials it does not hold. Missing: %s.', implode(', ', $missing)),
                        shown: translate('this_account_was_not_turned_on_because_a_payment_needs_credentials_it_does_not_hold'),
                        missingCredentials: $missing,
                    );
                }

                $account->legal_entity_id = $filedUnder;
                $account->status = $active ?? $account->status;

                if ($label !== null) {
                    $account->label = trim($label) === '' ? null : Str::limit(trim($label), self::LABEL_LENGTH, '');
                }

                if ($newWebhookToken || !$account->exists) {
                    $account->webhook_path_token = Str::random(self::WEBHOOK_TOKEN_LENGTH);
                }

                if ($given === []) {
                    $account->save();
                } else {
                    $this->secrets->put(account: $account, secrets: $given);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Two people asked for the first account of a country at a gateway at the same moment: the table keeps the first, and the second is told so.
            throw $this->alreadyThere(account: $account);
        }

        $this->registry->flush();

        return $account;
    }

    /**
     * The company this account is stored under, whoever writes it: the one registered for its country. Asked by {@see write()}, and by the command
     * before it prompts, so that nobody types a secret for an account that will be refused.
     *
     * @throws GatewayAccountRefusedException when another company is named, or is the one the account is filed under
     */
    public function companyOf(PaymentGatewayAccount $account, ?int $named): ?int
    {
        $country = (string) $account->storefront_country;
        $own = $this->companies->forCountry($country)?->id;

        if ($named !== null && $named !== $own) {
            throw new GatewayAccountRefusedException(
                message: $own === null
                    ? sprintf(
                        'Company %d cannot be confirmed as the company of %s: legal entities are switched off, or hold no active company of that country. Register it first, or leave the company out.',
                        $named,
                        $country,
                    )
                    : sprintf('Company %d is not the company registered for %s, which is company %d. A gateway account belongs to the company of its country.', $named, $country, $own),
                shown: translate('a_gateway_account_belongs_to_the_company_registered_for_its_country'),
            );
        }

        $filed = $named ?? $account->legal_entity_id ?? $own;

        if ($own !== null && $filed !== $own) {
            throw new GatewayAccountRefusedException(
                message: sprintf(
                    'This account is filed under company %d and the company registered for %s is company %d. Name company %d to file it there, once its credentials are that company\'s own.',
                    $filed,
                    $country,
                    $own,
                    $own,
                ),
                shown: translate('this_gateway_account_is_filed_under_the_company_of_another_country'),
            );
        }

        return $filed;
    }

    /**
     * What a payment would still need of this account once the write is done. An account that is on is the only way its country pays, so one that could
     * not take a payment would close the gateway there.
     *
     * @param list<string> $given the names of the credentials this write brings
     *
     * @return list<string>
     */
    private function missingForAPayment(PaymentGatewayAccount $account, array $given): array
    {
        $needed = GatewayAccountSecrets::NEEDED_FOR_A_PAYMENT[$account->gateway] ?? GatewayAccountSecrets::NAMES;

        return array_values(array_diff($needed, $this->secrets->namesHeld(account: $account), $given));
    }

    private function refuseWhatHasNoAccount(string $country, string $gateway, string $environment): void
    {
        if (!$this->registry->isMigrated()) {
            throw new GatewayAccountRefusedException(
                message: 'The payment_gateway_accounts table is not there yet. Run the migrations first.',
                shown: translate('the_gateway_accounts_of_the_companies_are_not_installed_yet'),
            );
        }

        if (!in_array($country, StorefrontResolver::fromConfig()->countriesServed(), true)) {
            throw new GatewayAccountRefusedException(
                message: StorefrontCountry::refusalToFileUnder($country) ?? sprintf('%s is not one of the configured storefront countries.', $country),
                shown: translate('this_country_gateway_or_mode_has_no_account_of_its_own'),
            );
        }

        if (!$this->registry->covers(gateway: $gateway)) {
            throw new GatewayAccountRefusedException(
                message: sprintf('%s is not one of the gateways that may be configured per company (gcc.storefronts.payment_accounts.gateways).', $gateway),
                shown: translate('this_country_gateway_or_mode_has_no_account_of_its_own'),
            );
        }

        if (GatewayAccountRegistry::environment($environment) !== $environment) {
            throw new GatewayAccountRefusedException(
                message: 'The environment is test or live.',
                shown: translate('this_country_gateway_or_mode_has_no_account_of_its_own'),
            );
        }
    }

    private function alreadyThere(PaymentGatewayAccount $account): GatewayAccountRefusedException
    {
        return new GatewayAccountRefusedException(
            message: sprintf('%s already has a %s account for %s. Change that one.', $account->storefront_country, $account->environment, $account->gateway),
            shown: translate('this_country_already_has_an_account_for_this_gateway_and_mode'),
        );
    }
}
