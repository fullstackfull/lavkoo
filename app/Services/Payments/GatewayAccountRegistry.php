<?php

namespace App\Services\Payments;

use App\Models\PaymentGatewayAccount;
use App\Services\Storefront\StorefrontCountry;
use App\Services\Storefront\StorefrontResolver;
use Illuminate\Container\Attributes\Singleton;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Whose account a gateway takes a payment through (D2-07): the account registered for a country, a gateway and an environment. A merchant account
 * is opened by the company that sells, and that is one company for a country, so every shop of the country takes its money through the same one.
 *
 * Switched off by default, and it ships empty. While it is off, before its migration has run, while the gateway is not one the owner has listed, or
 * while a country has no active account, this answers null and every caller reads the one platform-wide addon_settings row exactly as today — which is
 * how the Saudi configuration keeps working with no data change at all (GCC-19).
 *
 * An account is changed in place while its merchant stays the same, and another merchant is given an account of its own (GatewayAccountWriter). A payment
 * keeps the account it was started against (App\Services\Payments\PaymentAccountBinding), so a later edit, a disabling or a change of merchant never
 * moves a payment already taken to another account, and never rewrites what it was taken through.
 */
#[Singleton]
final class GatewayAccountRegistry
{
    public const ENVIRONMENT_LIVE = 'live';
    public const ENVIRONMENT_TEST = 'test';

    /** How long an answer is remembered, so a queue worker notices a change of the registry without a restart. */
    private const ANSWER_SECONDS = 30;

    /** @var array{value: bool, at: int}|null */
    private ?array $tableAnswer = null;

    /** @var array<string, array{account: ?PaymentGatewayAccount, at: int}> */
    private array $accounts = [];

    public function isEnabled(): bool
    {
        return (bool) config('gcc.storefronts.payment_accounts.enabled') && StorefrontResolver::fromConfig()->isEnabled();
    }

    /** Whether the table exists, for a command that has to say "run the migrations" before it writes. */
    public function isMigrated(): bool
    {
        return $this->tableReady();
    }

    /** Whether this gateway may be configured per company at all. A gateway the owner has not listed is always read from the platform row. */
    public function covers(string $gateway): bool
    {
        return in_array($gateway, (array) config('gcc.storefronts.payment_accounts.gateways', []), true);
    }

    /** One of the two environment names; anything else is read as the test one, so a malformed value never reaches a live account. */
    public static function environment(?string $environment): string
    {
        return $environment === self::ENVIRONMENT_LIVE ? self::ENVIRONMENT_LIVE : self::ENVIRONMENT_TEST;
    }

    /**
     * The active account a storefront takes this gateway's payments through, or null while the registry is off, not migrated, not covering the gateway,
     * or holding no active row for that country, gateway and environment. One whose merchant was replaced takes no new payment, whatever its status says.
     * Handed a storefront's key, it answers for the country that storefront stands in.
     */
    public function forStorefront(string $country, string $gateway, string $environment): ?PaymentGatewayAccount
    {
        if (!$this->isEnabled() || !$this->covers(gateway: $gateway) || !$this->tableReady()) {
            return null;
        }

        $country = StorefrontCountry::of($country);
        $environment = self::environment($environment);
        $key = $country . '|' . $gateway . '|' . $environment;
        $remembered = $this->accounts[$key] ?? null;

        if ($remembered !== null && time() - $remembered['at'] < self::ANSWER_SECONDS) {
            return $remembered['account'];
        }

        $account = PaymentGatewayAccount::query()
            ->where('storefront_country', $country)
            ->where('gateway', $gateway)
            ->where('environment', $environment)
            ->where('status', true)
            ->get()
            ->first(static fn (PaymentGatewayAccount $candidate): bool => $candidate->isTheOneOfItsCountry());

        $this->accounts[$key] = ['account' => $account, 'at' => time()];

        return $account;
    }

    /**
     * The account of this id, whatever its status is now: a payment is verified, settled and refunded through the account it was started against, and an
     * account disabled after the customer went to the gateway must not turn a paid payment into an unsettleable one. Null while the registry is off or
     * not migrated, and for an id the table does not hold. The switch is not asked of an account that assignments govern: it is of the way before them.
     */
    public function byId(int|string $id): ?PaymentGatewayAccount
    {
        $account = $this->ofRecord(id: $id);

        return $this->isEnabled() || $account?->isGovernedByAssignments() ? $account : null;
    }

    /**
     * The account a payment already RECORDED, whatever its status is now and whether or not the registry is still switched on.
     *
     * The switch decides which account a NEW payment is taken through. It does not decide who holds the money of an old one: a payment that began
     * through a merchant is confirmed by that merchant and given back by it after the switch is off as before, and answering nothing here would leave
     * its reader the choice between another company's account and no answer. Null when the table is not there or does not hold the id.
     */
    public function ofRecord(int|string $id): ?PaymentGatewayAccount
    {
        if (!$this->tableReady()) {
            return null;
        }

        $key = 'id:' . $id;
        $remembered = $this->accounts[$key] ?? null;

        if ($remembered !== null && time() - $remembered['at'] < self::ANSWER_SECONDS) {
            return $remembered['account'];
        }

        $account = PaymentGatewayAccount::query()->whereKey($id)->first();
        $this->accounts[$key] = ['account' => $account, 'at' => time()];

        return $account;
    }

    /**
     * Every account registered for a gateway, whatever its status is now and whether or not the registry is still switched on, for the one question that
     * has to be asked of all of them: which merchant signed this delivery (App\Services\MyFatoorah\WebhookSigners). Empty when the table is not there.
     *
     * @return Collection<int, PaymentGatewayAccount>
     */
    public function everyAccountOf(string $gateway): Collection
    {
        return $this->tableReady()
            ? PaymentGatewayAccount::query()->where('gateway', $gateway)->orderBy('id')->get()
            : new Collection();
    }

    /**
     * The account a webhook address names, by the unguessable token in its path. Null for an unknown or disabled one. An account whose merchant was
     * replaced is off for new payments alone: that merchant still says here what became of the payments it took. So is one that assignments govern.
     *
     * The token is the only thing about an account that a stranger supplies, and this is the only reader that takes one from a URL, so the match is byte
     * for byte twice over: the column is ascii_bin (its migration), and the row the engine matched is checked against the bytes that were asked for
     * before it is answered. The second check is what makes the mechanism independent of the collation — a table created before the column was declared
     * ascii_bin, or one whose collation is changed later, refuses a token of another case here rather than authenticating it.
     */
    public function byWebhookToken(string $token): ?PaymentGatewayAccount
    {
        if (trim($token) === '' || !$this->tableReady()) {
            return null;
        }

        $key = 'hook:' . $token;
        $remembered = $this->accounts[$key] ?? null;

        if ($remembered !== null && time() - $remembered['at'] < self::ANSWER_SECONDS) {
            return $remembered['account'];
        }

        $matched = PaymentGatewayAccount::query()->where('webhook_path_token', $token)->first();
        $answers = $matched !== null && (string) $matched->webhook_path_token === $token
            && ($this->isEnabled() || $matched->isGovernedByAssignments())
            && ($matched->status || !$matched->isTheOneOfItsCountry());
        $account = $answers ? $matched : null;
        $this->accounts[$key] = ['account' => $account, 'at' => time()];

        return $account;
    }

    /** Forgets what was remembered, after the registry was changed in this process. */
    public function flush(): void
    {
        $this->accounts = [];
        $this->tableAnswer = null;
    }

    private function tableReady(): bool
    {
        $answer = $this->tableAnswer;

        if ($answer !== null && ($answer['value'] || time() - $answer['at'] < self::ANSWER_SECONDS)) {
            return $answer['value'];
        }

        $this->tableAnswer = ['value' => Schema::hasTable('payment_gateway_accounts'), 'at' => time()];

        return $this->tableAnswer['value'];
    }
}
