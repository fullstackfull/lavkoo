<?php

namespace App\Services\SalesChannels;

use App\Enums\SalesChannels\AccountEnvironment;
use App\Enums\SalesChannels\ConnectionStatus;
use App\Enums\SalesChannels\ExecutionPolicy;
use App\Enums\SalesChannels\IntegrationCapability;
use App\Enums\SalesChannels\SalesChannel;
use App\Models\SalesChannelAccount;
use App\Models\SalesChannelSyncState;
use App\Services\AuditLogger;
use App\Services\SalesChannels\Amazon\AmazonMarketplaceChoice;
use App\Services\SalesChannels\Data\ConnectionTestResult;
use App\Services\SalesChannels\Exceptions\ChannelUnavailableException;
use App\Services\SalesChannels\Inventory\InventoryLocationService;
use App\Services\SalesChannels\Support\ChannelAccountCountry;
use App\Services\SalesChannels\Support\ChannelAccountEntity;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\SalesChannels\Support\ChannelOperations;
use App\Services\SalesChannels\Support\ChannelSettings;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Creates channel accounts and moves them, one deliberate step at a time, from "disabled" to a working integration.
 *
 * A new account does nothing: it is disabled, has no capability, may not write, and is in dry run. Each step is separate and logged:
 *   1. enable the account;
 *   2. switch on capabilities in order (connection test, read-only sync, then product sync / order import / financial reconciliation...);
 *      a capability needs the ones before it, and is refused while the connection has not been proven;
 *   3. a capability that changes something at the channel (publishing stock, publishing prices, dispatching fulfilment) additionally needs
 *      a recorded APPROVAL by a person, with a reason, after a successful connection test;
 *   4. only then may writing be allowed on the account, and dry run turned off.
 * Switching a capability off switches off those that depend on it and withdraws their approvals.
 */
class ChannelAccountService
{
    /** How recent the successful connection test must be for a write capability to be approved. */
    public const CONNECTION_FRESH_DAYS = 30;

    /** Approvals a person can record besides the write capabilities themselves. */
    public const EXTRA_SCOPES = [ChannelOperations::SCOPE_PRODUCT_WRITES, ChannelOperations::SCOPE_WEBHOOK_MANAGEMENT, ChannelOperations::SCOPE_NOTIFICATION_MANAGEMENT, ChannelOperations::SCOPE_BUYER_DATA_TRANSFER, ChannelOperations::SCOPE_RETURN_DECISIONS, ChannelOperations::SCOPE_ACCOUNTING_POSTING, ChannelOperations::SCOPE_ODOO_BUSINESS];

    /** The capability each of those approvals belongs to: switching the capability off withdraws the approval with it. */
    private const SCOPE_CAPABILITY = [
        ChannelOperations::SCOPE_PRODUCT_WRITES => IntegrationCapability::ProductSync,
        ChannelOperations::SCOPE_WEBHOOK_MANAGEMENT => IntegrationCapability::OrderImport,
        ChannelOperations::SCOPE_NOTIFICATION_MANAGEMENT => IntegrationCapability::OrderImport,
        ChannelOperations::SCOPE_BUYER_DATA_TRANSFER => IntegrationCapability::FulfillmentDispatch,
        // Deciding a return belongs to importing orders: the claim is about an order we imported, and an account that does not
        // import them has no return to decide. Switching that capability off withdraws this approval with it.
        ChannelOperations::SCOPE_RETURN_DECISIONS => IntegrationCapability::OrderImport,
        // Posting belongs to reconciliation: an account that does not reconcile its finances has no business writing entries.
        ChannelOperations::SCOPE_ACCOUNTING_POSTING => IntegrationCapability::FinancialReconciliation,
        ChannelOperations::SCOPE_ODOO_BUSINESS => IntegrationCapability::FinancialReconciliation,
    ];

    /** Whether the account table carries the market and the company yet; asked of the schema once and then remembered. */
    private ?bool $tracksWhoSellsWhere = null;

    public function __construct(
        private readonly ChannelCredentialStore $credentials,
        private readonly AuditLogger $audit,
        private readonly InventoryLocationService $locations,
        private readonly ChannelAccountCountry $market,
        private readonly ChannelAccountEntity $entity,
        private readonly AmazonMarketplaceChoice $marketplaces,
    ) {
    }

    /**
     * @param array<string, mixed> $data channel, name, [environment, market, external_account_id, currency, execution_policy, seller_id, legal_entity_id, settings]
     * @param array<string, string|null> $secrets
     */
    public function create(array $data, array $secrets, ?int $adminId): SalesChannelAccount
    {
        $channel = SalesChannel::tryFrom((string) ($data['channel'] ?? ''));
        if ($channel === null || !$channel->isExternal()) {
            throw new InvalidArgumentException('Choose Amazon or Trendyol.');
        }
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('The account needs a name.');
        }
        $environment = AccountEnvironment::tryFrom((string) ($data['environment'] ?? 'production')) ?? throw new InvalidArgumentException('The environment is production or sandbox.');
        $settings = ChannelSettings::validate($channel->value, (array) ($data['settings'] ?? []));
        $this->refuseSeveralCountries($this->marketplaceIdsFor($channel->value, $settings));

        $whoSellsWhere = $this->whoSellsWhere(
            account: new SalesChannelAccount(['channel' => $channel->value, 'settings' => $settings]),
            entityId: $data['legal_entity_id'] ?? null,
            chosenByTheCaller: true,
        );

        $account = DB::transaction(function () use ($channel, $name, $environment, $data, $settings, $whoSellsWhere, $adminId): SalesChannelAccount {
            return SalesChannelAccount::create($whoSellsWhere + [
                'channel' => $channel->value,
                'name' => mb_substr($name, 0, 120),
                'seller_id' => (int) ($data['seller_id'] ?? 0),
                'environment' => $environment->value,
                'market' => ($data['market'] ?? null) ?: $this->marketFor($channel->value, $settings),
                'external_account_id' => ($data['external_account_id'] ?? null) ?: null,
                'marketplace_ids' => $this->marketplaceIdsFor($channel->value, $settings),
                'currency' => ($data['currency'] ?? null) ? strtoupper((string) $data['currency']) : null,
                'enabled' => false,
                'write_enabled' => false,
                'dry_run' => true,
                'capabilities' => [],
                'capability_approvals' => [],
                'execution_policy' => ExecutionPolicy::tryFrom((string) ($data['execution_policy'] ?? ''))?->value ?? ExecutionPolicy::ManualReview->value,
                'settings' => $settings,
                'connection_status' => ConnectionStatus::Untested->value,
                'created_by' => $adminId,
            ]);
        });

        $changed = $this->credentials->save($account, $secrets);
        if ($channel === SalesChannel::Amazon) {
            $this->locations->ensureFbaLocation($account);
        }
        $this->audit->record(action: 'sales_channel.account_created', subject: $account, context: ['channel' => $channel->value, 'secrets_set' => $changed, 'by' => $adminId]);

        return $account;
    }

    /**
     * The accounts a person's form asks for: one, or one for each country when an Amazon seller names marketplaces of several (h:484). An account then
     * holds one country's marketplaces, one currency and one company, so a price, a quantity and a shipment have one place to go.
     *
     * All of them or none. The currency typed on the form is one country's, so each takes its own country's.
     *
     * @param array<string, mixed> $data as for {@see create()}
     * @param array<string, string|null> $secrets
     * @return non-empty-list<SalesChannelAccount>
     */
    public function createForEachCountry(array $data, array $secrets, ?int $adminId): array
    {
        $marketplaces = ($data['channel'] ?? null) === SalesChannel::Amazon->value ? array_values((array) ($data['settings']['marketplace_ids'] ?? [])) : [];
        $accounts = $this->marketplaces->accountsFor($marketplaces);
        if (count($accounts) === 1) {
            return [$this->create($data, $secrets, $adminId)];
        }

        $storefronts = StorefrontResolver::fromConfig();
        foreach ($accounts as $country => $ids) {
            if (!in_array($country, $storefronts->configuredCountries(), true)) {
                throw new InvalidArgumentException('This platform has no store for the marketplace ' . implode(', ', $ids) . ': give it an account of its own.');
            }
        }

        return DB::transaction(fn (): array => array_map(
            fn (string $country, array $ids): SalesChannelAccount => $this->create(
                array_replace($data, [
                    'name' => mb_substr(trim((string) ($data['name'] ?? '')), 0, 110) . ' (' . $country . ')',
                    'currency' => $storefronts->currencyOf($country),
                    'settings' => array_replace((array) $data['settings'], ['marketplace_ids' => $ids]),
                ]),
                $secrets,
                $adminId,
            ),
            array_keys($accounts),
            $accounts,
        ));
    }

    /**
     * @param array<string, mixed> $data name, environment, market, external_account_id, currency, execution_policy, settings
     * @param array<string, string|null> $secrets
     * @param list<string> $clearSecrets
     */
    public function update(SalesChannelAccount $account, array $data, array $secrets, array $clearSecrets, ?int $adminId): SalesChannelAccount
    {
        $before = $account->only(['name', 'environment', 'market', 'storefront_country', 'legal_entity_id', 'external_account_id', 'currency', 'execution_policy', 'settings']);
        $identityBefore = $this->identityOf($account);
        // The secrets first: a write that is refused (stored credentials nobody can read) must not have changed the rest of the account either.
        $changed = $secrets !== [] || $clearSecrets !== [] ? $this->credentials->save($account, $secrets, $clearSecrets) : [];
        $account->fill(array_filter([
            'name' => isset($data['name']) ? mb_substr(trim((string) $data['name']), 0, 120) : null,
            'environment' => isset($data['environment']) ? (AccountEnvironment::tryFrom((string) $data['environment'])?->value ?? throw new InvalidArgumentException('The environment is production or sandbox.')) : null,
            'market' => $data['market'] ?? null,
            'external_account_id' => $data['external_account_id'] ?? null,
            'currency' => isset($data['currency']) && $data['currency'] !== '' ? strtoupper((string) $data['currency']) : null,
            'execution_policy' => isset($data['execution_policy']) ? (ExecutionPolicy::tryFrom((string) $data['execution_policy'])?->value ?? throw new InvalidArgumentException('Unknown execution policy.')) : null,
        ], static fn ($value): bool => $value !== null));
        if (isset($data['settings'])) {
            $account->settings = ChannelSettings::validate($account->channel, array_replace($account->settings ?? [], (array) $data['settings']));
            // The connectors read these two columns, not the settings: they follow the settings, whatever the form sent.
            $marketplacesBefore = (array) $account->marketplace_ids;
            $account->marketplace_ids = $this->marketplaceIdsFor($account->channel, $account->settings);
            // Only a list that CHANGES is judged: an account that already spans two countries is still saved for everything else.
            if (array_diff($account->marketplace_ids, $marketplacesBefore) !== []) {
                $this->refuseSeveralCountries($account->marketplace_ids);
            }
            if (!isset($data['market'])) {
                $account->market = $this->marketFor($account->channel, $account->settings) ?? $account->market;
            }
        }
        // The market column and the company follow the settings as they now stand, so a declaration changed in this same save is what they
        // describe -- and the company is re-read even when the settings were not sent, because an account moved to another market may no
        // longer sell for the company it named.
        $chosen = array_key_exists('legal_entity_id', $data);
        $account->fill($this->whoSellsWhere(
            account: $account,
            entityId: $chosen ? $data['legal_entity_id'] : $account->legal_entity_id,
            chosenByTheCaller: $chosen,
        ));
        $account->updated_by = $adminId;
        $account->save();

        if ($changed !== []) {
            // New credentials have not been proven: the account must be tested again before anything leans on the old result.
            $this->forgetConnection($account);
        }
        if ($this->identityOf($account) !== $identityBefore) {
            $this->resetForNewIdentity($account, $adminId);
        }
        $this->audit->record(action: 'sales_channel.account_updated', subject: $account, before: $before, after: $account->only(array_keys($before)), context: ['secrets_changed' => $changed, 'by' => $adminId]);

        return $account;
    }

    /** @param list<string> $marketplaceIds */
    private function refuseSeveralCountries(array $marketplaceIds): void
    {
        if (count($this->marketplaces->accountsFor($marketplaceIds)) > 1) {
            throw new InvalidArgumentException(AmazonMarketplaceChoice::ONE_COUNTRY_IN_AN_ACCOUNT);
        }
    }

    /**
     * The two columns that say who sells where: the market this account sells in, and the company it sells for (H2-06).
     *
     * `storefront_country` follows the settings, the way `market` and `marketplace_ids` already do, and is `''` when this platform cannot
     * tell which market the account sells in. The company is the registered company of that market and no other
     * ({@see ChannelAccountEntity}): a caller who CHOSE one is refused if it is not, and a save that chose none keeps what is stored only
     * while it still fits -- so an account moved to another market loses the company it can no longer sell for instead of keeping it in
     * silence. Both are part of the account's identity, so either changing withdraws its connection result, its approvals and its write
     * permission.
     *
     * Empty until the migration has run, so an installation without the columns is written exactly as it was.
     *
     * @return array<string, int|string|null>
     */
    private function whoSellsWhere(SalesChannelAccount $account, mixed $entityId, bool $chosenByTheCaller): array
    {
        if (!$this->tracksWhoSellsWhere()) {
            return [];
        }

        return [
            'storefront_country' => $this->market->columnValueFor($account),
            'legal_entity_id' => $chosenByTheCaller ? $this->entity->chosenFor($account, $entityId) : $this->entity->keptFor($account, $entityId),
        ];
    }

    /** Whether the account table carries the market and the company yet, asked of the schema once per process. */
    private function tracksWhoSellsWhere(): bool
    {
        return $this->tracksWhoSellsWhere ??= Schema::hasColumn('sales_channel_accounts', 'storefront_country');
    }

    /**
     * Which seller, where. Anything that approved or proved something about this account was approved or proved for THIS identity.
     *
     * The DECLARED storefront country is part of it (H2-06). `market` is not a substitute: it is derived per channel from a vendor setting
     * -- the Trendyol storefront code, the Amazon region, and nothing at all for noon -- so moving an account from the Saudi storefront to
     * the Emirati one by changing its declaration left `market` untouched and the connection result, the approvals and the write permission
     * standing, describing an account that now sells somewhere else. An account that declares nothing reads as `''` here, before and after,
     * which is every account while storefronts are off: nothing is withdrawn that is not withdrawn today.
     *
     * `AccountForm::IDENTITY_SETTINGS` names the same thing for the screen, and must keep doing so: the update action compares that list
     * before and after to tell the operator what was withdrawn, so a thing withdrawn here and missing there is a silent withdrawal.
     *
     * @return array<string, mixed>
     */
    private function identityOf(SalesChannelAccount $account): array
    {
        $marketplaces = array_map('strval', (array) ($account->marketplace_ids ?? []));
        sort($marketplaces);

        return [
            'seller' => (string) $account->external_account_id,
            'environment' => (string) $account->environment,
            'market' => (string) $account->market,
            'storefront' => strtoupper(trim((string) $account->setting(ChannelSettings::MARKET, ''))),
            // The COMPANY the account sells for (H2-06): its orders, its settled fees and its statements are that company's books, so
            // changing it withdraws everything that was proved or approved for the previous one. Empty before the migration and for every
            // account that names none, which is every account while legal entities are off.
            'entity' => (string) $account->legal_entity_id,
            'marketplaces' => $marketplaces,
        ];
    }

    /**
     * The account now points at a different seller, environment or market. The last test, every approval and the write permission described the old one, so they are
     * withdrawn: only the connection test stays switched on, writes are forbidden, dry run is back on, and each step has to be earned again for the new identity.
     */
    private function resetForNewIdentity(SalesChannelAccount $account, ?int $adminId): void
    {
        $this->forgetConnection($account);
        $this->forgetSyncProgress($account);
        $account->forceFill([
            'capabilities' => array_values(array_intersect($this->held($account), [IntegrationCapability::ConnectionTest->value])),
            'capability_approvals' => [],
            'write_enabled' => false,
            'dry_run' => true,
        ])->save();
        $this->audit->record(action: 'sales_channel.identity_changed', subject: $account, context: ['by' => $adminId, 'withdrawn' => 'connection result, approvals, write permission and every step above the connection test']);
    }

    /** What was read from the old seller or storefront (the point it was read up to, a paused page, a back-off) means nothing for the new one, which starts from its own backfill. */
    private function forgetSyncProgress(SalesChannelAccount $account): void
    {
        SalesChannelSyncState::where('account_id', $account->id)->update([
            'cursor' => null, 'watermark' => null, 'backfill' => null, 'stats' => null, 'last_attempt_at' => null, 'last_success_at' => null, 'last_failure_at' => null,
            'last_error' => null, 'consecutive_failures' => 0, 'backoff_until' => null,
        ]);
    }

    private function forgetConnection(SalesChannelAccount $account): void
    {
        $account->forceFill(['connection_status' => ConnectionStatus::Untested->value, 'connection_checked_at' => null, 'connection_message' => null, 'granted_permissions' => [], 'missing_permissions' => []])->save();
    }

    /**
     * @param array<string, mixed> $settings
     * @return list<string>
     */
    private function marketplaceIdsFor(string $channel, array $settings): array
    {
        if ($channel === SalesChannel::Amazon->value) {
            return array_values((array) ($settings['marketplace_ids'] ?? []));
        }

        return ($settings['storefront_code'] ?? '') === '' ? [] : [(string) $settings['storefront_code']];
    }

    /** @param array<string, mixed> $settings */
    private function marketFor(string $channel, array $settings): ?string
    {
        $market = $channel === SalesChannel::Amazon->value ? ($settings['region'] ?? null) : ($settings['storefront_code'] ?? null);

        return $market === '' ? null : $market;
    }

    public function setEnabled(SalesChannelAccount $account, bool $enabled, ?int $adminId): SalesChannelAccount
    {
        $account->forceFill(['enabled' => $enabled, 'updated_by' => $adminId])->save();
        $this->audit->record(action: $enabled ? 'sales_channel.account_enabled' : 'sales_channel.account_disabled', subject: $account, context: ['by' => $adminId]);

        return $account;
    }

    /**
     * @throws ChannelUnavailableException when a prerequisite is missing; the reason says which
     */
    public function enableCapability(SalesChannelAccount $account, IntegrationCapability $capability, ?int $adminId, ?string $approvalReason = null): SalesChannelAccount
    {
        $held = $this->held($account);
        foreach ($capability->requires() as $prerequisite) {
            if (!in_array($prerequisite->value, $held, true)) {
                throw new ChannelUnavailableException(ChannelUnavailableException::CAPABILITY_OFF, "Switch on '{$prerequisite->value}' first.");
            }
        }
        if ($capability !== IntegrationCapability::ConnectionTest && !$account->connectionStatus()->isUsable()) {
            throw new ChannelUnavailableException(ChannelUnavailableException::AUTH_NEEDED, 'Run a successful connection test first.');
        }

        $approvals = (array) ($account->capability_approvals ?? []);
        if ($capability->needsApproval()) {
            if (trim((string) $approvalReason) === '') {
                throw new ChannelUnavailableException(ChannelUnavailableException::NOT_APPROVED, "'{$capability->value}' changes things at the channel: a person must approve it, with a reason.");
            }
            if ($account->connection_checked_at === null || $account->connection_checked_at->lt(now()->subDays(self::CONNECTION_FRESH_DAYS))) {
                throw new ChannelUnavailableException(ChannelUnavailableException::AUTH_NEEDED, 'The last successful connection test is too old: test the connection again before approving a write.');
            }
            if ($account->missing_permissions !== null && $account->missing_permissions !== []) {
                throw new ChannelUnavailableException(ChannelUnavailableException::AUTH_NEEDED, 'The account is missing permissions at the channel: ' . implode(', ', $account->missing_permissions) . '.');
            }
            $approvals[$capability->value] = ['by' => $adminId, 'at' => now()->toIso8601String(), 'reason' => mb_substr(trim((string) $approvalReason), 0, 500)];
        }

        $held[] = $capability->value;
        $account->forceFill(['capabilities' => array_values(array_unique($held)), 'capability_approvals' => $approvals, 'updated_by' => $adminId])->save();
        $this->audit->record(action: 'sales_channel.capability_enabled', subject: $account, context: ['capability' => $capability->value, 'by' => $adminId, 'reason' => $approvalReason]);

        return $account;
    }

    /** Switches a capability off, and with it every capability that depends on it, withdrawing their approvals. */
    public function disableCapability(SalesChannelAccount $account, IntegrationCapability $capability, ?int $adminId): SalesChannelAccount
    {
        $off = [$capability->value];
        do {
            $grew = false;
            foreach (IntegrationCapability::cases() as $candidate) {
                if (!in_array($candidate->value, $off, true) && array_intersect(array_map(static fn (IntegrationCapability $item): string => $item->value, $candidate->requires()), $off) !== []) {
                    $off[] = $candidate->value;
                    $grew = true;
                }
            }
        } while ($grew);

        $approvals = (array) ($account->capability_approvals ?? []);
        foreach ($off as $value) {
            unset($approvals[$value]);
        }
        foreach (self::SCOPE_CAPABILITY as $scope => $owner) {
            if (in_array($owner->value, $off, true)) {
                unset($approvals[$scope]);
            }
        }
        $account->forceFill([
            'capabilities' => array_values(array_diff($this->held($account), $off)),
            'capability_approvals' => $approvals,
            'updated_by' => $adminId,
        ])->save();
        $this->audit->record(action: 'sales_channel.capability_disabled', subject: $account, context: ['capabilities' => $off, 'by' => $adminId]);

        return $account;
    }

    /** Records a person's approval of a kind of write that is not itself a capability (pushing product content, managing webhooks). */
    public function approveScope(SalesChannelAccount $account, string $scope, int $adminId, string $reason): SalesChannelAccount
    {
        if (!in_array($scope, self::EXTRA_SCOPES, true)) {
            throw new InvalidArgumentException("'{$scope}' is not a kind of write that is approved on its own.");
        }
        if (trim($reason) === '') {
            throw new InvalidArgumentException('An approval needs a reason: it is kept in the audit trail.');
        }
        if (!$account->connectionStatus()->isUsable()) {
            throw new ChannelUnavailableException(ChannelUnavailableException::AUTH_NEEDED, 'Run a successful connection test first.');
        }
        $approvals = (array) ($account->capability_approvals ?? []);
        $approvals[$scope] = ['by' => $adminId, 'at' => now()->toIso8601String(), 'reason' => mb_substr(trim($reason), 0, 500)] + self::approvalDetails($scope);
        $account->forceFill(['capability_approvals' => $approvals])->save();
        $this->audit->record(action: 'sales_channel.scope_approved', subject: $account, context: ['scope' => $scope, 'by' => $adminId, 'reason' => $reason]);

        return $account;
    }

    /** What an approval of this kind covers, kept with it so that the record says what was agreed even after the settings it was given under change. */
    private static function approvalDetails(string $scope): array
    {
        if ($scope !== ChannelOperations::SCOPE_BUYER_DATA_TRANSFER) {
            return [];
        }

        return ['details' => [
            'data' => ['name', 'mobile', 'street', 'city'], 'providers' => ['torod_point', 'm5azn'],
            'retain_after_accept_hours' => (int) config('sales_channels.dispatch.retain_after_accept_hours', 24), 'rehearsal_hours' => (int) config('sales_channels.dispatch.rehearsal_buyer_data_hours', 72),
        ]];
    }

    public function revokeScope(SalesChannelAccount $account, string $scope, ?int $adminId): SalesChannelAccount
    {
        $approvals = (array) ($account->capability_approvals ?? []);
        unset($approvals[$scope]);
        $account->forceFill(['capability_approvals' => $approvals])->save();
        $this->audit->record(action: 'sales_channel.scope_revoked', subject: $account, context: ['scope' => $scope, 'by' => $adminId]);

        return $account;
    }

    /** Allows (or forbids) this account to change things at the channel at all. Allowing needs a proven connection. */
    public function setWriteEnabled(SalesChannelAccount $account, bool $allowed, ?int $adminId): SalesChannelAccount
    {
        if ($allowed && !$account->connectionStatus()->isUsable()) {
            throw new ChannelUnavailableException(ChannelUnavailableException::AUTH_NEEDED, 'Run a successful connection test first.');
        }
        $account->forceFill(['write_enabled' => $allowed, 'updated_by' => $adminId])->save();
        $this->audit->record(action: $allowed ? 'sales_channel.writes_allowed' : 'sales_channel.writes_forbidden', subject: $account, context: ['by' => $adminId]);

        return $account;
    }

    /** Dry run: a write is logged as the request it would be and never sent. Turning it OFF is the last step before real writes. */
    public function setDryRun(SalesChannelAccount $account, bool $dryRun, ?int $adminId): SalesChannelAccount
    {
        $account->forceFill(['dry_run' => $dryRun, 'updated_by' => $adminId])->save();
        $this->audit->record(action: $dryRun ? 'sales_channel.dry_run_on' : 'sales_channel.dry_run_off', subject: $account, context: ['by' => $adminId]);

        return $account;
    }

    public function recordConnection(SalesChannelAccount $account, ConnectionTestResult $result): SalesChannelAccount
    {
        $account->forceFill([
            'connection_status' => $result->status->value,
            'connection_checked_at' => now(),
            'connection_message' => mb_substr($result->message, 0, 500),
            'granted_permissions' => $result->granted,
            'missing_permissions' => $result->missing,
            'external_account_id' => $result->externalAccountId ?? $account->external_account_id,
            'last_error' => $result->ok() ? null : mb_substr($result->message, 0, 500),
        ])->save();
        $this->audit->record(action: 'sales_channel.connection_tested', subject: $account, context: ['status' => $result->status->value, 'missing' => $result->missing]);

        return $account;
    }

    /** The account's credentials were refused mid-work (a token expired, a seller withdrew authorisation). Everything waits for a fresh authorisation. */
    public function markAuthorisationLost(SalesChannelAccount $account, string $message, ConnectionStatus $status = ConnectionStatus::AuthExpired): void
    {
        $account->forceFill(['connection_status' => $status->value, 'connection_message' => mb_substr($message, 0, 500), 'last_error' => mb_substr($message, 0, 500)])->save();
        $this->audit->record(action: 'sales_channel.authorisation_lost', subject: $account, context: ['status' => $status->value]);
    }

    /** @return list<string> */
    private function held(SalesChannelAccount $account): array
    {
        return array_values(array_map('strval', (array) ($account->capabilities ?? [])));
    }
}
