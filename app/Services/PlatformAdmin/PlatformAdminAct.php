<?php

namespace App\Services\PlatformAdmin;

/**
 * One act of level 2 as it was done: the market it was done in, what the client is told of it, and what its line of the audit trail says.
 *
 * What stood before and what stands after are both asked for, because a line without them says that something changed and not what. They hold the same
 * members: an id or a state, and null where nothing stood. Neither ever holds a text or a value the request brought -- the trail says which row to
 * read, and the row says what was written.
 */
final readonly class PlatformAdminAct
{
    /**
     * @param array<string, mixed> $answer
     * @param array<string, int|string|null> $before
     * @param array<string, int|string|null> $after
     * @param array<string, int|string|bool|null> $detail what else the line says: which row, of which product or shop
     */
    public function __construct(
        public string $market,
        public array $answer,
        public array $before,
        public array $after,
        public array $detail,
    ) {
    }
}
