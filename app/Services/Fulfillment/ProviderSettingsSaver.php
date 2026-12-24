<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\ProviderCode;
use App\Models\IntegrationSetting;
use App\Services\Fulfillment\Readiness\GoLiveAdmission;
use App\Services\Fulfillment\Readiness\GoLiveItem;
use App\Services\Fulfillment\Readiness\GoLiveOverride;
use App\Services\Fulfillment\Readiness\GoLiveReadiness;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use Illuminate\Support\Facades\DB;

/**
 * Saves what an administrator submitted on a provider's page, and decides whether it may make automatic sending live.
 *
 * Automatic sending becomes live when a save turns the provider on, sending on, dry run off and automatic sending on all at once. When a
 * save would do that, everything submitted is stored first with automatic sending held off, then the go-live checklist is judged on the
 * state that really exists (so a prerequisite the same request removes counts against it, and one it restores counts for it), and only
 * then is automatic sending switched on. All of it is one transaction under the provider's row lock: nobody else can change the settings
 * between the judgement and the switch.
 *
 * The save that OPENS a country's own account never sends anything: whatever was ticked, the account starts disabled and in dry run, holding
 * the keys that were typed for it and none of another account's. It is switched on by a second save, once a person has seen what was stored.
 */
class ProviderSettingsSaver
{
    /** The switches of an account that has just been opened, whatever was submitted for them. */
    private const NOTHING_IS_SENT = ['dispatch_enabled' => false, 'auto_dispatch' => false, 'dry_run' => true];

    public function __construct(
        private readonly ProviderConnectionManager $connections,
        private readonly GoLiveReadiness $readiness,
    ) {
    }

    /** The same, for the page of one account. */
    public function forAccount(ProviderAccount $account): self
    {
        return new self(connections: $this->connections->forAccount($account), readiness: $this->readiness->forAccount($account));
    }

    /**
     * @param array{enabled: bool, baseUrl: ?string, settings: array<string, mixed>, secrets: array<string, string>, clearSecrets: list<string>} $submitted
     */
    public function save(ProviderCode $provider, array $submitted, ?GoLiveOverride $override = null): GoLiveAdmission
    {
        return DB::transaction(function () use ($provider, $submitted, $override): GoLiveAdmission {
            IntegrationSetting::where('provider', $provider->value)->lockForUpdate()->get();
            $stored = $this->connections->config($provider);
            if (self::isYetToBeOpened($stored)) {
                $this->write($provider, ['enabled' => false] + $submitted, array_replace($submitted['settings'], self::NOTHING_IS_SENT));

                return new GoLiveAdmission();
            }

            $becomesLive = !ProviderConnectionManager::isLive($stored->enabled, $stored->settings())
                && ProviderConnectionManager::isLive($submitted['enabled'], array_replace($stored->settings(), $submitted['settings']));
            if (!$becomesLive) {
                $this->write($provider, $submitted, $submitted['settings']);

                return new GoLiveAdmission();
            }

            $this->write($provider, $submitted, array_replace($submitted['settings'], ['auto_dispatch' => false]));
            $unmet = $this->readiness->report($provider)->unmet();
            if ($unmet !== [] && $override === null) {
                return new GoLiveAdmission(blocked: $unmet);
            }

            $unmetKeys = array_map(static fn (GoLiveItem $item): string => $item->key, $unmet);
            $this->connections->save(
                provider: $provider,
                enabled: null,
                baseUrl: null,
                settings: ['auto_dispatch' => true, 'go_live_override' => $unmet === [] ? null : $override->record($unmetKeys)],
                auditContext: $unmet === [] ? [] : ['go_live_gate_overridden' => $unmetKeys, 'go_live_override_reason' => $override->reason],
            );

            return new GoLiveAdmission(overridden: $unmetKeys);
        });
    }

    /** Is this a country's own account nobody has saved yet? The platform-wide one is every installation's first and is set up as it always was. */
    public static function isYetToBeOpened(ProviderConfig $account): bool
    {
        return $account->accountId === null && !$account->account()->isPlatformWide();
    }

    /**
     * @param array{enabled: bool, baseUrl: ?string, settings: array<string, mixed>, secrets: array<string, string>, clearSecrets: list<string>} $submitted
     * @param array<string, mixed> $settings
     */
    private function write(ProviderCode $provider, array $submitted, array $settings): void
    {
        $this->connections->save($provider, $submitted['enabled'], $submitted['baseUrl'], $settings, $submitted['secrets'], $submitted['clearSecrets']);
    }
}
