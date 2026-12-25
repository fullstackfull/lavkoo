<?php

namespace App\Services\Payments\Bnpl\Providers;

use RuntimeException;

/**
 * A pay-later provider was asked and nobody knows what it says, or it cannot be asked at all (D2-09).
 *
 * Thrown and never returned, because it is not an answer: whoever asked leaves the row as it was and asks again later. The message names the
 * provider and what was missing, and never what was sent or received.
 */
final class ProviderUnavailable extends RuntimeException
{
    public static function noAnswer(string $provider, ?int $status): self
    {
        return new self($status === null ? "{$provider} did not answer." : "{$provider} answered {$status}, which says nothing about the question.");
    }

    public static function unreadable(string $provider, string $what): self
    {
        return new self("{$provider} answered without a readable {$what}.");
    }

    public static function accountCannotBeUsed(string $provider): self
    {
        return new self("The merchant account lacks a credential {$provider} needs, or holds one of the other environment.");
    }
}
