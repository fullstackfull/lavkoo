<?php

namespace App\Services\MyFatoorah;

use App\Models\PaymentGatewayAccount;
use App\Services\Payments\GatewayAccountRegistry;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What has been LEARNED about a connection by calling it: which invoice lookups answer on it, which payment methods its merchant has
 * enabled, and how its last connection test went.
 *
 * Each is a fact about one merchant account and says nothing about another, so each is written where the account it was learned from is
 * kept. The platform's stay in its one settings row, written by GatewayConfigRepository as they always were. A company's go on its own row
 * of `payment_gateway_accounts`, in `connection_facts`.
 *
 * A stored fact carries the fingerprint of the connection it was learned on (GatewayConfig::fingerprint) and is not believed on any
 * other: a key replaced in place may be a different merchant, whose methods and permissions nobody has asked about yet.
 *
 * Before the migration that adds the column has run there is nowhere to keep a company's facts, so none is kept and none is claimed: a
 * lookup that answers 404 is then "not proven", which leaves the payment in doubt for a person and never starts a second invoice.
 */
final class ConnectionFacts
{
    public const COLUMN = 'connection_facts';

    private const METHODS = 'methods';
    private const TEST = 'test';
    private const LOOKUP_PROOF = 'lookup_proof';

    /** The one call both the method list and the connection test are learned from. */
    private const METHODS_ENDPOINT = 'payment_methods';

    public function __construct(
        private readonly GatewayConfigRepository $platform,
        private readonly GatewayAccountRegistry $accounts,
    ) {
    }

    /** One invoice lookup answered on this connection, so a later 404 from the same lookup on it means the invoice is not there. */
    public function invoiceLookupAnswered(GatewayConfig $connection, string $endpointKey): void
    {
        if (!$connection->isACompanyAccount()) {
            $this->platform->markInvoiceLookupProven($connection->mode, $endpointKey);

            return;
        }

        if ($connection->invoiceLookupIsProven($endpointKey)) {
            return;
        }

        $this->remember(connection: $connection, change: function (array $facts) use ($connection, $endpointKey): array {
            $proofs = is_array($facts[self::LOOKUP_PROOF] ?? null) ? $facts[self::LOOKUP_PROOF] : [];
            $proofs[$endpointKey] = $this->learnedNow(connection: $connection, endpointKey: $endpointKey);

            return [self::LOOKUP_PROOF => $proofs] + $facts;
        });
    }

    /** The methods this connection's merchant has enabled, as it listed them just now. */
    public function methodsListed(GatewayConfig $connection, array $methods): void
    {
        if (!$connection->isACompanyAccount()) {
            $this->platform->storeAccountMethods($methods);

            return;
        }

        $this->remember(connection: $connection, change: fn (array $facts): array => [
            self::METHODS => $this->learnedNow(connection: $connection, endpointKey: self::METHODS_ENDPOINT) + ['list' => $methods],
        ] + $facts);
    }

    /** How a test of this connection went. */
    public function tested(GatewayConfig $connection, bool $ok, string $message, ?string $accountStatus = null): void
    {
        if (!$connection->isACompanyAccount()) {
            $this->platform->recordTest($connection->mode, $ok, $message, accountStatus: $accountStatus);

            return;
        }

        $this->remember(connection: $connection, change: fn (array $facts): array => [
            self::TEST => $this->learnedNow(connection: $connection, endpointKey: self::METHODS_ENDPOINT) + [
                'result' => $ok ? 'ok' : 'failed',
                'message' => Str::limit($message, 200, ''),
                'account_status' => $accountStatus,
            ],
        ] + $facts);
    }

    /**
     * What a company's row holds that was learned on exactly this connection, in the shape GatewayConfig carries it.
     *
     * @return array{methods: array, test: array<string, mixed>, lookup_proof: array<string, string>}
     */
    public function learnedOn(PaymentGatewayAccount $account, string $mode, string $baseUrl, string $apiKey): array
    {
        $facts = $this->factsOf(account: $account);
        $isOfThisConnection = static fn (mixed $fact, string $endpointKey): bool => is_array($fact)
            && is_string($fact['connection'] ?? null)
            && is_string($fact['at'] ?? null)
            && hash_equals(GatewayConfig::fingerprint(mode: $mode, baseUrl: $baseUrl, apiKey: $apiKey, endpointKey: $endpointKey), $fact['connection']);

        $methods = $facts[self::METHODS] ?? null;
        $test = $facts[self::TEST] ?? null;
        $proven = [];

        foreach (is_array($facts[self::LOOKUP_PROOF] ?? null) ? $facts[self::LOOKUP_PROOF] : [] as $endpointKey => $proof) {
            if ($isOfThisConnection($proof, (string) $endpointKey)) {
                $proven[(string) $endpointKey] = $proof['at'];
            }
        }

        return [
            'methods' => $isOfThisConnection($methods, self::METHODS_ENDPOINT) && is_array($methods['list'] ?? null) ? $methods['list'] : [],
            'test' => $isOfThisConnection($test, self::METHODS_ENDPOINT) ? $test : [],
            'lookup_proof' => $proven,
        ];
    }

    /**
     * Changes one fact beside the others the row holds, under a lock on that row, so two calls answering at once keep both.
     *
     * Only this column is written, and `updated_at` is left alone: it says when an operator last changed the account, which this is not.
     */
    private function remember(GatewayConfig $connection, Closure $change): void
    {
        DB::transaction(function () use ($connection, $change): void {
            $account = PaymentGatewayAccount::query()->whereKey($connection->accountId)->lockForUpdate()->first();

            if ($account === null || !array_key_exists(self::COLUMN, $account->getAttributes())) {
                return;
            }

            PaymentGatewayAccount::query()->toBase()->where('id', $account->getKey())->update([
                self::COLUMN => json_encode($change($this->factsOf(account: $account)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ]);
        });

        $this->accounts->flush();
    }

    /** @return array{at: string, connection: string} */
    private function learnedNow(GatewayConfig $connection, string $endpointKey): array
    {
        return [
            'at' => now()->toIso8601String(),
            'connection' => GatewayConfig::fingerprint(
                mode: $connection->mode,
                baseUrl: $connection->baseUrl,
                apiKey: $connection->apiKey,
                endpointKey: $endpointKey,
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function factsOf(PaymentGatewayAccount $account): array
    {
        $decoded = json_decode((string) ($account->getAttributes()[self::COLUMN] ?? ''), true);

        return is_array($decoded) ? $decoded : [];
    }
}
