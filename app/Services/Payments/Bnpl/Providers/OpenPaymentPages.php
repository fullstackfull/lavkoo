<?php

namespace App\Services\Payments\Bnpl\Providers;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Where a payment that is open at a pay-later provider can be finished, and the name of that visit (D2-09).
 *
 * A provider says both once, in its answer to the start, and never again; and both are needed later: a customer who comes back is sent to the same
 * page and not to a second payment, and a payment that was never finished can be called off only by the name of the visit. So they are remembered
 * for as long as such a page lives, and no longer. Whoever holds the address can act for the customer on it, which is why it is kept encrypted and in no
 * table and no log.
 */
final class OpenPaymentPages
{
    /** Tabby closes its page after twenty minutes and says so within five more; Tamara closes its own after thirty. */
    private const LIVES_IN_MINUTES = 35;

    public function remember(string $provider, string $reference, string $page, string $visit): void
    {
        Cache::put($this->keyOf($provider, $reference), Crypt::encryptString(json_encode(['page' => $page, 'visit' => $visit])), now()->addMinutes(self::LIVES_IN_MINUTES));
    }

    public function pageOf(string $provider, string $reference): ?string
    {
        return $this->remembered($provider, $reference)['page'] ?? null;
    }

    public function visitOf(string $provider, string $reference): ?string
    {
        return $this->remembered($provider, $reference)['visit'] ?? null;
    }

    /** @return array{page?: string, visit?: string} */
    private function remembered(string $provider, string $reference): array
    {
        $kept = Cache::get($this->keyOf($provider, $reference));

        try {
            return is_string($kept) ? (array) json_decode(Crypt::decryptString($kept), true) : [];
        } catch (DecryptException) {
            // Written under another application key. It is only a memory: without it the customer waits for the page to close by itself.
            return [];
        }
    }

    private function keyOf(string $provider, string $reference): string
    {
        return "bnpl.open_page.{$provider}." . sha1($reference);
    }
}
