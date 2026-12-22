<?php

namespace App\Services\Identity;

use Illuminate\Container\Attributes\Singleton;
use Illuminate\Support\Facades\Schema;

/**
 * Whether the two columns this programme adds to `users` are there yet: the canonical phone number (A2-06) and the shop that added the
 * customer (A2-10).
 *
 * Every writer and every reader of either one asks here first, so the platform works the same before their migrations have run. The
 * question is asked of the schema and not of a switch: a column that is there is written whatever the switches say, which is what makes
 * its rows right on the day a switch is turned on.
 *
 * A "yes" is kept for the life of the process, because a column is only ever added under a running store. A "no" is asked again after
 * thirty seconds, so a worker that was started before the migration notices it without a restart.
 */
#[Singleton]
final class CustomerColumns
{
    public const TABLE = 'users';

    /** The customer's number in its one spelling: {@see CustomerPhone::canonical()}. */
    public const CANONICAL_PHONE = 'canonical_phone';

    /** The shop whose till or seller app added the customer: {@see \App\Services\Marketplace\CustomersASellerMayServe}. */
    public const ADDED_BY_SELLER = 'added_by_seller_id';

    private const NEGATIVE_ANSWER_SECONDS = 30;

    /** @var array<string, array{value: bool, at: int}> */
    private array $answers = [];

    public function has(string $column): bool
    {
        $known = $this->answers[$column] ?? null;
        $now = now()->getTimestamp();

        if ($known !== null && ($known['value'] || $now - $known['at'] < self::NEGATIVE_ANSWER_SECONDS)) {
            return $known['value'];
        }

        $exists = Schema::hasColumn(self::TABLE, $column);
        $this->answers[$column] = ['value' => $exists, 'at' => $now];

        return $exists;
    }

    /** Forgets what was read about the schema, for a test that adds a column after something has already asked. */
    public function forget(): void
    {
        $this->answers = [];
    }
}
