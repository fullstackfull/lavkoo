<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Crypt;

/**
 * An application key made for one test.
 *
 * The suite runs with the example key published in `.env.example`, here and in CI, and that is the one key nothing may be encrypted with. A
 * test of what is encrypted therefore needs a key of its own, and a test of what happens after a key was replaced needs two.
 */
trait UsesAnApplicationKeyOfItsOwn
{
    protected function useAnApplicationKeyOfItsOwn(): void
    {
        $this->useTheApplicationKey(key: 'base64:' . base64_encode(random_bytes(32)));
    }

    /**
     * The key as `.env` would name it, with the encrypter that was built from the previous one forgotten.
     *
     * @param list<string> $previous
     */
    protected function useTheApplicationKey(string $key, array $previous = []): void
    {
        config(['app.key' => $key, 'app.previous_keys' => $previous]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');
    }
}
