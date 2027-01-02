<?php

namespace App\Services\Payments\Engine\Accounts;

use App\Enums\Payments\AccountStanding;
use App\Enums\Payments\ExclusionReason;
use App\Models\PaymentAttempt;
use App\Models\PaymentGatewayAccount;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use App\Services\Payments\Engine\Contracts\KnowsWhatItsTerminalTakes;
use App\Services\Payments\Engine\Contracts\StandsAtHostsOfItsProvider;
use App\Services\Payments\Engine\Data\AccountInUse;
use App\Services\Payments\Engine\Data\ConnectionCheck;
use App\Services\Payments\Engine\Data\CredentialField;
use App\Services\Payments\Engine\Data\GatewayDescription;
use App\Services\Payments\Engine\EngineTables;
use App\Services\Payments\GatewayAccountRegistry;
use App\Services\Payments\GatewayAccountSecrets;
use DomainException;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * The merchant accounts that assignments govern: written, opened for one call of a connector, checked and stopped.
 *
 * An account is one merchant for good. New keys of the same merchant are written into it and count its version up; another merchant is an account of its
 * own, and the first goes on reading, settling and giving back what it took. Whatever the keys are changed to, they are taken for new payments only after
 * a check, by the provider or by a person, said that they are of this merchant.
 */
#[Singleton]
final class MerchantAccounts
{
    private const TOKEN_LENGTH = 48;

    private const SCOPE_LENGTH = 100;

    /** What may be changed of an account beside its keys. The merchant is not among it. */
    private const CHANGEABLE = [
        'label', 'region', 'terminal', 'is_shared_outside',
        ...self::CONTRACT,
    ];

    /** What its contract says. A payment that began keeps what was said then. */
    private const CONTRACT = [
        'contract_country', 'merchant_country', 'contract_reference', 'branch_code', 'contract_starts_at', 'contract_ends_at', 'contract_terms', 'agreed_currencies',
    ];

    public function __construct(
        private readonly PaymentConnectors $connectors,
        private readonly GatewayAccountSecrets $secrets,
        private readonly GatewayAccountRegistry $registry,
        private readonly EngineTables $tables,
        private readonly WritesAContract $contracts,
    ) {
    }

    /**
     * @param int|null $companyId the owner of the merchant account, null for a shop that registers no companies
     * @param array<string, string|null> $secrets
     * @param array<string, mixed> $facts of {@see CHANGEABLE}
     * @throws DomainException
     */
    public function add(
        string $gateway,
        string $environment,
        string $country,
        ?int $companyId,
        ?string $externalMerchant,
        #[SensitiveParameter] array $secrets = [],
        array $facts = [],
    ): PaymentGatewayAccount {
        if (!$this->tables->hasColumn('payment_gateway_accounts', 'governed_by_assignments')) {
            throw new DomainException('the_tables_of_payments_are_not_installed_yet');
        }
        $description = $this->described(gateway: $gateway);
        $merchant = trim((string) $externalMerchant) ?: null;

        $account = DB::transaction(function () use ($description, $environment, $country, $companyId, $merchant, $secrets, $facts): PaymentGatewayAccount {
            $account = new PaymentGatewayAccount([
                'storefront_country' => strtoupper($country),
                'gateway' => $description->key,
                'environment' => GatewayAccountRegistry::environment($environment),
                'legal_entity_id' => $companyId ?: null,
                'webhook_path_token' => Str::random(self::TOKEN_LENGTH),
                'status' => false,
            ]);
            $account->forceFill(['governed_by_assignments' => true, 'in_use' => null, 'external_merchant' => $merchant, 'credentials_version' => 1]);
            $this->fill(account: $account, description: $description, facts: $facts);
            $this->refuseASecondOfOneMerchant(account: $account);
            $this->secrets->put(account: $account, secrets: $secrets);

            return $account->refresh();
        });
        $this->registry->flush();

        return $account;
    }

    /**
     * @param array<string, mixed> $facts of {@see CHANGEABLE}
     * @throws DomainException
     */
    public function change(PaymentGatewayAccount $account, array $facts): PaymentGatewayAccount
    {
        $this->refuseWhatIsNotGoverned(account: $account);
        $this->fill(account: $account, description: $this->described(gateway: $account->gateway), facts: $facts);
        if ($account->isDirty('region')) {
            $this->refuseASecondOfOneMerchant(account: $account);
        }
        $account->save();
        $this->registry->flush();

        return $account;
    }

    /**
     * New keys of the same merchant. A check that passed just now, with these very keys, keeps the account taking payments; without one it waits for one.
     *
     * @param array<string, string|null> $secrets a blank one keeps what is stored
     * @throws DomainException
     */
    public function renewKeys(PaymentGatewayAccount $account, #[SensitiveParameter] array $secrets, ?ConnectionCheck $check = null, ?int $by = null): PaymentGatewayAccount
    {
        $this->refuseWhatIsNotGoverned(account: $account);
        $written = DB::transaction(function () use ($account, $secrets, $check, $by): PaymentGatewayAccount {
            $stored = PaymentGatewayAccount::query()->lockForUpdate()->findOrFail($account->id);
            $changes = $this->secrets->replacedBy(account: $stored, secrets: $secrets) !== []
                || array_diff(array_keys(array_filter($secrets)), $this->secrets->namesStored(account: $stored)) !== [];
            if ($changes) {
                $isProved = $check !== null && $check->asked && $check->passed && $this->isOfThisMerchant(account: $stored, merchant: $check->externalMerchant);
                $stored->forceFill([
                    'credentials_version' => $stored->credentials_version + 1,
                    'verified_at' => $isProved ? now() : null,
                    'verified_by' => $isProved ? $by : null,
                ]);
            }
            $this->secrets->put(account: $stored, secrets: $secrets);

            return $stored;
        });
        $this->registry->flush();

        return $written;
    }

    /**
     * Payments and refunds of this account are asked about with its keys as they are now, so the keys of somebody else never take their place.
     *
     * @param array<string, string|null> $secrets not stored yet
     * @throws DomainException where the provider says that they are of another merchant
     */
    public function refuseKeysOfAnotherMerchant(PaymentGatewayAccount $account, #[SensitiveParameter] array $secrets): void
    {
        $this->refuseWhatIsNotGoverned(account: $account);
        $check = array_filter($secrets) === [] ? null : $this->check(account: $account, secrets: $secrets);
        if (!$this->isOfThisMerchant(account: $account, merchant: $check?->externalMerchant)) {
            throw new DomainException('the_provider_does_not_confirm_this_merchant');
        }
    }

    /**
     * Asks the connector, where it can look without changing anything at the provider. Keys that are not stored yet may be given and stay unstored.
     *
     * @param array<string, string|null> $secrets
     */
    public function check(PaymentGatewayAccount $account, #[SensitiveParameter] array $secrets = []): ?ConnectionCheck
    {
        return $this->connectors->connector($account->gateway)?->check(account: $this->open(account: $account, instead: $secrets));
    }

    /**
     * A person, or a check that asked the provider, says that the account is of this merchant and works.
     *
     * @throws DomainException where the provider named another merchant, or the keys are not all there
     */
    public function verify(PaymentGatewayAccount $account, ?int $by, ?ConnectionCheck $check = null): PaymentGatewayAccount
    {
        $this->refuseWhatIsNotGoverned(account: $account);
        $this->refuseWhatCannotBeSent(account: $account);
        if ($check !== null && (!$check->passed || !$this->isOfThisMerchant(account: $account, merchant: $check->externalMerchant))) {
            throw new DomainException('the_provider_does_not_confirm_this_merchant');
        }
        if ($account->external_merchant === null && $check?->externalMerchant !== null) {
            $account->external_merchant = $check->externalMerchant;
            $this->refuseASecondOfOneMerchant(account: $account);
        }
        $account->forceFill(['verified_at' => now(), 'verified_by' => $by])->save();
        $this->registry->flush();

        return $account;
    }

    /** Off ends new payments alone: what was taken is read, settled and given back as before. */
    public function switch(PaymentGatewayAccount $account, bool $on): PaymentGatewayAccount
    {
        $this->refuseWhatIsNotGoverned(account: $account);
        if ($on) {
            $this->refuseWhatCannotBeSent(account: $account);
        }
        $account->forceFill(['status' => $on])->save();
        $this->registry->flush();

        return $account;
    }

    /** @param array<string, string|null> $instead keys to use in place of the stored ones, for a check before they are stored */
    public function open(PaymentGatewayAccount $account, #[SensitiveParameter] array $instead = []): AccountInUse
    {
        $credentials = [GatewayAccountSecrets::WEBHOOK_SECRET => $this->secrets->webhookSecret(account: $account)];
        foreach ($this->secrets->namesOf(account: $account) as $name) {
            $credentials[$name] = $this->secrets->read(account: $account, name: $name);
        }

        return new AccountInUse(
            id: (int) $account->id,
            gateway: (string) $account->gateway,
            environment: (string) $account->environment,
            region: $account->region,
            externalMerchant: $account->external_merchant,
            credentials: array_filter([...$credentials, ...array_filter($instead)], is_string(...)),
        );
    }

    /**
     * What a payment needs and the account does not hold, by name.
     *
     * @return list<string>
     */
    public function missing(PaymentGatewayAccount $account): array
    {
        $fields = $this->connectors->describe((string) $account->gateway)?->fields ?? [];
        $needed = $fields === []
            ? GatewayAccountSecrets::neededToTakePayments(gateway: (string) $account->gateway)
            : array_column(array_filter($fields, static fn (CredentialField $field): bool => $field->isRequired && $field->isOf(region: $account->region)), 'name');

        return array_values(array_diff($needed, $this->secrets->namesStored(account: $account)));
    }

    /** Why nothing can be sent as this account, or null. */
    public function whyNothingIsSent(PaymentGatewayAccount $account): ?ExclusionReason
    {
        $connector = $this->connectors->connector((string) $account->gateway);

        return match (true) {
            $this->missing(account: $account) !== [] => ExclusionReason::MISSING_CREDENTIALS,
            $connector instanceof StandsAtHostsOfItsProvider && !$connector->isAtItsProvider(account: $this->open(account: $account)) => ExclusionReason::ADDRESS_OF_THE_CONTRACT,
            $connector instanceof KnowsWhatItsTerminalTakes && !$connector->isItsTerminalRecorded(account: $this->open(account: $account)) => ExclusionReason::TERMINAL_NOT_RECORDED,
            default => null,
        };
    }

    private function refuseWhatCannotBeSent(PaymentGatewayAccount $account): void
    {
        $why = $this->whyNothingIsSent(account: $account);
        if ($why !== null) {
            throw new DomainException(self::inWords(why: $why));
        }
    }

    /** The same for whoever reads a refusal, as a key to translate. */
    public static function inWords(ExclusionReason $why): string
    {
        return match ($why) {
            ExclusionReason::ADDRESS_OF_THE_CONTRACT => AccountStanding::ADDRESS_IS_MISSING->value,
            ExclusionReason::TERMINAL_NOT_RECORDED => AccountStanding::TERMINAL_NOT_RECORDED->value,
            default => 'a_payment_needs_keys_this_account_does_not_hold',
        };
    }

    /** What its references are held under: nothing where the provider numbers every payment of every merchant, else the merchant itself. */
    public function referenceScope(PaymentGatewayAccount $account): string
    {
        $gateway = $this->connectors->describe((string) $account->gateway);
        if ($gateway?->referenceScope === 'gateway') {
            return '';
        }
        $merchant = $account->external_merchant ?? 'account:' . $account->id;
        // Two regions of one provider count their merchants each by itself, so one number in both is two merchants.
        $scope = ($gateway?->regions ?? []) === [] ? $merchant : $account->region . ':' . $merchant;

        return strlen($scope) <= self::SCOPE_LENGTH ? $scope : sha1($scope);
    }

    /** @param array<string, mixed> $facts */
    private function fill(PaymentGatewayAccount $account, GatewayDescription $description, array $facts): void
    {
        $given = array_intersect_key($facts, array_flip(self::CHANGEABLE));
        if (array_key_exists('region', $given)) {
            $given['region'] = trim((string) $given['region']) ?: null;
            if ($given['region'] !== null && $description->regions !== [] && !isset($description->regions[$given['region']])) {
                throw new DomainException('this_gateway_has_no_such_region');
            }
            $this->refuseAnotherRegionAfterAPayment(account: $account, region: $given['region']);
        }
        $account->forceFill([...array_diff_key($given, array_flip(self::CONTRACT)), ...$this->contracts->written(array_intersect_key($given, array_flip(self::CONTRACT)))]);
        if ($account->contract_starts_at !== null && $account->contract_ends_at !== null && $account->contract_ends_at <= $account->contract_starts_at) {
            throw new DomainException('it_ends_before_it_starts');
        }
    }

    /** The region is part of where a merchant is: a payment is read again in the one it was made in. */
    private function refuseAnotherRegionAfterAPayment(PaymentGatewayAccount $account, ?string $region): void
    {
        if ($account->exists && $account->region !== $region && $this->tables->has('payment_attempts') && PaymentAttempt::query()->where('account_id', $account->id)->exists()) {
            throw new DomainException('this_account_took_payments_in_its_region');
        }
    }

    private function refuseASecondOfOneMerchant(PaymentGatewayAccount $account): void
    {
        if ($account->external_merchant === null) {
            return;
        }
        $isThere = PaymentGatewayAccount::query()
            ->where(['gateway' => $account->gateway, 'environment' => $account->environment, 'external_merchant' => $account->external_merchant])
            ->when($account->region !== null, static fn ($others) => $others->where(static fn ($where) => $where->whereNull('region')->orWhere('region', $account->region)))
            ->when($account->exists, static fn ($others) => $others->whereKeyNot($account->id))
            ->exists();
        if ($isThere) {
            throw new DomainException('this_merchant_has_an_account_already_so_assign_that_one');
        }
    }

    private function isOfThisMerchant(PaymentGatewayAccount $account, ?string $merchant): bool
    {
        return $merchant === null || $account->external_merchant === null || $merchant === $account->external_merchant;
    }

    private function refuseWhatIsNotGoverned(PaymentGatewayAccount $account): void
    {
        if (!$account->isGovernedByAssignments()) {
            throw new DomainException('this_account_is_of_one_country_and_is_changed_on_its_own_page');
        }
    }

    private function described(string $gateway): GatewayDescription
    {
        $description = $this->connectors->describe($gateway);
        if ($description === null || !$description->standing->mayStartAPayment()) {
            throw new DomainException('no_payment_can_be_started_with_this_gateway');
        }

        return $description;
    }
}
