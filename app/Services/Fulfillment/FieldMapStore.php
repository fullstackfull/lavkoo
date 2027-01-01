<?php

namespace App\Services\Fulfillment;

use App\Enums\Fulfillment\ProviderCode;
use App\Services\Fulfillment\Decision\Accounts\CarrierAccountBook;
use App\Services\Fulfillment\Support\FieldMap;
use App\Services\Fulfillment\Support\FieldMapDetector;
use App\Services\Fulfillment\Support\ProviderAccount;
use App\Services\Fulfillment\Support\ProviderConfig;
use App\Services\Fulfillment\Support\StoredFieldMap;

/**
 * Persists and verifies the field maps for provider responses that are not documented.
 *
 * A map is only `verified` when an administrator confirmed it against a sample fetched from the real
 * provider; changing any path (or the items path) silently un-verifies it, because the hash it was
 * verified under no longer matches. Capabilities that depend on a map stay switched off until it is
 * verified.
 *
 * A map belongs to the account whose responses it was read from, and is kept with that account's settings: two accounts of one carrier can
 * be on two versions of its interface, and what was verified of one says nothing about the other.
 */
class FieldMapStore
{
    public function __construct(
        private readonly ProviderConnectionManager $connections,
        private readonly FieldMapDetector $detector,
    ) {
    }

    public function forAccount(ProviderAccount $account): self
    {
        return new self(connections: $this->connections->forAccount($account), detector: $this->detector);
    }

    public function get(ProviderCode $provider, string $capability): StoredFieldMap
    {
        return $this->in(account: $this->connections->config($provider), capability: $capability);
    }

    /** The same out of a configuration that is at hand, for a caller that asks for several maps at once. */
    public function in(ProviderConfig $account, string $capability): StoredFieldMap
    {
        $stored = (array) ($account->get('field_maps', [])[$capability] ?? []);
        $paths = (array) ($stored['paths'] ?? []);
        $itemsPath = isset($stored['items_path']) && $stored['items_path'] !== '' ? (string) $stored['items_path'] : null;
        $verifiedAt = $stored['verified_at'] ?? null;
        $verified = $verifiedAt !== null && ($stored['verified_hash'] ?? null) === $this->hash($itemsPath, $paths);

        return new StoredFieldMap(
            itemsPath: $itemsPath,
            paths: $paths,
            verifiedAt: $verifiedAt,
            verified: $verified,
            coverage: $verified ? (array) ($stored['coverage'] ?? []) : [],
        );
    }

    /** @param array<string, string|null> $paths */
    public function save(ProviderCode $provider, string $capability, array $paths, ?string $itemsPath): void
    {
        $maps = (array) $this->connections->config($provider)->get('field_maps', []);
        $paths = array_filter(array_map(static fn ($path): ?string => is_string($path) && trim($path) !== '' ? trim($path) : null, $paths));

        // Saving never carries the previous verification over.
        $maps[$capability] = [
            'items_path' => $itemsPath !== null && trim($itemsPath) !== '' ? trim($itemsPath) : null,
            'paths' => $paths,
            'verified_at' => null,
            'verified_hash' => null,
        ];

        $this->persist($provider, $maps, ['field_map_saved' => $capability, 'paths' => $paths, 'items_path' => $maps[$capability]['items_path']]);
    }

    /**
     * Verify the CURRENT stored map against a sample of real records. Every required logical field must
     * resolve in most records (a usable value, or for a nullable field just the key); only then is the map
     * stamped verified. This is a statement about the SHAPE of the response and nothing more: it says nothing
     * about what a field means, and a nullable field may pass without a single filled value, which the stored
     * coverage keeps visible.
     *
     * @param list<array<array-key, mixed>> $sample
     * @param list<string> $required
     * @param list<string> $nullable the required fields that only have to be present in the records, not filled
     * @param bool $strictValues a flag or a blank text is no value (see FieldMapDetector)
     * @return list<string> the required fields that did not resolve (empty = verified)
     */
    public function verify(ProviderCode $provider, string $capability, array $sample, array $required, array $nullable = [], bool $strictValues = false): array
    {
        $stored = $this->get($provider, $capability);
        $detector = $strictValues ? $this->detector->strict() : $this->detector;
        $problems = $detector->unresolved($stored->map(), $sample, $required, $nullable);
        if ($problems !== []) {
            return $problems;
        }

        $maps = (array) $this->connections->config($provider)->get('field_maps', []);
        $maps[$capability]['verified_at'] = now()->toDateTimeString();
        $maps[$capability]['verified_hash'] = $this->hash($stored->itemsPath, $stored->paths);
        $maps[$capability]['coverage'] = $detector->coverage($stored->map(), $sample, $nullable);
        $this->persist($provider, $maps, ['field_map_verified' => $capability]);

        return [];
    }

    /**
     * @param list<array<array-key, mixed>> $sample
     * @param array<string, list<string>> $candidates
     * @param list<string> $nullable
     * @return array<string, string>
     */
    public function propose(array $sample, array $candidates, array $nullable = []): array
    {
        return $this->detector->detect($sample, $candidates, $nullable);
    }

    /** @param list<array<array-key, mixed>>|null $items */
    public function itemsFrom(array $response, StoredFieldMap $stored): ?array
    {
        return FieldMap::extractItems($response, $stored->itemsPath);
    }

    /**
     * @param array<string, mixed> $maps
     * @param array<string, mixed> $auditContext what changed, for the audit entry: the paths, never a sample
     */
    private function persist(ProviderCode $provider, array $maps, array $auditContext): void
    {
        $account = $this->connections->config($provider);
        if ($account->isFurther()) {
            CarrierAccountBook::of($provider->value)->save(id: $account->accountId, settings: ['field_maps' => $maps]);

            return;
        }

        $this->connections->save(
            provider: $provider,
            enabled: null,
            baseUrl: null,
            settings: ['field_maps' => $maps],
            auditContext: $auditContext,
        );
    }

    /** @param array<string, string|null> $paths */
    private function hash(?string $itemsPath, array $paths): string
    {
        ksort($paths);

        return hash('sha256', json_encode([$itemsPath, $paths], JSON_THROW_ON_ERROR));
    }
}
