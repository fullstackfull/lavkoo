<?php

namespace App\Services\Settings;

use App\Casts\CredentialSet;
use App\Models\BusinessSetting;
use App\Services\MyFatoorah\GatewayConfigRepository;
use Illuminate\Container\Attributes\Scoped;
use Illuminate\Database\Eloquent\Casts\Json;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use JsonException;
use RuntimeException;

/**
 * The credentials inside one stored set of `addon_settings`: encrypted at rest, and readable by everything that reads the set (G-16).
 *
 * `live_values` and `test_values` hold a gateway's or an SMS provider's whole configuration as ONE value. {@see MaskedCredentials} keeps the
 * credentials of that value out of the page; this keeps them out of a dump of the table, a backup and a support export. It works value by
 * value inside the set: only a value whose NAME the masking service calls a credential becomes ciphertext, nested ones included (the 019
 * provider's key lives under `api`), and the mode, the title, the supported country and every other value an operator reads stay as they are.
 *
 * ## Why value by value and not an encrypted cast over the column
 *
 * The gateway controllers and both SMS senders decode the raw column themselves, and so do the readiness check and the Paymob inquiry. One
 * opaque value over the whole column would answer all of them with nothing, and would hide the mode and the title from a support query for no
 * gain. So the set stays JSON, and every raw reader takes its row through {@see row()}.
 *
 * ## Both forms are always read
 *
 * A set may hold a plain credential beside an encrypted one -- it does from the moment the switch is turned on until the last form is saved --
 * so reading never asks the switch: a value that carries the marker is opened, and any other value is handed over as it stands. A credential
 * that will not open (the application key was changed, the value was altered) is an EMPTY credential, reported once by gateway and field and
 * never by value. An empty key is what a gateway that was never configured has, and every reader already answers that; an exception would take
 * the checkout down instead.
 *
 * What is encrypted is the value together with the name of its field, so a ciphertext moved to another field is unreadable there. Without that,
 * an encrypted key pasted into a field the form shows would come back as itself.
 *
 * ## Writing asks the switch
 *
 * `gcc.staff.credentials.encrypted` ships OFF, and off, the text stored is byte for byte what it has always been. On, a save encrypts -- unless
 * {@see refusal()} says that this installation must not. An empty value stays empty, so "no credential" is still visible to the readiness
 * check, and a value that already carries the marker is left alone, so a caller may put a stored set back without opening it.
 *
 * The MyFatoorah row is never written here: {@see GatewayConfigRepository} encrypts it by its own rule and is its only writer.
 */
#[Scoped]
final class StoredCredentials
{
    public const SWITCH = 'gcc.staff.credentials.encrypted';

    /** The two columns of `addon_settings` a set is stored in. The model casts both with {@see CredentialSet}. */
    public const COLUMNS = ['live_values', 'test_values'];

    /** The rows of `business_settings` that hold a key somebody else gave the shop. Each is a set as JSON, or the key itself. */
    public const SETTINGS = [
        'mail_config', 'mail_config_sendgrid', 'push_notification_key', 'social_login', 'apple_login', 'recaptcha', 'map_api_key_server',
        'storage_connection_s3_credential',
    ];

    /** The setting `gcc:stored-keys` leaves behind, so that one step converts what is there and keeps what is saved after it. */
    public const TURNED_ON = 'stored_keys_are_encrypted';

    /** The name a value of its own is encrypted for: the key of the maps, the key of the text tools. */
    public const ALONE = 'value';

    /** What marks an encrypted value: plain letters, because it is looked for inside JSON text and must be spelled there as it is here. */
    private const MARKER = 'encrypted:v1:';

    /**
     * The fingerprint of the application key published in `.env.example` (DR-2).
     *
     * A fingerprint and not a comparison with the file, because a deployment package does not carry the file, and the server that has no copy
     * to compare with is the one this is for. `TheStoredGatewayCredentialsAreEncryptedAndMaskedTest` fails when the published key and this line
     * stop agreeing.
     */
    private const PUBLISHED_KEY_SHA256 = '3c31a00b8939d8414babfdd1189a5fd229c14cf0ef270ac1949ca56ae57a0fa6';

    /** @var array<string, true> the unreadable credentials already reported in this request or job */
    private array $reported = [];

    public function __construct(private readonly MaskedCredentials $names)
    {
    }

    /** Whether the operator asked for it. A save encrypts when they did and {@see refusal()} has nothing against it. */
    public function isWanted(): bool
    {
        return config(self::SWITCH, false) || $this->wasTurnedOn();
    }

    /** Asked only where a credential is saved, and answered from the table: another process may have turned it on a moment ago. */
    private function wasTurnedOn(): bool
    {
        return (bool) rescue(static fn (): bool => BusinessSetting::query()->where('type', self::TURNED_ON)->value('value') === '1', false, report: false);
    }

    /**
     * Why this installation must not encrypt, in one sentence for the operator, or null when it may.
     *
     * The published key is refused because it protects nothing -- everybody who has the repository has it -- and because replacing it later,
     * which is the right thing to do, would leave every credential encrypted with it unreadable. The add-on is refused because it reads the
     * two columns with code of its own: encrypted, its gateways would be configured with ciphertext.
     */
    public function refusal(): ?string
    {
        if (getCheckAddonPublishedStatus(moduleName: 'Gateways')) {
            return 'the Gateways add-on is published, and it reads these credentials with code of its own that knows only plain values';
        }

        return $this->refusalOfTheKey();
    }

    /** The one reason that holds for every stored key. The add-on reads only the two columns of the gateways. */
    public function refusalOfTheKey(): ?string
    {
        if (hash('sha256', (string) config('app.key')) === self::PUBLISHED_KEY_SHA256) {
            return 'APP_KEY is the example key published in .env.example, so what it encrypts is readable by anybody (docs/gcc/DEFERRED_RISKS.md, DR-2)';
        }

        return null;
    }

    /**
     * One set as the text its column holds. False when the set is no valid JSON, which is what the encoder itself answers.
     *
     * @param array<array-key, mixed> $set
     * @param string|null $stored what the column holds now, so that a credential nobody typed anew is not touched
     */
    public function encode(array $set, ?string $gateway = null, ?string $stored = null): string|false
    {
        $kept = $this->encrypts(gateway: $gateway ?? $this->gatewayOf(set: $set)) ? $this->encrypted(set: $set) : $set;

        return Json::encode($stored !== null && $this->holdsCiphertext(text: $stored) ? $this->withWhatNobodyTyped(before: $this->asStored(text: $stored), typed: $set, after: $kept) : $kept);
    }

    /** A set its caller has already turned into JSON text, as the column should hold it. Off, and with nothing encrypted there, the very text it was given. */
    public function encodeText(string $text, ?string $gateway = null, ?string $stored = null): string|false
    {
        $set = $this->isWanted() || ($stored !== null && $this->holdsCiphertext(text: $stored)) ? Json::decode($text) : null;

        return is_array($set) ? $this->encode(set: $set, gateway: $gateway, stored: $stored) : $text;
    }

    /** What a column's text holds, with every credential readable. */
    public function decode(?string $text, ?string $gateway = null): mixed
    {
        if ($text === null || $text === '') {
            return null;
        }

        $set = Json::decode($text);

        return is_array($set) && $this->holdsCiphertext(text: $text) ? $this->decrypted(set: $set, gateway: $gateway) : $set;
    }

    /**
     * The row a caller read past the model, with the credentials of its two columns readable and the columns still JSON text.
     *
     * The very row it was given when nothing in it is encrypted, so a reader that decodes the column itself is answered as it always was.
     */
    public function row(?object $row): ?object
    {
        $readable = $row;

        foreach (self::COLUMNS as $column) {
            $text = $row->{$column} ?? null;

            if (is_string($text) && $this->holdsCiphertext(text: $text)) {
                $readable = $readable === $row ? clone $row : $readable;
                $readable->{$column} = Json::encode($this->decode(text: $text, gateway: $row->key_name ?? null));
            }
        }

        return $readable;
    }

    /**
     * The set as it stands in the column, nothing opened: for a caller that changes a field which is no credential and puts the rest back.
     *
     * Opening a set only to store it again would replace a credential this installation cannot read at the moment -- a changed application key
     * that is about to be corrected -- with an empty one, for good.
     *
     * @return array<array-key, mixed>
     */
    public function asStored(?string $text): array
    {
        $set = $text === null ? null : Json::decode($text);
        // A set its writer encoded before handing it to the model is JSON inside JSON: the software update writes three empty gateways so.
        $set = is_string($set) ? Json::decode($set) : $set;

        return is_array($set) ? $set : [];
    }

    /**
     * @param array<array-key, mixed> $set
     * @return array<array-key, mixed>
     */
    public function encrypted(array $set): array
    {
        return $this->eachValue(set: $set, change: fn (mixed $value, string $field, bool $isCredential): mixed => $isCredential && $this->isPlain(value: $value)
            ? self::MARKER . Crypt::encryptString(json_encode([$field, $value], JSON_THROW_ON_ERROR))
            : $value);
    }

    /**
     * The set as its readers are given it: a credential that will not open is an empty one, and is reported.
     *
     * @param array<array-key, mixed> $set
     * @return array<array-key, mixed>
     */
    public function decrypted(array $set, ?string $gateway = null): array
    {
        return $this->eachValue(set: $this->inPlainText(set: $set), change: function (mixed $value, string $field) use ($set, $gateway): mixed {
            if (!$this->isEncrypted(value: $value)) {
                return $value;
            }

            $this->report(gateway: $gateway ?? $this->gatewayOf(set: $set), field: $field);

            return '';
        });
    }

    /**
     * The set with every credential that opens put back in plain text, and one that does not left as it stands: for a caller that stores the
     * answer again.
     *
     * @param array<array-key, mixed> $set
     * @return array<array-key, mixed>
     */
    public function inPlainText(array $set): array
    {
        return $this->eachValue(set: $set, change: fn (mixed $value, string $field): mixed => $this->isEncrypted(value: $value)
            ? $this->open(value: $value, field: $field) ?? $value
            : $value);
    }

    /**
     * What the credentials of a set are at rest, by field name and never by value: for the command that converts stored rows.
     *
     * @param array<array-key, mixed> $set
     * @return array{plain: list<string>, encrypted: list<string>, unreadable: list<string>}
     */
    public function stateOf(array $set): array
    {
        $state = ['plain' => [], 'encrypted' => [], 'unreadable' => []];

        $this->eachValue(set: $set, change: function (mixed $value, string $field, bool $isCredential) use (&$state): mixed {
            if ($this->isEncrypted(value: $value)) {
                $state[$this->open(value: $value, field: $field) === null ? 'unreadable' : 'encrypted'][] = $field;
            } elseif ($isCredential && $this->isPlain(value: $value)) {
                $state['plain'][] = $field;
            }

            return $value;
        });

        return $state;
    }

    /** A stored text with its keys readable: a set of `business_settings`, or one key alone. Without a marker, the very text it was given. */
    public function opened(string $text, ?string $named = null): string
    {
        if (!$this->holdsCiphertext(text: $text)) {
            return $text;
        }

        $set = json_decode($text, true);

        return is_array($set) ? (string) Json::encode($this->decrypted(set: $set, gateway: $named)) : (string) $this->decrypted(set: [self::ALONE => $text], gateway: $named)[self::ALONE];
    }

    /**
     * What a save leaves in the row. A key that did not change stays letter for letter as it lies there, in whichever form, and one that cannot be opened is not
     * replaced by the empty field the form showed for it: only the owner's own step, or a new key typed in, changes how a key is stored.
     */
    public function asSaved(?string $stored, ?string $asked, ?string $named = null): ?string
    {
        if ($asked === null) {
            return $this->asSaved(stored: $stored, asked: '', named: $named) ?: null;
        }

        $kept = $this->sealed(text: $asked, named: $named);
        if ($stored === null) {
            return $kept;
        }
        if (!$this->holdsCiphertext(text: $stored) && !$this->holdsCiphertext(text: $kept)) {
            return is_array(json_decode($stored, true)) && json_decode($stored, true) === json_decode($asked, true) ? $stored : $kept;
        }

        $kept = $this->withTheUnchangedAsTheyLie(stored: $stored, asked: $asked, kept: $kept);

        return $this->isTheSame(stored: $stored, asked: $kept) ? $stored : $kept;
    }

    private function withTheUnchangedAsTheyLie(string $stored, string $asked, string $kept): string
    {
        [$before, $typed, $after] = array_map(static fn (string $text): mixed => json_decode($text, true), [$stored, $asked, $kept]);

        return is_array($before) && is_array($typed) && is_array($after)
            ? (string) Json::encode($this->withWhatNobodyTyped(before: $before, typed: $typed, after: $after, inItsOwnForm: true))
            : $this->unchangedOrNew(before: $stored, typed: $asked, after: $kept, field: self::ALONE, inItsOwnForm: true);
    }

    /**
     * The set with every credential nobody typed anew as it lies in the row. A gateway's set follows the older switch where that one was turned on or off by
     * hand: its form saved once more is how such a shop converts it. The step of `gcc:stored-keys` converts, and no save does.
     *
     * @param array<array-key, mixed> $before
     * @param array<array-key, mixed> $typed
     * @param array<array-key, mixed> $after
     * @return array<array-key, mixed>
     */
    private function withWhatNobodyTyped(array $before, array $typed, array $after, bool $inItsOwnForm = false): array
    {
        $inItsOwnForm = $inItsOwnForm || (!config(self::SWITCH, false) && $this->wasTurnedOn());

        return $this->eachValue(set: $after, change: fn (mixed $value, string $field, bool $isCredential): mixed => $isCredential
            ? $this->unchangedOrNew(before: data_get($before, $field), typed: data_get($typed, $field), after: $value, field: $field, inItsOwnForm: $inItsOwnForm)
            : $value);
    }

    private function unchangedOrNew(mixed $before, mixed $typed, mixed $after, string $field, bool $inItsOwnForm): mixed
    {
        if (!is_scalar($before)) {
            return $after;
        }

        $was = $this->isEncrypted(value: $before) ? $this->open(value: $before, field: $field) : $before;
        $is = $this->isEncrypted(value: $typed) ? $this->open(value: $typed, field: $field) : $typed;

        return match (true) {
            $was === null => blank($is) || $typed === $before ? $before : $after,
            (string) $was !== (string) $is => $after,
            default => $inItsOwnForm || $this->isEncrypted(value: $before) === $this->isEncrypted(value: $after) ? $before : $after,
        };
    }

    /**
     * The text encrypted, once the owner has taken the step of `gcc:stored-keys`. The older switch of the gateways does not reach these keys. A key alone is
     * encrypted under one name, because a reader of the value does not always know its row.
     */
    private function sealed(string $text, ?string $named = null): string
    {
        if (!$this->wasTurnedOn()) {
            return $text;
        }

        if ($this->refusalOfTheKey() !== null) {
            Log::warning('stored_keys.stored_in_plain_text', ['setting' => $named, 'reason' => $this->refusalOfTheKey()]);

            return $text;
        }

        return $this->sealedText(text: $text);
    }

    /** Whether two texts say the same and are kept the same way: a key encrypted twice is two texts and no change. */
    private function isTheSame(string $stored, string $asked): bool
    {
        return $this->opened(text: $stored) === $this->opened(text: $asked) && $this->stateOfText(text: $stored) === $this->stateOfText(text: $asked);
    }

    public function sealedText(string $text): string
    {
        $set = json_decode($text, true);

        return is_array($set) ? (string) Json::encode($this->encrypted(set: $set)) : $this->alone(value: $text);
    }

    /** What opens in plain text, and what does not as it stands. */
    public function plainText(string $text): string
    {
        if (!$this->holdsCiphertext(text: $text)) {
            return $text;
        }

        $set = json_decode($text, true);

        return is_array($set) ? (string) Json::encode($this->inPlainText(set: $set)) : (string) $this->inPlainText(set: [self::ALONE => $text])[self::ALONE];
    }

    /** @return array{plain: list<string>, encrypted: list<string>, unreadable: list<string>} */
    public function stateOfText(string $text): array
    {
        $set = json_decode($text, true);
        if (is_array($set)) {
            return $this->stateOf(set: $set);
        }

        $kind = match (true) {
            !$this->isEncrypted(value: $text) => 'plain',
            $this->open(value: $text, field: self::ALONE) === null => 'unreadable',
            default => 'encrypted',
        };

        return [...['plain' => [], 'encrypted' => [], 'unreadable' => []], ...($text === '' ? [] : [$kind => [self::ALONE]])];
    }

    private function alone(string $value): string
    {
        return $this->isPlain(value: $value) ? self::MARKER . Crypt::encryptString(json_encode([self::ALONE, $value], JSON_THROW_ON_ERROR)) : $value;
    }

    private function encrypts(?string $gateway): bool
    {
        if (!$this->isWanted() || $gateway === GatewayConfigRepository::KEY) {
            return false;
        }

        $refusal = $this->refusal();

        if ($refusal !== null) {
            Log::warning('gateway_credentials.stored_in_plain_text', ['gateway' => $gateway, 'reason' => $refusal]);
        }

        return $refusal === null;
    }

    /** Which gateway a set belongs to, by its own word: every form and every software update writes `gateway` into the set itself. */
    private function gatewayOf(array $set): ?string
    {
        return is_string($set['gateway'] ?? null) ? $set['gateway'] : null;
    }

    private function holdsCiphertext(string $text): bool
    {
        return str_contains($text, self::MARKER);
    }

    private function isEncrypted(mixed $value): bool
    {
        return is_string($value) && str_starts_with($value, self::MARKER);
    }

    /** A credential that is there and is not encrypted yet. */
    private function isPlain(mixed $value): bool
    {
        return $this->names->isHeld(value: $value) && !$this->isEncrypted(value: $value);
    }

    /** The value inside the ciphertext, or null when it does not open or was encrypted for another field. */
    private function open(string $value, string $field): mixed
    {
        try {
            $sealed = json_decode(Crypt::decryptString(substr($value, strlen(self::MARKER))), true, flags: JSON_THROW_ON_ERROR);
        } catch (RuntimeException|JsonException) {
            return null;
        }

        return is_array($sealed) && ($sealed[0] ?? null) === $field ? $sealed[1] ?? null : null;
    }

    private function report(?string $gateway, string $field): void
    {
        $which = $gateway . '|' . $field;

        if (!isset($this->reported[$which])) {
            $this->reported[$which] = true;
            Log::warning('gateway_credentials.unreadable', ['gateway' => $gateway, 'field' => $field]);
        }
    }

    /**
     * The set with every value that is not itself a list passed through one change, which is told the field's path (`api.key`) and whether the
     * field, or anything it is nested in, is named like a credential.
     *
     * @param array<array-key, mixed>                $set
     * @param callable(mixed, string, bool): mixed $change
     * @return array<array-key, mixed>
     */
    private function eachValue(array $set, callable $change, string $within = '', bool $insideACredential = false): array
    {
        foreach ($set as $name => $value) {
            $field = $within . $name;
            $isCredential = $insideACredential || $this->names->isCredential(key: (string) $name);

            $set[$name] = is_array($value)
                ? $this->eachValue(set: $value, change: $change, within: $field . '.', insideACredential: $isCredential)
                : $change($value, $field, $isCredential);
        }

        return $set;
    }
}
