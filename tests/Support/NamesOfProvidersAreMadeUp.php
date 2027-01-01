<?php

namespace Tests\Support;

use App\Services\Payments\AddressOfAProvider;

/** No test asks a name server: every name leads to an address kept for documents, but the ones a test names. */
final class NamesOfProvidersAreMadeUp
{
    private const SOMEWHERE = '203.0.113.10';

    /** @param array<string, list<string>> $but */
    public static function inThisApplication(array $but = []): void
    {
        app()->bind(AddressOfAProvider::class, static fn (): AddressOfAProvider => new AddressOfAProvider(
            resolver: static fn (string $host): array => $but[$host] ?? [self::SOMEWHERE],
        ));
    }
}
