<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\AdminRole;
use App\Models\Banner;
use App\Models\BusinessSetting;
use App\Models\Coupon;
use App\Models\DealOfTheDay;
use App\Models\FeatureDeal;
use App\Models\FlashDeal;
use App\Models\MostDemanded;
use App\Models\OfflinePaymentMethod;
use App\Models\Setting;
use App\Models\StockClearanceSetup;
use App\Models\WithdrawalMethod;
use App\Services\Monitoring\Support\Redactor;
use App\Services\Payments\GatewayAccountSecrets;
use App\Services\SalesChannels\Support\ChannelCredentialStore;
use App\Services\Settings\MaskedCredentials;
use Illuminate\Database\Eloquent\Model;

/**
 * Which records are worth an audit line, and what of them may be written down.
 *
 * The audit log already covered the marketplace, campaigns and the theme engine. It did not reach
 * the changes that decide what a customer pays, which gateway takes the money, who may sign in to
 * the panel, or what an integration is pointed at — the six areas named in the platform control
 * audit. Those are exactly the changes somebody eventually has to reconstruct, and until now they
 * left no actor, no timestamp and no previous value.
 *
 * Two rules shape what is recorded:
 *
 * Everything that changed, not a chosen list. A trail that records the columns somebody thought of
 * is a trail that misses the column added next year. The deny-list below is noise only — timestamps
 * and the values a redactor would blank anyway.
 *
 * And never the secret itself. Half of what settings rows hold is a gateway key, an SMTP password
 * or an API token. The audit log answers "who changed the payment credentials and when", which
 * needs no copy of them; storing one would turn the log into the softest place to steal them from.
 * Every value passes the monitoring redactor on the way in, JSON included, so a key nested inside a
 * settings blob is masked as surely as a column named `password`.
 *
 * ## The redactor's word list is not the whole of what this platform calls a credential
 *
 * The monitoring redactor matches WORDS -- `password`, `secret`, `token`, `api_key` -- and four of
 * the credential fields this application stores are named none of them: `lwa_client_id`, `key_id`,
 * `project_code` and `channel_identifier`. That is the same gap `SecretRedactor` was widened for
 * after the leak guard caught Amazon's `client_id` going into the call log in full while
 * `client_secret` beside it was masked. The trail was keeping them verbatim for exactly that
 * reason, so the platform's own two statements of what a credential IS are now read instead of
 * trusted to overlap with a word list:
 *
 *  - {@see ChannelCredentialStore::SECRET_KEYS} -- the typed channel and accounting credentials, as
 *    extra keys of the redactor, so a credential field added there is masked here without an edit.
 *  - {@see GatewayAccountSecrets::NAMES} -- "the credential names a gateway account may hold", every
 *    one of which that class encrypts at rest. `hmac` is the one this caught: a signing secret that
 *    the word list does not match (`hash` is a fragment and `hmac` does not contain it) and that
 *    the legacy rule did not match either. The one name of that list the platform deliberately
 *    SHOWS, `public_key`, is taken back out through {@see MaskedCredentials::NOT_CREDENTIALS}: it is
 *    published to the customer's browser by the gateway's own script and masking it in the trail
 *    would hide a change for no gain.
 *
 * A gateway's whole configuration arrives as ONE value -- `addon_settings.live_values`, an array the
 * model casts or the JSON text a mass update wrote -- and both shapes are already covered by the
 * redactor itself: it recurses into an array by key, and its free-text rules catch a name joined to
 * its value by a colon inside the JSON. A rule of this class's own over those two columns was
 * written and then DELETED, because arming it changed no test result: with the names above as extra
 * keys there was nothing left for it to catch. What is left is one widened redactor and no second
 * mechanism to keep in step with it.
 */
final class AuditTrail
{
    /**
     * How long a single recorded value may be.
     *
     * Settings rows hold whole theme palettes and banner arrays. The trail wants enough to see what
     * changed, not a second copy of the configuration table.
     */
    private const MAX_VALUE_LENGTH = 500;

    /** Attributes never worth a line: they change on every write and carry nothing a reader wants. */
    private const IGNORED = ['updated_at', 'created_at', 'remember_token', 'password', 'auth_token'];

    /**
     * The records that earn a line, and the name their action is filed under.
     *
     * The module is the part before the dot — the audit viewer builds its filter from it — so these
     * group as `promotion`, `payment`, `access` and `settings` beside the modules already there.
     *
     * @var array<class-string, array{module: string, subject: string}>
     */
    private const SUBJECTS = [
        Coupon::class              => ['module' => 'promotion', 'subject' => 'coupon'],
        FlashDeal::class           => ['module' => 'promotion', 'subject' => 'flash_deal'],
        DealOfTheDay::class        => ['module' => 'promotion', 'subject' => 'deal_of_the_day'],
        FeatureDeal::class         => ['module' => 'promotion', 'subject' => 'featured_deal'],
        Banner::class              => ['module' => 'promotion', 'subject' => 'banner'],
        MostDemanded::class        => ['module' => 'promotion', 'subject' => 'most_demanded'],
        StockClearanceSetup::class => ['module' => 'promotion', 'subject' => 'clearance_sale'],

        OfflinePaymentMethod::class => ['module' => 'payment', 'subject' => 'offline_method'],
        WithdrawalMethod::class     => ['module' => 'payment', 'subject' => 'withdrawal_method'],

        AdminRole::class => ['module' => 'access', 'subject' => 'role'],
        Admin::class     => ['module' => 'access', 'subject' => 'employee'],

        BusinessSetting::class => ['module' => 'settings', 'subject' => 'business'],
        Setting::class        => ['module' => 'settings', 'subject' => 'integration'],
    ];

    /**
     * The identifying column for rows whose id means nothing to a reader.
     *
     * "settings row 412 changed" is not an audit line anybody can act on; "mail_config changed" is.
     *
     * @var array<class-string, string>
     */
    private const NAMED_BY = [
        BusinessSetting::class => 'type',
        Setting::class         => 'key_name',
    ];

    /** The action name for an event on this model, or null if the model is not audited. */
    public static function action(Model|string $model, string $event): ?string
    {
        $entry = self::SUBJECTS[is_string($model) ? $model : get_class($model)] ?? null;

        return $entry ? $entry['module'] . '.' . $entry['subject'] . '_' . $event : null;
    }

    public static function isAudited(Model|string $model): bool
    {
        return isset(self::SUBJECTS[is_string($model) ? $model : get_class($model)]);
    }

    /**
     * Reduce a set of attributes to what the trail may keep: no noise, no secrets, nothing huge.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function summarise(array $attributes): array
    {
        $summary = [];

        foreach ($attributes as $key => $value) {
            if (in_array($key, self::IGNORED, true)) {
                continue;
            }

            $summary[$key] = $value;
        }

        return $summary === [] ? [] : self::shorten(self::redactor()->array($summary));
    }

    /**
     * What identifies this row to somebody reading the log a year from now.
     *
     * @return array<string, mixed>
     */
    public static function context(Model $model): array
    {
        $column = self::NAMED_BY[get_class($model)] ?? null;

        return $column && $model->{$column} !== null ? [$column => (string) $model->{$column}] : [];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function shorten(array $values): array
    {
        foreach ($values as $key => $value) {
            // A settings value is usually a JSON blob, and its secrets are nested inside it rather
            // than named by the column. Decoding it is the only way the redactor can see them.
            if (is_string($value) && str_starts_with(ltrim($value), '{')) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $value = json_encode(self::redactor()->array($decoded), JSON_UNESCAPED_UNICODE);
                }
            }

            if (is_array($value)) {
                $value = json_encode($value, JSON_UNESCAPED_UNICODE);
            }

            $value = is_scalar($value) || $value === null ? $value : (string) $value;

            if (is_string($value) && mb_strlen($value) > self::MAX_VALUE_LENGTH) {
                $value = mb_substr($value, 0, self::MAX_VALUE_LENGTH) . '…';
            }

            $values[$key] = $value;
        }

        return $values;
    }

    /**
     * The monitoring redactor, widened by every field name this application stores as a credential.
     *
     * `extraKeys` is the redactor's own extension point and it only ever ADDS, so monitoring keeps
     * the rules it has and the trail gets the platform's own list on top of them. Built per call
     * rather than held, because `monitoring.privacy.extra_redacted_keys` is configuration a test or
     * a host may change between two writes.
     */
    private static function redactor(): Redactor
    {
        return new Redactor(array_merge(
            (array) config('monitoring.privacy.extra_redacted_keys', []),
            self::storedCredentialNames(),
        ));
    }

    /**
     * Every field name this application declares a credential, once each, minus the ones it shows.
     *
     * Read from the application's own lists rather than copied into one here, so a credential field
     * added to a channel or to a gateway account is masked in the trail the moment it is declared --
     * the discipline `SecretRedactorCoversEveryStoredSecretTest` put on the call log's redactor.
     *
     * @return list<string>
     */
    private static function storedCredentialNames(): array
    {
        $names = [];
        foreach (ChannelCredentialStore::SECRET_KEYS as $keys) {
            foreach ($keys as $key) {
                $names[$key] = true;
            }
        }

        foreach ([...GatewayAccountSecrets::NAMES, GatewayAccountSecrets::WEBHOOK_SECRET] as $key) {
            $names[$key] = true;
        }

        foreach (MaskedCredentials::NOT_CREDENTIALS as $readable) {
            unset($names[$readable]);
        }

        return array_keys($names);
    }
}
