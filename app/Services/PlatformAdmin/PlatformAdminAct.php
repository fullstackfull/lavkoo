<?php

namespace App\Services\PlatformAdmin;

/**
 * One act of level 2 as it was done: the market it was done in, what the client is told of it, and what its line of the audit trail says.
 *
 * What stood before and what stands after are both asked for, because a line without them says that something changed and not what. They hold the same
 * members: an id or a state, and null where nothing stood. Neither ever holds a text or a value the request brought -- the trail says which row to
 * read, and the row says what was written. The exception is the acts a person has to confirm (F-048): a price, a stock, a published or restored version. Their
 * line holds the figure or the version that stood and the one that stands, because a price has no other row that says who set it from the phone.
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

    /**
     * An act that changed several members of one row, some of them words a person typed: those are named under `rewritten` and never repeated.
     *
     * @param array<string, mixed> $answer
     * @param array<string, int|string|null> $before
     * @param array<string, int|string|null> $after
     * @param list<string> $typed the members that hold what a person typed
     * @param array<string, int|string|bool|null> $detail
     */
    public static function ofChanges(string $market, array $answer, array $before, array $after, array $typed, array $detail): self
    {
        $words = array_flip($typed);

        return new self(
            market: $market,
            answer: $answer,
            before: array_diff_key($before, $words),
            after: array_diff_key($after, $words),
            detail: $detail + ['rewritten' => implode(',', array_keys(array_intersect_key($after, $words)))],
        );
    }
}
