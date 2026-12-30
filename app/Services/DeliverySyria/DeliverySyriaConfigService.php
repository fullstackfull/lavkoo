<?php

namespace App\Services\DeliverySyria;

use App\Contracts\Repositories\BusinessSettingRepositoryInterface;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Reads and writes the single `delivery_syria` business setting that holds the optional courier
 * integration's configuration.
 *
 * Storage follows the codebase convention for admin-editable third-party credentials — a JSON blob in
 * business_settings, read through getWebConfig() and written through the BusinessSetting repository so
 * the config cache is cleared. It deviates from convention in one deliberate way: the two secrets
 * (the outbound Secret and the inbound webhook token) are encrypted at rest with the app key rather
 * than stored in clear, because the courier's own documentation requires the Secret never be exposed.
 * Decryption is transparent to callers; a value that fails to decrypt is treated as empty rather than
 * throwing, so a malformed row can never take the panel down.
 */
class DeliverySyriaConfigService
{
    public const SETTING_KEY = 'delivery_syria';

    public const DEFAULT_BASE_URL = 'https://deliverysyria.com';

    /** Where its own page of the panel stands. */
    public const PAGE = 'admin/third-party/delivery-syria';

    /** The one country it delivers in. */
    private const COUNTRY = 'SY';

    /**
     * X-Platform value a shop goes on sending that switched the courier on before the panel asked for a name (note the spelling — it differs from the inbound one).
     * It is the name of one shop at the courier, so it is offered to no other.
     */
    private const PLATFORM_OF_A_SHOP_THAT_NAMED_NONE = 'pharmacyesyria';

    /** X-Platform value the courier sends us on the inbound status webhook. */
    public const INBOUND_PLATFORM = 'deliverysyria';

    /** Keys whose values are secrets and are encrypted at rest. */
    private const SECRET_KEYS = ['secret_token', 'webhook_token'];

    public function __construct(
        private readonly BusinessSettingRepositoryInterface $businessSettingRepo,
    ) {
    }

    /** The raw stored config as an associative array (secrets still encrypted), or [] when unset. */
    public function raw(): array
    {
        $config = getWebConfig(name: self::SETTING_KEY);

        return is_array($config) ? $config : [];
    }

    /** Whether the panel leads to this courier: in the shop of the country it delivers in, in one that sells in several, and wherever something about it is stored. */
    public function isOfferedToThisShop(): bool
    {
        $storefronts = StorefrontResolver::fromConfig();

        return $storefronts->isEnabled() || $storefronts->defaultCountry() === self::COUNTRY || $this->raw() !== [];
    }

    public function isEnabled(): bool
    {
        return (int) ($this->raw()['status'] ?? 0) === 1;
    }

    /** The outbound Secret (Bearer) in clear, or '' when unset/undecryptable. */
    public function secretToken(): string
    {
        return $this->decrypt($this->raw()['secret_token'] ?? null);
    }

    /** The inbound webhook Bearer token in clear, or '' when unset/undecryptable. */
    public function webhookToken(): string
    {
        return $this->decrypt($this->raw()['webhook_token'] ?? null);
    }

    public function baseUrl(): string
    {
        $url = trim((string) ($this->raw()['base_url'] ?? ''));

        return $url !== '' ? rtrim($url, '/') : self::DEFAULT_BASE_URL;
    }

    /** The X-Platform value of outbound calls: the name the courier knows this shop by. */
    public function platform(): string
    {
        return $this->platformSaved() ?: self::PLATFORM_OF_A_SHOP_THAT_NAMED_NONE;
    }

    /** The name as the panel shows it: the one that was saved, or the one the parcels go out under while the courier is on. Empty where somebody still has to write it. */
    public function platformForThePanel(): string
    {
        return $this->isEnabled() ? $this->platform() : $this->platformSaved();
    }

    private function platformSaved(): string
    {
        return trim($this->get('platform'));
    }

    /** A default operational field (hub_id, delivery_type_id, packaging_id, pickup_*) as a string. */
    public function get(string $key, string $default = ''): string
    {
        $value = $this->raw()[$key] ?? null;

        return $value === null ? $default : (string) $value;
    }

    /** Whether a parcel leaves while its transfer is not confirmed yet, with nothing to collect at the door. It waits unless the shop said so. */
    public function sendsBeforeThePaymentIsConfirmed(): bool
    {
        return (int) $this->get('send_before_payment_is_confirmed', '0') === 1;
    }

    /** Enabled and has an outbound Secret — the two conditions for any outbound call to be attempted. */
    public function isReadyForOutbound(): bool
    {
        return $this->isEnabled() && $this->secretToken() !== '';
    }

    /** Enabled and has an inbound webhook token — the condition for accepting a status webhook. */
    public function isReadyForInbound(): bool
    {
        return $this->isEnabled() && $this->webhookToken() !== '';
    }

    /**
     * Persist a config update. Secret fields are encrypted here; a blank secret in the input means
     * "keep the existing one" (the panel never round-trips the stored secret back to the browser), so a
     * blank submit does not wipe a configured token. Non-secret fields overwrite.
     */
    public function save(array $input): void
    {
        $existing = $this->raw();
        $merged = $existing;

        foreach ($input as $key => $value) {
            if (in_array($key, self::SECRET_KEYS, true)) {
                if ($value === null || $value === '') {
                    continue;   // keep existing encrypted secret
                }
                $merged[$key] = Crypt::encryptString((string) $value);
            } else {
                $merged[$key] = $value;
            }
        }

        $this->businessSettingRepo->updateOrInsert(type: self::SETTING_KEY, value: json_encode($merged));
    }

    private function decrypt(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return '';
        }
    }
}
