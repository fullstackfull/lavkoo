<?php

namespace App\Services\Payments;

use App\Models\PaymentGatewayAccount;
use App\Services\MyFatoorah\GatewayConfigRepository;
use App\Services\Payments\Bnpl\Providers\TabbyProvider;
use App\Services\Payments\Bnpl\Providers\TamaraProvider;
use App\Services\Payments\Engine\Contracts\PaymentConnectors;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * A company's gateway credentials, per account and per environment (D2-08).
 *
 * This is App\Services\MyFatoorah\GatewayConfigRepository's treatment of a secret, generalised to every gateway and to one account rather than one
 * platform-wide settings row: a value is written with Crypt::encryptString and is never written anywhere else, so a dump of
 * `payment_gateway_accounts` is of no use to anybody. There is deliberately no plaintext column beside the ciphertext, and nothing here puts a value
 * into a log line, an exception message or a response: a secret that cannot be read is reported as absent, never as its own contents.
 *
 * Test and live cannot cross. An account row IS one environment, and a secret is read from the row of the environment asked for, so there is no blob
 * either value could be fetched from by mistake — which is the defect the generic admin form has today, writing one validated set of values into both
 * live_values and test_values.
 *
 * Nothing here answers "the secret of company A" to a caller holding company B's account, because the account is the argument: a request acting for
 * company B resolves company B's account (App\Services\Payments\GatewayAccountRegistry) and can reach no other company's row through this class.
 *
 * Where a company's secrets live is the owner's decision (D2-08). This stores them encrypted in the account row with the application key, which is the
 * mechanism this project already uses and needs no key management it does not have; an external secret store would need one and is recorded as pending
 * rather than invented here.
 */
final class GatewayAccountSecrets
{
    /** The credential names a gateway account may hold. A name not listed is not stored, so a stray form field cannot become a credential. */
    public const NAMES = ['api_key', 'secret_key', 'public_key', 'hmac', 'integration_id', 'merchant_id'];

    /**
     * What a payment is started and proved with, per gateway. A payment stamped with an account is taken with the account's own credentials and with no
     * others, so one that lacks any of these takes no payment ({@see GatewayAccountWriter} does not switch it on). Paymob starts one with the first
     * three and signs its answer with `hmac`; MyFatoorah starts and confirms one with the API key alone; Tabby with its secret key and the merchant
     * code it gave the company; Tamara with its API token. A gateway that is not listed here needs every name above, until somebody writes down what
     * it does need. What an account needs to be on is {@see neededToTakePayments()}.
     */
    public const NEEDED_FOR_A_PAYMENT = [
        'paymob_accept' => ['secret_key', 'public_key', 'integration_id', 'hmac'],
        'fatoorah' => ['api_key'],
        TabbyProvider::GATEWAY => ['secret_key', 'merchant_id'],
        TamaraProvider::GATEWAY => ['api_key'],
    ];

    /** The webhook signing secret, which lives in its own column because a webhook address resolves it without reading the credentials. */
    public const WEBHOOK_SECRET = 'webhook_secret';

    /**
     * What an account of this gateway holds before new payments are taken through it. MyFatoorah is not offered at the checkout for an account whose
     * notifications cannot be checked (App\Services\MyFatoorah\GatewayConfig::status), unless this shop does not ask for signed ones. Neither pay-later
     * provider is, on any shop: what became of a promise is often said by its notification alone, and an account with no secret believes none.
     *
     * @return list<string>
     */
    public static function neededToTakePayments(string $gateway): array
    {
        $needed = self::NEEDED_FOR_A_PAYMENT[$gateway] ?? self::NAMES;
        $isToldWithASignature = match ($gateway) {
            GatewayConfigRepository::KEY => (bool) config('myfatoorah.webhook.require_signature', true),
            TabbyProvider::GATEWAY, TamaraProvider::GATEWAY => true,
            default => false,
        };

        return $isToldWithASignature ? [...$needed, self::WEBHOOK_SECRET] : $needed;
    }

    /**
     * One stored credential of this account, or null when it holds none.
     *
     * A value that will not decrypt is reported as absent. The alternative — handing back the ciphertext, as GatewayConfigRepository does for the
     * plaintext the shared form may have written — would mean a gateway called with a wrong credential and a 401 from the provider instead of a clear
     * "not configured"; an account row of this table is only ever written through this class, so there is no legacy plaintext to strand.
     */
    public function read(PaymentGatewayAccount $account, string $name): ?string
    {
        if (!in_array($name, $this->namesOf(account: $account), true)) {
            return null;
        }

        $stored = $this->blob(account: $account)[$name] ?? null;

        return is_string($stored) ? $this->decrypt(stored: $stored) : null;
    }

    public function has(PaymentGatewayAccount $account, string $name): bool
    {
        return $this->read(account: $account, name: $name) !== null;
    }

    /** The signing secret a notification for this account is authenticated with, or null when it has none: an account with none authenticates nothing. */
    public function webhookSecret(PaymentGatewayAccount $account): ?string
    {
        $stored = $account->getAttribute(self::WEBHOOK_SECRET);

        return is_string($stored) && $stored !== '' ? $this->decrypt(stored: $stored) : null;
    }

    /**
     * Which credentials this account holds, by name only. For an admin screen that has to say whether an account is configured without ever rendering
     * what it is configured with.
     *
     * @return list<string>
     */
    public function namesHeld(PaymentGatewayAccount $account): array
    {
        $held = [];

        foreach ($this->namesOf(account: $account) as $name) {
            if ($this->has(account: $account, name: $name)) {
                $held[] = $name;
            }
        }

        if ($this->webhookSecret(account: $account) !== null) {
            $held[] = self::WEBHOOK_SECRET;
        }

        return $held;
    }

    /**
     * Which of the credentials given would take the place of a stored one, by name. The stored value typed once more replaces nothing, and neither does
     * the first value of a credential the account did not hold. One that no longer decrypts cannot be told from the value given, so it counts.
     *
     * @param array<string, string|null> $secrets
     *
     * @return list<string>
     */
    public function replacedBy(PaymentGatewayAccount $account, array $secrets): array
    {
        $stored = $this->stored(account: $account);

        return array_values(array_filter(array_keys($secrets), function (string $name) use ($stored, $secrets): bool {
            $given = trim((string) $secrets[$name]);

            return $given !== '' && isset($stored[$name]) && $this->decrypt(stored: $stored[$name]) !== $given;
        }));
    }

    /**
     * The names something is stored under, whether or not it still decrypts: what {@see replacedBy()} compares with, before a value is there to compare.
     *
     * @return list<string>
     */
    public function namesStored(PaymentGatewayAccount $account): array
    {
        return array_keys($this->stored(account: $account));
    }

    /**
     * Writes credentials for this account, encrypted. A name that is not a credential of a gateway account is ignored; a blank or null value KEEPS the
     * stored one, because the admin form posts blank fields for the credentials the operator did not retype and reading that blank as "clear it" would
     * silently stop a live gateway. Clearing one is asked for by name.
     *
     * @param array<string, string|null> $secrets
     * @param list<string>               $clear
     */
    public function put(PaymentGatewayAccount $account, array $secrets, array $clear = []): void
    {
        $blob = $this->blob(account: $account);
        $names = $this->namesOf(account: $account);

        foreach ($secrets as $name => $value) {
            if (in_array($name, $names, true) && is_string($value) && trim($value) !== '') {
                $blob[$name] = Crypt::encryptString(trim($value));
            }
        }

        foreach ($clear as $name) {
            unset($blob[$name]);
        }

        $account->setAttribute('credentials', $blob === [] ? null : json_encode($blob, JSON_UNESCAPED_SLASHES));

        if (array_key_exists(self::WEBHOOK_SECRET, $secrets)) {
            $given = $secrets[self::WEBHOOK_SECRET];

            if (is_string($given) && trim($given) !== '') {
                $account->setAttribute(self::WEBHOOK_SECRET, Crypt::encryptString(trim($given)));
            }
        }

        if (in_array(self::WEBHOOK_SECRET, $clear, true)) {
            $account->setAttribute(self::WEBHOOK_SECRET, null);
        }

        $account->save();
    }

    /**
     * The names an account may hold: those above, and for one that assignments govern also the fields its gateway describes
     * (App\Services\Payments\Engine\Data\GatewayDescription).
     *
     * @return list<string>
     */
    public function namesOf(PaymentGatewayAccount $account): array
    {
        if (!$account->isGovernedByAssignments()) {
            return self::NAMES;
        }
        $described = array_column(app(PaymentConnectors::class)->describe((string) $account->gateway)?->fields ?? [], 'name');

        return array_values(array_diff(array_unique([...self::NAMES, ...$described]), [self::WEBHOOK_SECRET]));
    }

    /** @return array<string, string> ciphertext by name, the webhook secret's included */
    private function stored(PaymentGatewayAccount $account): array
    {
        return array_filter(
            $this->blob(account: $account) + [self::WEBHOOK_SECRET => $account->getAttribute(self::WEBHOOK_SECRET)],
            static fn (mixed $stored): bool => is_string($stored) && $stored !== '',
        );
    }

    /** @return array<string, mixed> */
    private function blob(PaymentGatewayAccount $account): array
    {
        $decoded = json_decode((string) $account->getAttribute('credentials'), true);

        return is_array($decoded) ? $decoded : [];
    }

    /** A value that will not decrypt is absent, and the reason is not reported: a DecryptException message is about ciphertext we do not describe. */
    private function decrypt(string $stored): ?string
    {
        try {
            $plain = Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }

        return $plain === '' ? null : $plain;
    }
}
