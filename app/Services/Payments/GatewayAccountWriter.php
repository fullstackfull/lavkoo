<?php

namespace App\Services\Payments;

use App\Enums\GatewayMerchant;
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
 * WHOSE CREDENTIALS THEY ARE is somebody's answer, because nothing in a key says it ({@see GatewayMerchant}). A payment is confirmed, settled and given
 * back by the merchant that took it. New keys of that same merchant are written over the old ones, and the account goes on. Another merchant knows
 * nothing of the payments already taken, so it is given an account of its own: the one it replaces is switched off, keeps its credentials and finishes
 * its own payments, and nothing passes from one to the other. From then on it takes no credential that is not said to be its own merchant's.
 *
 * Nobody's answer is guessed. While the account has payments that still need its credentials ({@see PaymentsOfAnAccount}), a change that does not say
 * whose the new ones are is refused, and so is another merchant's for as long as the table has no room for a second account.
 *
 * One call is one save of an account, so the audit trail holds one line for each account an act changed: the replaced one and the new one, when a
 * merchant is replaced. Nothing here returns, logs or reports a credential.
 */
final class GatewayAccountWriter
{
    private const LABEL_LENGTH = 191;

    private const WEBHOOK_TOKEN_LENGTH = 48;

    public function __construct(
        private readonly GatewayAccountRegistry $registry,
        private readonly GatewayAccountSecrets $secrets,
        private readonly LegalEntityRegistry $companies,
        private readonly PaymentsOfAnAccount $payments,
    ) {
    }

    /**
     * The account in use for this country, gateway and environment: the stored one, or a new one that is switched off and not stored yet. An account
     * whose merchant was replaced is reached by its number alone.
     *
     * @throws GatewayAccountRefusedException when no account can be kept for them, or none of them has the number asked for
     */
    public function accountOf(string $country, string $gateway, string $environment, ?int $number = null): PaymentGatewayAccount
    {
        $this->refuseWhatHasNoAccount(country: $country, gateway: $gateway, environment: $environment);

        $identity = ['storefront_country' => $country, 'gateway' => $gateway, 'environment' => $environment];
        $stored = PaymentGatewayAccount::query()->where($identity)->get();

        if ($number !== null) {
            return $stored->find($number) ?? throw new GatewayAccountRefusedException(
                message: sprintf('%s has no %s account %d for %s.', $country, $environment, $number, $gateway),
                shown: translate('this_country_gateway_or_mode_has_no_account_of_its_own'),
            );
        }

        return $stored->first(static fn (PaymentGatewayAccount $account): bool => $account->isTheOneOfItsCountry())
            ?? new PaymentGatewayAccount($identity + ['status' => false]);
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
     * `$merchant` is asked only of credentials that take the place of stored ones, and of every credential of an account whose merchant was replaced. The
     * account answered is the one that holds what was given, which is a new one when another merchant takes over.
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
        ?GatewayMerchant $merchant = null,
    ): PaymentGatewayAccount {
        $given = array_filter($secrets, static fn (?string $secret): bool => trim((string) $secret) !== '');

        try {
            $written = DB::transaction(function () use ($account, $company, $label, $given, $newWebhookToken, $active, $merchant): PaymentGatewayAccount {
                if ($account->exists) {
                    $stored = PaymentGatewayAccount::query()->lockForUpdate()->findOrFail($account->getKey());
                    $account->setRawAttributes($stored->getAttributes(), sync: true);
                }

                $another = $this->isTakenOver(account: $account, merchant: $merchant);
                $replaced = $this->secrets->replacedBy(account: $account, secrets: $given);

                $this->refuseWhatTheReplacedDoesNotTake(account: $account, merchant: $merchant, givesCredentials: $given !== [], switchesOn: $active === true);
                $this->refuseAnotherMerchantWithNothingOfItsOwn(another: $another, replaced: $replaced);
                $this->refuseWhatItsPaymentsForbid(account: $account, merchant: $merchant, replaces: $replaced !== []);

                if ($another && $account->canBeKeptBesideAnother()) {
                    $active ??= $account->status;
                    // The page sends the name it shows with every save, and that one is the old merchant's.
                    $label = trim((string) $label) === (string) $account->label ? null : $label;
                    $account = $this->giveUpItsPlace(account: $account);
                }

                // Stopping an account is how a mistake in one is contained, so a write that does nothing else is never refused.
                $onlySwitchesOff = $account->exists && $active === false && $company === null && $label === null && $given === [] && !$newWebhookToken;
                $filedUnder = $onlySwitchesOff ? $account->legal_entity_id : $this->companyOf(account: $account, named: $company);

                $this->refuseWhatTakesNoPayment(account: $account, given: array_keys($given), active: $active, another: $another);

                $account->legal_entity_id = $filedUnder;
                $account->status = $active ?? $account->status;

                if ($newWebhookToken || !$account->exists) {
                    $account->webhook_path_token = Str::random(self::WEBHOOK_TOKEN_LENGTH);
                }

                $this->save(account: $account, label: $label, given: $given, ofAnotherMerchant: $another);

                return $account;
            });
        } catch (UniqueConstraintViolationException) {
            // Two people asked for the first account of a country at a gateway at the same moment: the table keeps the first, and the second is told so.
            throw $this->alreadyThere(account: $account);
        }

        $this->registry->flush();

        return $written;
    }

    /**
     * Keeps what the provider confirmed in writing for this account in one currency, in place of what was kept for that currency before, or forgets it
     * when nothing is given. What is on record for its other currencies stays.
     *
     * It is a promise about payments still to come. So an account whose merchant was replaced is given none, and neither is one that is filed under the
     * company of another country, because its provider confirmed nothing for the company that would sell through it. Forgetting one only makes the
     * account take less, so that is never refused.
     *
     * @param array{minimum: ?string, maximum: ?string, confirmed_by: string, confirmed_on: string, reference: ?string}|null $agreed
     *
     * @throws GatewayAccountRefusedException
     */
    public function recordAgreement(PaymentGatewayAccount $account, string $currency, ?array $agreed): PaymentGatewayAccount
    {
        $written = DB::transaction(function () use ($account, $currency, $agreed): PaymentGatewayAccount {
            $stored = PaymentGatewayAccount::query()->lockForUpdate()->findOrFail($account->getKey());

            if (!$stored->canHoldAnAgreement()) {
                throw $this->notInstalledYet();
            }

            if ($agreed !== null) {
                $this->refuseWhatTheReplacedDoesNotTake(account: $stored, merchant: null, givesCredentials: false, switchesOn: true);
                $this->companyOf(account: $stored, named: null);
            }

            $byCurrency = array_filter([$currency => $agreed] + ($stored->agreed_currencies ?? []));
            ksort($byCurrency);
            $stored->agreed_currencies = $byCurrency ?: null;
            $stored->save();

            return $stored;
        });

        $this->registry->flush();

        return $written;
    }

    /**
     * What can be refused of a change of credentials before anybody types one: nobody types a secret for an account that will not be written. The rest
     * is judged by {@see write()}, which sees what was typed.
     *
     * @param list<string> $names the credentials that are about to be asked for
     *
     * @throws GatewayAccountRefusedException
     */
    public function refuseBeforeASecretIsTyped(PaymentGatewayAccount $account, array $names, ?int $company, ?GatewayMerchant $merchant, ?bool $active): void
    {
        $replaces = array_intersect($names, $this->secrets->namesStored(account: $account)) !== [];

        $this->refuseWhatTheReplacedDoesNotTake(account: $account, merchant: $merchant, givesCredentials: $names !== [], switchesOn: $active === true);
        $this->refuseWhatItsPaymentsForbid(account: $account, merchant: $merchant, replaces: $replaces);

        // Another merchant's account holds nothing but what is asked for here, so what is not on the list will be missing.
        if ($this->isTakenOver(account: $account, merchant: $merchant)) {
            $this->refuseWhatTakesNoPayment(account: $account, given: $names, active: $active, another: true);
        }

        $this->companyOf(
            account: $replaces && $merchant === GatewayMerchant::Another ? $this->successorOf(account: $account) : $account,
            named: $company,
        );
    }

    /**
     * @param array<string, string> $given credentials, none of them blank. Those of another merchant leave nothing stored beside them.
     */
    private function save(PaymentGatewayAccount $account, ?string $label, array $given, bool $ofAnotherMerchant): void
    {
        if ($label !== null) {
            $account->label = trim($label) === '' ? null : Str::limit(trim($label), self::LABEL_LENGTH, '');
        }

        if ($given === []) {
            $account->save();

            return;
        }

        $everyName = [...GatewayAccountSecrets::everyName(), GatewayAccountSecrets::WEBHOOK_SECRET];

        $this->secrets->put(account: $account, secrets: $given, clear: $ofAnotherMerchant ? array_diff($everyName, array_keys($given)) : []);
    }

    /**
     * The old account steps aside for another merchant: it takes no new payment from here on, and holds everything it held for the ones it took.
     * Answers the row the other merchant is given, which starts empty.
     */
    private function giveUpItsPlace(PaymentGatewayAccount $account): PaymentGatewayAccount
    {
        $account->status = false;
        $account->in_use = null;
        $account->save();

        return $this->successorOf(account: $account);
    }

    private function successorOf(PaymentGatewayAccount $account): PaymentGatewayAccount
    {
        return new PaymentGatewayAccount($account->only(['storefront_country', 'gateway', 'environment']) + ['status' => false]);
    }

    private function isTakenOver(PaymentGatewayAccount $account, ?GatewayMerchant $merchant): bool
    {
        return $merchant === GatewayMerchant::Another && $this->secrets->namesStored(account: $account) !== [];
    }

    /** @param list<string> $replaced */
    private function refuseAnotherMerchantWithNothingOfItsOwn(bool $another, array $replaced): void
    {
        if ($another && $replaced === []) {
            throw new GatewayAccountRefusedException(
                message: 'Another merchant takes over with credentials of its own, and none were given that differ from the stored ones.',
                shown: translate('another_merchant_takes_over_with_all_of_its_own_credentials'),
            );
        }
    }

    /**
     * A replaced account lies beside the one that took its place, under the same country, gateway and company. So whatever is typed on it is taken only
     * when it is said to be its own merchant's, the first value of a credential it never held included.
     *
     * @throws GatewayAccountRefusedException
     */
    private function refuseWhatTheReplacedDoesNotTake(PaymentGatewayAccount $account, ?GatewayMerchant $merchant, bool $givesCredentials, bool $switchesOn): void
    {
        if ($account->isReplaced() && ($switchesOn || ($givesCredentials && $merchant !== GatewayMerchant::Same))) {
            throw new GatewayAccountRefusedException(
                message: 'The merchant of this account was replaced. It only finishes the payments it took: it is not switched on, and holds no credentials '
                    . 'but that merchant\'s own. New ones of the same merchant are written when that is said.',
                shown: translate('this_account_only_finishes_the_payments_it_took_because_another_merchant_replaced_it'),
            );
        }
    }

    /** @throws GatewayAccountRefusedException when the change would leave a payment with no merchant to finish it */
    private function refuseWhatItsPaymentsForbid(PaymentGatewayAccount $account, ?GatewayMerchant $merchant, bool $replaces): void
    {
        if (!$replaces || $merchant === GatewayMerchant::Same || !$account->exists) {
            return;
        }

        if ($merchant === null && $this->payments->needItsCredentials(account: $account)) {
            throw new GatewayAccountRefusedException(
                message: 'This account has payments that are not settled or can still be refunded, and only the merchant that took them can finish them. '
                    . 'Say whether the new credentials are of the same merchant or of another.',
                shown: translate('this_account_has_payments_its_merchant_must_finish_so_say_whose_the_new_credentials_are'),
            );
        }

        if ($merchant === GatewayMerchant::Another && !$account->canBeKeptBesideAnother() && $this->payments->needItsCredentials(account: $account)) {
            throw new GatewayAccountRefusedException(
                message: 'This account has payments that are not settled or can still be refunded, and there is no room for another merchant\'s account '
                    . 'beside it. Run the migrations first.',
                shown: translate('this_account_has_payments_its_merchant_must_finish_and_a_second_account_waits_for_the_migration'),
            );
        }
    }

    /**
     * What a payment would still need of this account once the write is done. An account that is on is the only way its country pays, so one that could
     * not take a payment would close the gateway there. Another merchant's account holds nothing but what this write brings.
     *
     * @param list<string> $given the names of the credentials this write brings
     *
     * @throws GatewayAccountRefusedException when the account would be on without them
     */
    private function refuseWhatTakesNoPayment(PaymentGatewayAccount $account, array $given, ?bool $active, bool $another): void
    {
        $startsToTakePayments = ($active ?? (bool) $account->status) && ($another || !$account->status);

        if (!$startsToTakePayments) {
            return;
        }

        $needed = GatewayAccountSecrets::neededToTakePayments(gateway: (string) $account->gateway);
        $missing = array_values(array_diff($needed, $another ? [] : $this->secrets->namesHeld(account: $account), $given));

        if ($missing !== []) {
            throw new GatewayAccountRefusedException(
                message: sprintf('This account cannot be switched on: a payment needs credentials it does not hold. Missing: %s.', implode(', ', $missing)),
                shown: translate('this_account_was_not_turned_on_because_a_payment_needs_credentials_it_does_not_hold'),
                missingCredentials: $missing,
            );
        }
    }

    /**
     * The company this account is stored under, whoever writes it: the one registered for its country.
     *
     * @throws GatewayAccountRefusedException when another company is named, or is the one the account is filed under
     */
    private function companyOf(PaymentGatewayAccount $account, ?int $named): ?int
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

    private function refuseWhatHasNoAccount(string $country, string $gateway, string $environment): void
    {
        if (!$this->registry->isMigrated()) {
            throw $this->notInstalledYet();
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

    private function notInstalledYet(): GatewayAccountRefusedException
    {
        return new GatewayAccountRefusedException(
            message: 'The payment_gateway_accounts table is not there yet, or not with every column. Run the migrations first.',
            shown: translate('the_gateway_accounts_of_the_companies_are_not_installed_yet'),
        );
    }

    private function alreadyThere(PaymentGatewayAccount $account): GatewayAccountRefusedException
    {
        return new GatewayAccountRefusedException(
            message: sprintf('%s already has a %s account for %s. Change that one.', $account->storefront_country, $account->environment, $account->gateway),
            shown: translate('this_country_already_has_an_account_for_this_gateway_and_mode'),
        );
    }
}
