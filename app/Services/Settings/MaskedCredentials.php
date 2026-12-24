<?php

namespace App\Services\Settings;

/**
 * What the legacy third-party forms show where a credential is stored, and how a form that was shown a mask gives the credential back
 * unchanged (G-16).
 *
 * The payment-gateway and SMS screens render every value of `addon_settings.live_values` into an input, through
 * `showDemoModeInputValue()`, which blanks them in demo mode and hands back the real value everywhere else. So on a live installation the
 * API keys, secrets and auth tokens of every configured gateway are in the HTML of one panel page: in the page source, in a screenshot, in
 * whatever the browser caches, and readable by any employee whose role reaches the third-party module.
 *
 * This replaces the VALUE a credential field is shown with, and nothing else. The field, its label, its validation and the form around it
 * are untouched, and a value that is not a credential -- a gateway title, a sender id, a supported-country list, a status -- is shown as it
 * always was, because masking those would hide configuration an operator has to be able to read.
 *
 * ## The mask has to survive the save
 *
 * Both screens write the whole submitted set into `live_values` and `test_values`. A masked field posts the mask, so masking alone would
 * replace every credential with asterisks the first time anybody pressed Save on any other field. `restore()` is the other half: a value
 * that came back as the mask is put back from the row it was read from, so saving a form nobody edited changes nothing. A credential the
 * row does not hold is restored as empty rather than as the mask, because the mask is not a secret and must never become one.
 *
 * ## A nested value is masked like any other
 *
 * A stored set is not always flat: the 019 provider's access key and its expiry live together under `api`. Each value inside such a list is
 * shown in a field of its own, under the name that posts it back nested (`api[key]`), and masked and restored by its own name -- or because
 * it stands inside a list whose name is a credential's.
 *
 * ## What it says beyond the page
 *
 * {@see isCredential()} is the platform's one statement of which value of a gateway's or an SMS provider's set is a credential.
 * {@see StoredCredentials} encrypts exactly those at rest, and {@see \App\Services\AuditTrail} keeps exactly those out of the trail, whatever
 * the switch below says: a name added here is covered in all three places.
 *
 * `gcc.staff.credentials.masked` is the switch and it ships OFF: every value is shown exactly as it is shown today and `restore()` hands
 * the submitted set straight back, so not one key of it moves.
 */
final class MaskedCredentials
{
    /**
     * What a masked field shows and posts back.
     *
     * Plain ASCII asterisks, because the value travels through an HTML attribute, a form post and a JSON column, and a character that any
     * one of those re-encodes would stop matching itself and the credential would be overwritten with the mask.
     */
    public const MASK = '********';

    /**
     * The parts of a key name that make a value a credential.
     *
     * A list of names could not work: each gateway invents its own (`api_key`, `secret_key`, `auth_token`, `account_sid`, `hash_key`), and
     * a name this class had never seen would be rendered in full -- which is the defect. The rule is the other way round, so an unknown
     * gateway's secret is masked by default and only a name that is plainly not a secret is shown.
     */
    private const CREDENTIAL_NAME_PARTS = [
        'key', 'secret', 'token', 'password', 'passwd', 'auth', 'sid', 'signature', 'hash', 'credential', 'private', 'salt', 'pin',
        // `hmac` is the signing secret of Paymob and PayTabs and it is on no other fragment's path: `hash` is a fragment and `hmac` does
        // not contain it. {@see \App\Services\Payments\GatewayAccountSecrets::NAMES} calls it a credential and encrypts it at rest, so
        // the one screen that still renders the legacy blob was showing it in full while the key and the secret beside it were masked.
        'hmac',
        // Four more that a gateway's own form asks for and none of the words above is in: the code that activates an MTN Cash terminal, the
        // access code of HyperPay, Amazon and CCAvenue, and the pass phrase Amazon signs with, in both of its spellings.
        'activation_code', 'access_code', 'pass_phrase', 'passphrase',
    ];

    /** Names that are a credential only when they are the whole name: `mac`, WorldPay's signing secret, is also three letters of `pharmacy`. */
    private const CREDENTIAL_NAMES = ['mac'];

    /**
     * Names that contain one of the parts above and are NOT credentials, so that a form keeps showing what an operator has to read.
     *
     * Each is here because a screen shows it: the title of a gateway, the public half of a key pair, and the identifiers a support call
     * quotes. A public key is deliberately shown -- it is published to the customer's browser by the gateway's own script.
     */
    public const NOT_CREDENTIALS = ['public_key', 'publishable_key', 'key_name', 'gateway_title', 'authorized_url', 'auth_url'];

    public function isEnabled(): bool
    {
        return (bool) config('gcc.staff.credentials.masked', false);
    }

    /**
     * Whether a value stored under this key is a credential rather than configuration an operator reads.
     *
     * A field that posts a nested value (`api[key]`) is a credential when any name on its path is one.
     */
    public function isCredential(string $key): bool
    {
        foreach (preg_split('/[\[\]]+/', strtolower(trim($key)), flags: PREG_SPLIT_NO_EMPTY) as $name) {
            if ($this->isCredentialName(name: $name)) {
                return true;
            }
        }

        return false;
    }

    /** Whether there is a credential to hide at all: nothing, an empty text and a yes-or-no are not one. */
    public function isHeld(mixed $value): bool
    {
        return is_scalar($value) && !is_bool($value) && (string) $value !== '';
    }

    /**
     * The value a form shows for one stored key: the mask for a credential that is set, and the value itself for everything else.
     *
     * A credential that is not set yet shows nothing, exactly as it does today, so an empty field still means "no credential" and the
     * operator is not asked to guess whether the asterisks are a value.
     */
    public function shown(string $key, mixed $value): mixed
    {
        return $this->isEnabled() ? $this->masked(key: $key, value: $value) : $value;
    }

    /**
     * One stored value with every credential in it replaced, whatever the switch says: for a reader that must never keep one.
     */
    public function masked(string $key, mixed $value, string $mask = self::MASK, bool $insideACredential = false): mixed
    {
        $isCredential = $insideACredential || $this->isCredential(key: $key);

        if (!is_array($value)) {
            return $isCredential && $this->isHeld(value: $value) ? $mask : $value;
        }

        foreach ($value as $name => $nested) {
            $value[$name] = $this->masked(key: (string) $name, value: $nested, mask: $mask, insideACredential: $isCredential);
        }

        return $value;
    }

    /**
     * A stored set as the fields a form prints for it: the set itself while it is flat, and one field for each value of a nested list, under
     * the name that posts it back nested.
     *
     * @param array<array-key, mixed> $set
     * @return array<array-key, mixed>
     */
    public function fields(array $set, string $within = ''): array
    {
        $fields = [];

        foreach ($set as $name => $value) {
            $field = $within === '' ? $name : "{$within}[{$name}]";
            $fields += is_array($value) ? $this->fields(set: $value, within: (string) $field) : [$field => $value];
        }

        return $fields;
    }

    /**
     * The submitted set with every masked credential put back from the row it was read from.
     *
     * Returns the set it was given, key for key, while the switch is off -- the same array, not a rebuilt one -- so a form save is the save
     * it is today.
     *
     * @param array<string, mixed> $submitted the values the form posted
     * @param array<string, mixed>|null $stored `live_values` of the row being written, or null when there is no row yet
     * @return array<string, mixed>
     */
    public function restore(array $submitted, ?array $stored): array
    {
        return $this->isEnabled() ? $this->restored(submitted: $submitted, stored: $stored ?? []) : $submitted;
    }

    /**
     * @param array<array-key, mixed> $submitted
     * @param array<array-key, mixed> $stored
     * @return array<array-key, mixed>
     */
    private function restored(array $submitted, array $stored, bool $insideACredential = false): array
    {
        foreach ($submitted as $key => $value) {
            $kept = $stored[$key] ?? null;
            $isCredential = $insideACredential || $this->isCredential(key: (string) $key);

            if (is_array($value)) {
                $submitted[$key] = $this->restored(submitted: $value, stored: is_array($kept) ? $kept : [], insideACredential: $isCredential);
            } elseif ($value === self::MASK && $isCredential) {
                $submitted[$key] = $this->isHeld(value: $kept) ? $kept : '';
            }
        }

        return $submitted;
    }

    private function isCredentialName(string $name): bool
    {
        if (in_array($name, self::NOT_CREDENTIALS, true)) {
            return false;
        }

        if (in_array($name, self::CREDENTIAL_NAMES, true)) {
            return true;
        }

        foreach (self::CREDENTIAL_NAME_PARTS as $part) {
            if (str_contains($name, $part)) {
                return true;
            }
        }

        return false;
    }
}
